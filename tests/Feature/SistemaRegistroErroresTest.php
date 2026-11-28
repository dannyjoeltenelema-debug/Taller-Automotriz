<?php

namespace Tests\Feature;

use App\Livewire\Sistema\Errores;
use App\Models\Auditoria;
use App\Models\RegistroError;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Sistema > Registro de errores: solo superadmin, filtros, detalle, PDF. */
class SistemaRegistroErroresTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private User $admin;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = $this->administrador();
        $this->super = User::where('cedula', '1729057412')->firstOrFail();
    }

    private function error(string $semilla, array $extra = []): RegistroError
    {
        $h = hash('sha256', $semilla);

        return RegistroError::create($extra + [
            'nivel' => 'error', 'tipo' => 'livewire', 'codigo_http' => 500, 'mensaje' => "Mensaje {$semilla}",
            'clase_excepcion' => 'RuntimeException', 'archivo' => 'app/Livewire/Ordenes/Formulario.php', 'linea' => 10,
            'traza' => "En app/Livewire/Ordenes/Formulario.php(10): RuntimeException\n#0 vendor/a.php(1): x()\n#1 vendor/b.php(2): y()\n#2 app/Http/X.php(3): z()",
            'metodo' => 'POST', 'url' => 'http://taller.test/panel/ordenes/nueva', 'ruta_nombre' => 'livewire.update',
            'componente_livewire' => 'ordenes.formulario', 'accion_livewire' => 'guardar', 'user_id' => $this->admin->id,
            'huella' => $h, 'huella_abierta' => $h, 'ocurrencias' => 3, 'primera_vez' => now()->subHour(), 'ultima_vez' => now(),
        ]);
    }

    public function test_superadmin_ve_la_pantalla_admin_403_e_invitado_al_login(): void
    {
        $e = $this->error('uno');

        $this->actingAs($this->super)->get('/panel/sistema/errores')->assertOk()
            ->assertSee('Registro de errores')->assertSee($e->codigo)->assertSee('ordenes.formulario')->assertSee('Archivos de log');
        $this->actingAs($this->admin)->get('/panel/sistema/errores')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get('/panel/sistema/errores')->assertRedirect('/login');

        Livewire::actingAs($this->admin)->test(Errores::class)->assertForbidden();
    }

    public function test_filtros_busqueda_por_codigo_y_estado(): void
    {
        $a = $this->error('a');
        $b = $this->error('b', ['tipo' => 'http_404', 'nivel' => 'warning', 'componente_livewire' => null, 'mensaje' => 'Ruta rara']);
        $c = $this->error('c', ['resuelto_at' => now(), 'huella_abierta' => null, 'mensaje' => 'Ya resuelto']);

        Livewire::actingAs($this->super)->test(Errores::class)
            ->assertSee($a->codigo)->assertSee($b->codigo)->assertDontSee($c->codigo)       // por defecto, sin resolver
            ->set('tipo', 'http_404')->assertSee($b->codigo)->assertDontSee($a->codigo)
            ->call('limpiarFiltros')->set('buscar', $a->codigo)->assertSee($a->codigo)->assertDontSee($b->codigo)
            ->set('buscar', 'Ruta rara')->assertSee($b->codigo)->assertDontSee($a->codigo)
            ->set('buscar', '')->set('estado', 'resueltos')->assertSee($c->codigo)->assertDontSee($a->codigo)
            ->set('estado', 'todos')->set('nivel', 'warning')->assertSee($b->codigo)->assertDontSee($a->codigo);
    }

    public function test_detalle_pliega_vendor_y_el_texto_para_copiar_trae_lo_necesario(): void
    {
        $e = $this->error('det');

        $bloques = Errores::bloquesDeTraza($e->traza);
        $this->assertSame(['propia', 'vendor', 'propia'], array_column($bloques, 'tipo'));
        $this->assertCount(2, $bloques[1]['lineas']);

        $texto = Errores::textoDe($e->load('user'));
        foreach ([$e->codigo, 'ordenes.formulario → guardar', 'María Fernanda López', 'Traza:'] as $parte) {
            $this->assertStringContainsString($parte, $texto);
        }

        Livewire::actingAs($this->super)->test(Errores::class)
            ->call('verDetalle', $e->id)->assertSee('2 líneas de vendor')->assertSee('Copiar detalle')->assertSee('Marcar resuelto')
            ->call('cerrarDetalle')->assertSet('detalleId', null)
            ->call('verDetalle', 999999)->assertSet('detalleId', null)->assertDispatched('toast', tipo: 'error');
    }

    public function test_exportar_pdf_del_filtro_queda_auditado(): void
    {
        $this->error('pdf');

        Livewire::actingAs($this->super)->test(Errores::class)->call('exportarPdf')->assertFileDownloaded();
        $this->assertTrue(Auditoria::where('accion', 'exportado')->where('user_id', $this->super->id)
            ->get()->contains(fn ($a) => ($a->valores_despues['tipo'] ?? null) === 'errores_pdf'));
    }

    public function test_contador_del_menu_solo_errores_sin_resolver_recientes(): void
    {
        $this->error('n1');
        $this->error('n2', ['nivel' => 'warning', 'tipo' => 'http_404']);                       // avisos no cuentan
        $this->error('n3', ['resuelto_at' => now(), 'huella_abierta' => null]);                 // resueltos no cuentan
        $this->error('n4', ['ultima_vez' => now()->subHours(config('taller.errores.contador_horas') + 1)]); // viejos no cuentan

        $this->actingAs($this->super)->get('/panel/ordenes')->assertOk()->assertSee('id="contador-errores" data-n="1"', false);
        $this->actingAs($this->admin)->get('/panel/ordenes')->assertOk()->assertDontSee('contador-errores', false);
        $this->assertSame(1, DB::table('registros_error')->whereNull('resuelto_at')->whereIn('nivel', ['error', 'critical'])
            ->where('ultima_vez', '>=', now()->subDay())->count());
    }
}
