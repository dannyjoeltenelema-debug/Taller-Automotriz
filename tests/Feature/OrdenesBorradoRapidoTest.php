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
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Borrado rápido con "Deshacer" desde la OT: ítems del checklist y servicios del catálogo. */
class OrdenesBorradoRapidoTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    /** Administrador cuyo rol perdió el permiso de eliminar en catálogos (puede crear órdenes, no borrar del catálogo). */
    private function sinCatalogos(): User
    {
        Role::findByName('administrador', 'web')->revokePermissionTo('catalogos.eliminar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->segundoAdministrador()->fresh();
    }

    // ───────────── B.1 Checklist ─────────────

    public function test_el_x_del_checklist_se_dibuja_solo_con_permiso_de_catalogos(): void
    {
        ChecklistItem::resolver('Pintura desgastada');

        $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()
            ->assertSee('data-borrar-checklist', false)->assertSee('puedeBorrar: true', false)
            ->assertSee(__('ordenes.recepcion.item_eliminado'))->assertSee(__('ordenes.deshacer'));

        $this->actingAs($this->sinCatalogos())->get(route('ordenes.create'))->assertOk()
            ->assertSee('puedeBorrar: false', false);
    }

    public function test_eliminar_item_del_checklist_con_permiso(): void
    {
        $item = ChecklistItem::resolver('Pintura desgastada');

        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->call('eliminarItemChecklist', 'pintura  DESGASTADA')->assertOk();

        $this->assertModelMissing($item);
        $this->assertFalse(Catalogos::checklist()->contains('nombre', 'Pintura desgastada'));
    }

    public function test_un_item_marcado_en_una_orden_se_desactiva_en_vez_de_borrarse(): void
    {
        $item = ChecklistItem::resolver('Pintura desgastada');
        OrdenTrabajo::firstOrFail()->update(['checklist' => [['nombre' => 'Pintura desgastada', 'ok' => true, 'nota' => '', 'manual' => false]]]);

        Livewire::actingAs($this->admin())->test(Formulario::class)->call('eliminarItemChecklist', 'Pintura desgastada');

        $this->assertFalse($item->fresh()->activo);
        $this->assertFalse(Catalogos::checklist()->contains('nombre', 'Pintura desgastada'));
    }

    public function test_deshacer_no_toca_el_servidor_y_el_item_sigue_en_el_catalogo(): void
    {
        // "Deshacer" es del navegador: el borrado se programa y solo llega al servidor si nadie lo deshace.
        $item = ChecklistItem::resolver('Pintura desgastada');
        Livewire::actingAs($this->admin())->test(Formulario::class)->assertOk();

        $this->assertModelExists($item);
        $this->assertTrue(Catalogos::checklist()->contains('nombre', 'Pintura desgastada'));
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString('eliminarItemChecklist(quitado.nombre)', $js);
        $this->assertStringContainsString("document.addEventListener('livewire:navigating', () => BorradoDiferido.vaciar())", $js);
    }

    public function test_eliminar_item_del_checklist_sin_permiso_da_403(): void
    {
        $item = ChecklistItem::resolver('Pintura desgastada');

        Livewire::actingAs($this->sinCatalogos())->test(Formulario::class)
            ->call('eliminarItemChecklist', 'Pintura desgastada')->assertForbidden();

        $this->assertModelExists($item);
    }

    // ───────────── B.2 Servicios ─────────────

    public function test_eliminar_servicio_desde_la_ot_no_agrega_linea_y_las_lineas_guardadas_se_conservan(): void
    {
        $servicio = Servicio::firstOrFail();
        $ot = OrdenTrabajo::firstOrFail();
        $linea = $ot->items()->create(['tipo' => 'servicio_fijo', 'servicio_id' => $servicio->id, 'descripcion' => $servicio->nombre, 'cantidad' => 1, 'precio_unitario' => '25.00', 'subtotal' => '25.00']);

        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->assertSet('items', [])
            ->call('eliminarServicioCatalogo', $servicio->id)
            ->assertSet('items', []);

        $this->assertModelMissing($servicio);
        $this->assertSame([null, $servicio->nombre, '25.00'], [$linea->fresh()->servicio_id, $linea->fresh()->descripcion, $linea->fresh()->precio_unitario]);
        $this->assertFalse(Catalogos::servicios()->contains('id', $servicio->id));
    }

    public function test_la_ot_abierta_con_la_linea_convertida_en_libre_se_guarda(): void
    {
        $servicio = Servicio::firstOrFail();
        $v = Vehiculo::whereHas('cliente', fn ($q) => $q->whereNull('empresa_colaboradora_id'))->firstOrFail();

        // Lo que deja el navegador tras el ×: la línea del servicio borrado pasa a ítem libre con su descripción y precio.
        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)->set('vehiculo_id', $v->id)->set('kilometraje_ingreso', 70000)
            ->call('eliminarServicioCatalogo', $servicio->id)
            ->set('items', [['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => $servicio->nombre, 'cantidad' => '1', 'precio_unitario' => '40.00']])
            ->call('guardar')->assertHasNoErrors();

        $this->assertDatabaseHas('ot_items', ['tipo' => 'libre', 'descripcion' => $servicio->nombre, 'precio_unitario' => '40.00', 'servicio_id' => null]);
    }

    public function test_deshacer_un_servicio_lo_deja_en_el_catalogo(): void
    {
        $servicio = Servicio::firstOrFail();
        $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()
            ->assertSee('data-borrar-servicio', false)->assertSee(__('ordenes.presupuesto.servicio_eliminado'));

        // Sin llamar a eliminarServicioCatalogo (se deshizo en el navegador) el servicio sigue.
        $this->assertModelExists($servicio);
        $this->assertStringContainsString('eliminarServicioCatalogo(quitado.id)', file_get_contents(resource_path('js/app.js')));
    }

    public function test_eliminar_servicio_sin_permiso_da_403(): void
    {
        $servicio = Servicio::firstOrFail();

        Livewire::actingAs($this->sinCatalogos())->test(Formulario::class)
            ->call('eliminarServicioCatalogo', $servicio->id)->assertForbidden();

        $this->assertModelExists($servicio);
    }
}
