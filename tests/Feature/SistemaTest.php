<?php

namespace Tests\Feature;

use App\Livewire\Sistema\Auditoria;
use App\Livewire\Sistema\Eliminados;
use App\Livewire\Sistema\Estado;
use App\Livewire\Sistema\Logs;
use App\Livewire\Sistema\Sesiones;
use App\Models\Auditoria as Registro;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\EmpresaColaboradora;
use App\Models\User;
use App\Services\GestorConvenios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SistemaTest extends TestCase
{
    use RefreshDatabase;

    private const RUTAS = [
        '/panel/sistema/auditoria', '/panel/sistema/sesiones', '/panel/sistema/errores',
        '/panel/sistema/eliminados', '/panel/sistema/estado', '/panel/sistema/logs',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function super(): User
    {
        return User::where('cedula', '1729057412')->first();
    }

    private function admin(): User
    {
        return User::where('cedula', '1710000009')->first();
    }

    public function test_solo_el_superadmin_entra_a_sistema(): void
    {
        foreach (self::RUTAS as $url) {
            $this->actingAs($this->super())->get($url)->assertOk();
            $this->actingAs($this->admin())->get($url)->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->get('/panel/sistema/auditoria')->assertRedirect('/login');
    }

    public function test_el_menu_sistema_solo_aparece_al_superadmin(): void
    {
        $this->actingAs($this->super())->get('/panel/ordenes')->assertSee('Registros eliminados');
        $this->actingAs($this->admin())->get('/panel/ordenes')->assertDontSee('Registros eliminados');
    }

    public function test_las_acciones_livewire_de_sistema_dan_403_al_admin(): void
    {
        Livewire::actingAs($this->admin())->withoutLazyLoading()->test(Auditoria::class)->assertForbidden();
    }

    public function test_auditoria_filtra_muestra_diff_y_exporta_pdf(): void
    {
        $this->actingAs($this->admin());
        $c = EmpresaColaboradora::firstOrFail();
        $c->update(['contacto' => 'Contacto auditado']);

        $id = Registro::where('accion', 'actualizado')->where('auditable_type', EmpresaColaboradora::class)->latest('id')->value('id');

        Livewire::actingAs($this->super())->withoutLazyLoading()->test(Auditoria::class)
            ->assertDontSee('Contacto auditado') // el diff se carga al pedirlo
            ->call('verDetalle', $id)->assertSee('Contacto auditado')
            ->set('usuario', (string) $this->admin()->id)->assertSee('Contacto auditado')
            ->set('usuario', (string) $this->super()->id)->assertDontSee('Contacto auditado')
            ->set('usuario', '')->set('modulo', EmpresaColaboradora::class)->set('accion', 'actualizado')->assertSee('Contacto auditado')
            ->set('desde', now()->addDay()->toDateString())->assertDontSee('Contacto auditado')
            ->call('limpiarFiltros')->set('buscar', 'María')->assertSee('Contacto auditado')
            ->call('exportarPdf')->assertFileDownloaded();

        $this->assertDatabaseHas('auditorias', ['accion' => 'exportado', 'user_id' => $this->super()->id]);
    }

    public function test_sesiones_lista_y_cierra(): void
    {
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'otra-sesion', 'user_id' => $this->admin()->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'Firefox', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        Livewire::actingAs($this->super())->test(Sesiones::class)
            ->assertSee('10.0.0.9')->call('confirmarCierre', 'otra-sesion')->call('cerrar');

        $this->assertDatabaseMissing('sessions', ['id' => 'otra-sesion']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'sesion_cerrada']);
    }

    public function test_sesiones_con_otro_driver_muestra_aviso(): void
    {
        config(['session.driver' => 'file']);
        Livewire::actingAs($this->super())->test(Sesiones::class)->assertSee('no se guardan en base de datos');
    }

    public function test_registros_eliminados_restaura_una_empresa(): void
    {
        $convenio = EmpresaColaboradora::create(['nombre' => 'Empresa eliminada']);
        app(GestorConvenios::class)->eliminar($convenio);

        Livewire::actingAs($this->super())->test(Eliminados::class)
            ->assertSee($convenio->nombre)
            ->call('confirmarRestaurar', $convenio->id)->assertSee('vuelve a estar disponible')
            ->call('restaurar')->assertDispatched('toast');

        $this->assertNotSoftDeleted($convenio);
        $this->assertDatabaseHas('auditorias', ['accion' => 'restaurado', 'auditable_id' => $convenio->id]);
    }

    public function test_usuarios_y_roles_redirige_a_empleados(): void
    {
        $this->actingAs($this->super())->get('/panel/sistema/usuarios')->assertStatus(301)->assertRedirect('/panel/empleados');
    }

    public function test_estado_muestra_versiones_y_limpia_caches(): void
    {
        Livewire::actingAs($this->super())->withoutLazyLoading()->test(Estado::class)
            ->assertSee(PHP_VERSION)->assertSee(app()->version())
            ->call('limpiarCaches')->assertDispatched('toast');
        $this->assertDatabaseHas('auditorias', ['accion' => 'cache_limpiada']);
    }

    public function test_visor_de_logs_pagina_y_filtra_sin_salir_de_storage_logs(): void
    {
        $ruta = storage_path('logs/test-visor.log');
        $lineas = [];
        for ($i = 1; $i <= 130; $i++) {
            $nivel = $i % 10 === 0 ? 'ERROR' : 'INFO';
            $lineas[] = "[2026-11-20 10:00:00] testing.{$nivel}: Mensaje número {$i}";
            if ($nivel === 'ERROR') {
                $lineas[] = "#0 traza de la entrada {$i}";
            }
        }
        file_put_contents($ruta, implode("\n", $lineas)."\n");

        try {
            Livewire::actingAs($this->super())->withoutLazyLoading()->test(Logs::class)
                ->set('archivo', 'test-visor.log')
                ->assertSee('Mensaje número 130')->assertDontSee('Mensaje número 30<') // página 1 = 100 más recientes (130…31)
                ->call('irA', 2)->assertSee('Mensaje número 30')->assertDontSee('Mensaje número 31')
                ->set('nivel', 'error')->assertSee('Mensaje número 130')->assertSee('traza de la entrada 130')->assertDontSee('Mensaje número 129')
                ->set('archivo', '../../.env')->assertDontSee('APP_KEY');
        } finally {
            @unlink($ruta);
        }
    }
}
