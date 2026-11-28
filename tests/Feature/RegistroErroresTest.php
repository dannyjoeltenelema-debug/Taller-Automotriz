<?php

namespace Tests\Feature;

use App\Livewire\Sistema\Errores;
use App\Models\Auditoria;
use App\Models\OrdenTrabajo;
use App\Models\RegistroError;
use App\Models\User;
use App\Support\RegistroErrores;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Concerns\PeticionLivewire;
use Tests\Support\ComponenteQueFalla;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Registro de errores (tabla registros_error): captura, agrupación, privacidad y que nunca rompa la petición. */
class RegistroErroresTest extends TestCase
{
    use PersonalDePrueba, PeticionLivewire, RefreshDatabase;

    private User $admin;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->admin = $this->administrador();
        $this->super = User::where('cedula', '1729057412')->firstOrFail();

        Livewire::component('prueba-falla', ComponenteQueFalla::class);
        Route::middleware(['web', 'auth'])->get('/panel/_prueba-falla', fn () => Blade::render('<livewire:prueba-falla />'));
        Route::getRoutes()->refreshNameLookups();
    }

    /** Snapshot del componente que falla, como lo vería el navegador. */
    private function snapshotQueFalla(): string
    {
        return $this->snapshotDe($this->get('/panel/_prueba-falla')->assertOk()->getContent(), 'prueba-falla');
    }

    public function test_una_excepcion_en_un_componente_livewire_crea_una_fila_y_al_repetirse_suma(): void
    {
        $this->actingAs($this->admin);
        $snap = $this->snapshotQueFalla();

        $r = $this->postLivewire($snap, [], [['fallar']]);
        $r->assertStatus(500);
        $codigo = $r->headers->get(RegistroErrores::CABECERA);
        $this->assertMatchesRegularExpression('/^ERR-[0-9A-F]{6}$/', (string) $codigo);

        $this->postLivewire($snap, [], [['fallar']])->assertStatus(500)->assertHeader(RegistroErrores::CABECERA, $codigo);

        $this->assertSame(1, RegistroError::count());
        $e = RegistroError::firstOrFail();
        $this->assertSame('livewire', $e->tipo);
        $this->assertSame('error', $e->nivel);
        $this->assertSame('prueba-falla', $e->componente_livewire);
        $this->assertSame('fallar', $e->accion_livewire);
        $this->assertSame($this->admin->id, $e->user_id);
        $this->assertSame(2, $e->ocurrencias);
        $this->assertSame($codigo, $e->codigo);
        $this->assertSame(64, strlen($e->huella));
        $this->assertSame('tests/Support/ComponenteQueFalla.php', $e->archivo);
        $this->assertStringContainsString('tests/Support/ComponenteQueFalla.php', (string) $e->traza);
        $this->assertStringContainsString('/panel/_prueba-falla', (string) $e->url); // la pantalla, no el endpoint
    }

    public function test_el_404_del_endpoint_de_livewire_queda_con_su_componente_y_accion(): void
    {
        // El 404 del modal de Nueva OT: el navegador pidió livewire-<hash>/update con un hash que el servidor no tenía.
        $this->actingAs($this->super);
        $snap = $this->snapshotDe($this->get('/panel/ordenes/nueva')->getContent(), 'ordenes.formulario');

        $r = $this->withHeaders(['X-Livewire' => '1'])->postJson('/livewire-00000000/update', ['components' => [[
            'snapshot' => $snap, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => 'guardar', 'params' => []]],
        ]]]);

        $r->assertNotFound();
        $e = RegistroError::where('tipo', 'http_404')->firstOrFail();
        $this->assertSame('ordenes.formulario', $e->componente_livewire);
        $this->assertSame('guardar', $e->accion_livewire);
        $this->assertSame('warning', $e->nivel);
        $this->assertSame($e->codigo, $r->headers->get(RegistroErrores::CABECERA));
    }

    public function test_un_404_del_panel_autenticado_se_registra_con_usuario_y_ruta(): void
    {
        $this->actingAs($this->admin)->get('/panel/ordenes/999999/editar')
            ->assertNotFound()->assertSee('Página no encontrada')->assertSee('ERR-');

        $e = RegistroError::firstOrFail();
        $this->assertSame('http_404', $e->tipo);
        $this->assertSame('ordenes.edit', $e->ruta_nombre);
        $this->assertSame($this->admin->id, $e->user_id);
        $this->assertSame('Illuminate\Database\Eloquent\ModelNotFoundException', $e->clase_excepcion);
    }

    public function test_los_404_de_bots_en_el_portal_no_crean_una_fila_por_peticion(): void
    {
        foreach (['/wp-login.php', '/xmlrpc.php', '/.env', '/wp-admin/setup.php'] as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->assertSame(1, RegistroError::count());
        $e = RegistroError::firstOrFail();
        $this->assertSame(4, $e->ocurrencias);
        $this->assertNull($e->user_id);
        $this->assertStringEndsWith('/wp-admin/setup.php', $e->url);
    }

    public function test_nunca_guarda_password_ni_token_ni_la_app_key(): void
    {
        $this->actingAs($this->admin);
        $snap = $this->snapshotQueFalla();

        $this->postLivewire($snap, ['password' => 'Secreto-Ultra-123', 'nota' => 'x'], [['fallar']], ['_token' => 'token-de-prueba-xyz'])
            ->assertStatus(500);
        $this->get('/panel/ordenes/999999/editar?token=tok-en-url-999&password=pw-en-url-777')->assertNotFound();

        $filas = DB::table('registros_error')->get()->map(fn ($f) => json_encode($f, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode("\n");
        $this->assertNotSame('', $filas);
        foreach (['Secreto-Ultra-123', 'token-de-prueba-xyz', 'tok-en-url-999', 'pw-en-url-777', config('app.key')] as $secreto) {
            $this->assertStringNotContainsString($secreto, $filas);
        }
        $this->assertStringContainsString(RegistroErrores::OCULTO, $filas);
    }

    public function test_si_la_bd_del_registro_falla_la_peticion_responde_igual_y_va_al_log(): void
    {
        $this->actingAs($this->admin);
        $snap = $this->snapshotQueFalla();
        Log::spy();

        // Conexión inexistente: falla al pedirla.
        config(['taller.errores.conexion' => 'no_existe']);
        $this->postLivewire($snap, [], [['fallar']])->assertStatus(500);

        // Conexión válida pero sin la tabla (BD vacía): falla al escribir, al terminar la petición.
        config(['database.connections.vacia' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'taller.errores.conexion' => 'vacia']);
        $this->actingAs($this->admin)->get('/panel/ordenes/999999/editar')->assertNotFound()->assertSee('Página no encontrada');

        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_starts_with($m, 'Registro de errores no disponible'))->atLeast()->times(2);
        $this->assertSame(0, RegistroError::count());
    }

    public function test_sin_errores_no_hay_consultas_al_registro(): void
    {
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $this->actingAs($this->admin)->get('/panel/ordenes')->assertOk();
        $this->assertSame([], array_values(array_filter($sql, fn ($s) => str_contains($s, 'registros_error'))));

        // El superadmin ve el contador del menú: sale de la caché (a lo sumo una consulta al llenarla).
        $sql = [];
        $this->actingAs($this->super)->get('/panel/ordenes')->assertOk();
        $this->actingAs($this->super)->get('/panel/clientes')->assertOk();
        $this->assertLessThanOrEqual(1, count(array_filter($sql, fn ($s) => str_contains($s, 'registros_error'))));
    }

    public function test_un_error_dentro_de_una_transaccion_se_escribe_fuera_de_ella(): void
    {
        $antes = RegistroError::count();
        try {
            DB::transaction(function () {
                report(new \RuntimeException('dentro de una transacción'));
                throw new \LogicException('la transacción falla');
            });
        } catch (\LogicException) {
        }
        app()->terminate();

        $this->assertSame($antes + 1, RegistroError::count());
        $this->assertSame('dentro de una transacción', RegistroError::latest('id')->value('mensaje'));
    }

    public function test_marcar_resuelto_y_reabrir_queda_en_auditoria_y_un_error_nuevo_abre_otra_fila(): void
    {
        $this->actingAs($this->admin)->get('/panel/ordenes/999999/editar')->assertNotFound();
        $e = RegistroError::firstOrFail();

        Livewire::actingAs($this->super)->test(Errores::class)
            ->call('verDetalle', $e->id)->assertSee($e->codigo)
            ->call('resolver', $e->id)->assertDispatched('toast');
        $e->refresh();
        $this->assertNotNull($e->resuelto_at);
        $this->assertNull($e->huella_abierta);
        $this->assertSame($this->super->id, $e->resuelto_por);
        $this->assertTrue(Auditoria::where('accion', 'error_resuelto')->where('auditable_id', $e->id)->where('user_id', $this->super->id)->exists());

        // Vuelve a ocurrir: fila abierta nueva; el resuelto queda como historial.
        $this->actingAs($this->admin)->get('/panel/ordenes/999999/editar')->assertNotFound();
        $this->assertSame(2, RegistroError::where('huella', $e->huella)->count());

        // Reabrir el viejo choca con el abierto: aviso, sin 500.
        Livewire::actingAs($this->super)->test(Errores::class)
            ->call('reabrir', $e->id)->assertDispatched('toast', tipo: 'error');
        $this->assertNotNull($e->fresh()->resuelto_at);

        RegistroError::where('huella', $e->huella)->whereNull('resuelto_at')->delete();
        Livewire::actingAs($this->super)->test(Errores::class)->call('reabrir', $e->id);
        $this->assertNull($e->fresh()->resuelto_at);
        $this->assertTrue(Auditoria::where('accion', 'error_reabierto')->where('auditable_id', $e->id)->exists());
    }

    public function test_la_purga_borra_resueltos_y_viejos_y_deja_los_recientes(): void
    {
        $fila = fn (string $h, array $extra) => DB::table('registros_error')->insert($extra + [
            'nivel' => 'error', 'tipo' => 'excepcion', 'mensaje' => 'x', 'huella' => hash('sha256', $h),
            'huella_abierta' => hash('sha256', $h), 'ocurrencias' => 1, 'primera_vez' => now(), 'ultima_vez' => now(),
        ]);
        $fila('reciente', []);
        $fila('viejo', ['ultima_vez' => now()->subDays(config('taller.errores.dias_retencion') + 1)]);
        $fila('resuelto-viejo', ['huella_abierta' => null, 'resuelto_at' => now()->subDays(config('taller.errores.dias_resueltos') + 1)]);
        $fila('resuelto-reciente', ['huella_abierta' => null, 'resuelto_at' => now()->subDay()]);

        $this->artisan('errores:purgar --simular')->expectsOutputToContain('2')->assertSuccessful();
        $this->assertSame(4, RegistroError::count());
        $this->artisan('errores:purgar')->assertSuccessful();
        $this->assertEqualsCanonicalizing([hash('sha256', 'reciente'), hash('sha256', 'resuelto-reciente')], RegistroError::pluck('huella')->all());
    }

    public function test_paginas_de_error_con_la_paleta_y_enlace_para_volver(): void
    {
        $this->get('/no-existe-esta-pagina')->assertNotFound()->assertSee('Página no encontrada')->assertSee('wire:navigate', false)->assertSee('Volver al inicio');
        $this->actingAs($this->admin)->get('/panel/sistema/errores')->assertForbidden()->assertSee('Acceso no permitido')->assertSee('Volver al inicio');
        $this->assertSame(1, RegistroError::where('tipo', 'http_403')->count());
        $this->assertNotNull(OrdenTrabajo::first());
    }
}
