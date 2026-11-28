<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\Listado;
use App\Models\ChecklistItem;
use App\Models\Empleado;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Resumen de la OT: técnico solo con su nombre, totales y cobro en segmentado junto al total. */
class OrdenesResumenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::where('cedula', '1710000009')->firstOrFail();
    }

    /** Administrador cuyo rol perdió el permiso de eliminar en catálogos (puede crear órdenes, no borrar del catálogo). */
    private function sinCatalogos(): User
    {
        Role::findByName('administrador', 'web')->revokePermissionTo('catalogos.eliminar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::where('cedula', '1712345675')->firstOrFail()->fresh();
    }

    // ───────────── B.3 Técnico ─────────────

    public function test_el_tecnico_se_muestra_solo_con_su_nombre(): void
    {
        $tecnico = Empleado::tecnicosActivos()->firstOrFail();
        $tecnico->update(['especialidad' => 'Motor y lubricación']);
        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['tecnico_id' => $tecnico->id]);

        $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()
            ->assertSee('>'.$tecnico->nombre_completo.'</option>', false)
            ->assertDontSee('Motor y lubricación');

        $this->actingAs($this->admin())->get(route('ordenes.index', ['estado' => 'todas']))->assertOk()
            ->assertSee($tecnico->nombre_completo)->assertDontSee('Motor y lubricación');
    }

    // ───────────── B.4 Resumen ─────────────

    public function test_resumen_en_dos_columnas_asignacion_y_cobro_y_totales(): void
    {
        $html = $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()->getContent();
        $resumen = substr($html, strpos($html, 'id="ot-seccion-resumen"'));

        $posiciones = array_map(fn ($marca) => strpos($resumen, $marca), ['data-resumen-tecnico', 'data-resumen-cobro', 'data-resumen-totales', 'data-resumen-falta']);
        $this->assertNotContains(false, $posiciones);
        $ordenadas = $posiciones;
        sort($ordenadas);
        $this->assertSame($ordenadas, $posiciones, 'Orden: asignación (técnico → cobro) → totales → falta');
        $this->assertStringContainsString('class="resumen-ot"', $resumen);
        $this->assertStringContainsString(__('ordenes.resumen.asignacion'), $resumen);
        $this->assertStringContainsString(__('ordenes.resumen.totales'), $resumen);
        // La barra larga del técnico ya no existe: va dentro de la columna de asignación.
        $this->assertStringNotContainsString('lg:max-w-[560px]', $resumen);

        $this->assertStringContainsString('data-segmentado="estado_cobro"', $resumen);
        $this->assertStringNotContainsString('<select class="inp" wire:model="estado_cobro"', $html);
        // Pendiente por defecto: la forma de cobro va deshabilitada.
        $this->assertMatchesRegularExpression('/data-forma-cobro\s+disabled/', $resumen);
    }

    public function test_segmentado_respeta_las_reglas_de_forma_de_cobro(): void
    {
        $v = Vehiculo::whereHas('cliente', fn ($q) => $q->whereNull('empresa_colaboradora_id'))->firstOrFail();
        $base = fn () => Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)->set('vehiculo_id', $v->id)->set('kilometraje_ingreso', 70000);

        $base()->set('estado_cobro', 'pagado')->set('forma_cobro', null)->call('guardar')->assertHasErrors(['forma_cobro' => 'required_if']);
        // Pendiente con una forma que quedó en el navegador: se limpia a null y guarda.
        $base()->set('estado_cobro', 'pendiente')->set('forma_cobro', 'efectivo')->call('guardar')->assertHasNoErrors();
        $this->assertNull(OrdenTrabajo::latest('id')->value('forma_cobro'));
        $base()->set('estado_cobro', 'pagado')->set('forma_cobro', 'efectivo')->call('guardar')->assertHasNoErrors();
        $this->assertSame('efectivo', OrdenTrabajo::latest('id')->value('forma_cobro'));
    }
}
