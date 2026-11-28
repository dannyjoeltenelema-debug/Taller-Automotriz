<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Listado;
use App\Livewire\Publico\VistaVehiculo;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** La OT tiene solo tres estados: Recibido, En proceso y Entregado. */
class OtTresEstadosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function superadmin(): User
    {
        return User::where('cedula', '1729057412')->firstOrFail();
    }

    public function test_solo_existen_tres_estados_con_sus_transiciones(): void
    {
        $this->assertSame(['recibido', 'en_proceso', 'entregado'], array_keys(OrdenTrabajo::ESTADOS));
        $this->assertSame(['recibido', 'en_proceso'], OrdenTrabajo::ESTADOS_ACTIVOS);
        $this->assertSame(array_keys(OrdenTrabajo::ESTADOS), array_keys(config('taller.ordenes.transiciones')));
        foreach (config('taller.ordenes.transiciones') as $destinos) {
            $this->assertEmpty(array_diff($destinos, array_keys(OrdenTrabajo::ESTADOS)));
        }
        $this->assertTrue(OrdenTrabajo::esEstadoFinal('entregado'));
        $this->assertSame(['en_proceso'], OrdenTrabajo::transicionesDesde('recibido'));
        $this->assertContains('entregado', OrdenTrabajo::transicionesDesde('en_proceso'));
    }

    public function test_la_migracion_mueve_listo_a_en_proceso_y_cancelado_a_entregado_con_su_nota(): void
    {
        [$a, $b, $c] = OrdenTrabajo::orderBy('id')->take(3)->get();
        DB::table('ordenes_trabajo')->where('id', $a->id)->update(['estado' => 'listo_entrega']);
        DB::table('ordenes_trabajo')->where('id', $b->id)->update(['estado' => 'cancelado', 'observaciones_recepcion' => '- Rayón en la puerta']);
        DB::table('ordenes_trabajo')->where('id', $c->id)->update(['estado' => 'cancelado', 'observaciones_recepcion' => null]);

        $migracion = require database_path('migrations/2026_12_03_000001_ot_solo_tres_estados.php');
        $migracion->up();

        $this->assertSame('en_proceso', $a->fresh()->estado);
        $this->assertSame('entregado', $b->fresh()->estado);
        $this->assertSame("- Rayón en la puerta\n- Orden cancelada (estado migrado)", $b->fresh()->observaciones_recepcion);
        $this->assertSame('- Orden cancelada (estado migrado)', $c->fresh()->observaciones_recepcion);
        $this->assertSame(0, OrdenTrabajo::whereIn('estado', ['listo_entrega', 'cancelado'])->count());
        $this->assertSame(3, DB::table('auditorias')->where('accion', 'estado_migrado')->count());
        $this->assertDatabaseHas('ot_estados', ['orden_id' => $b->id, 'estado_anterior' => 'cancelado', 'estado_nuevo' => 'entregado']);

        // Idempotente: la nota no se repite.
        $migracion->up();
        $this->assertSame(3, DB::table('auditorias')->where('accion', 'estado_migrado')->count());
        $this->assertSame(1, substr_count($b->fresh()->observaciones_recepcion, 'Orden cancelada'));
    }

    public function test_tarjetas_y_filtro_del_listado_sin_estados_eliminados(): void
    {
        $html = $this->actingAs($this->superadmin())->get(route('ordenes.index'))->assertOk()
            ->assertSeeInOrder(['OT activas', 'Recibidas', 'En proceso', 'Citas pendientes'])
            ->assertSeeInOrder(['Activas (no entregadas)', 'Recibido', 'En proceso', 'Entregado', 'Todas'])
            ->getContent();

        foreach (['Listas para entrega', 'Listo para entrega', 'listo_entrega', 'Cancelado', 'value="cancelado"'] as $texto) {
            $this->assertStringNotContainsString($texto, $html);
        }
    }

    public function test_el_listado_cuenta_recibidas_y_en_proceso(): void
    {
        $this->actingAs($this->superadmin());
        $kpi = Livewire::test(Listado::class)->viewData('kpi');

        $this->assertSame(OrdenTrabajo::where('estado', 'recibido')->count(), $kpi['recibido']);
        $this->assertSame(OrdenTrabajo::where('estado', 'en_proceso')->count(), $kpi['en_proceso']);
        $this->assertSame(OrdenTrabajo::activas()->count(), $kpi['activas']);
        $this->assertArrayNotHasKey('listo_entrega', $kpi);
    }

    public function test_el_stepper_del_portal_tiene_tres_pasos(): void
    {
        $ot = OrdenTrabajo::where('estado', 'en_proceso')->firstOrFail();

        $html = Livewire::test(VistaVehiculo::class, ['token' => $ot->vehiculo->qr_token])
            ->assertSeeInOrder(['Recibido', 'En proceso', 'Entregado'])
            ->assertDontSee('Listo para entrega')
            ->html();

        $this->assertSame(3, substr_count($html, 'class="paso-punto"'));
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
    }
}
