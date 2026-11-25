<?php

namespace Tests\Feature;

use App\Livewire\Configuracion\Catalogos;
use App\Models\ChecklistItem;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Support\Catalogos as CacheCatalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Catálogos: servicios por categoría (máx. 4 destacados) y checklist de recepción. */
class CatalogosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::where('cedula', '1710000009')->firstOrFail());
    }

    public function test_no_hay_pestana_de_marcas_y_modelos(): void
    {
        $this->get('/panel/catalogos')->assertOk()->assertDontSee('Marcas y modelos')->assertSee('Checklist de recepción')->assertSee('Mantenimiento preventivo');
    }

    public function test_no_deja_marcar_un_quinto_destacado(): void
    {
        // El catálogo trae 3 destacados: se completa el cuarto y se prueba con un quinto.
        Servicio::create(['nombre' => 'Revisión de frenos', 'categoria' => 'Seguridad vehicular', 'activo' => true, 'destacado' => true, 'orden' => 4]);
        $otro = Servicio::create(['nombre' => 'Revisión de luces', 'categoria' => 'Seguridad vehicular', 'activo' => true, 'destacado' => false, 'orden' => 5]);

        Livewire::test(Catalogos::class)->call('editarServicio', $otro->id)->set('servicio.destacado', true)
            ->call('guardarServicio')->assertHasErrors('servicio.destacado');
        $this->assertFalse($otro->fresh()->destacado);

        // Quitando uno, sí.
        $uno = Servicio::where('destacado', true)->firstOrFail();
        Livewire::test(Catalogos::class)->call('editarServicio', $uno->id)->set('servicio.destacado', false)->call('guardarServicio')->assertHasNoErrors();
        Livewire::test(Catalogos::class)->call('editarServicio', $otro->id)->set('servicio.destacado', true)->call('guardarServicio')->assertHasNoErrors();
        $this->assertTrue(CacheCatalogos::servicios()->firstWhere('id', $otro->id)->destacado);
    }

    public function test_editar_un_destacado_no_cuenta_contra_si_mismo(): void
    {
        $uno = Servicio::where('destacado', true)->firstOrFail();
        Livewire::test(Catalogos::class)->call('editarServicio', $uno->id)->set('servicio.precio_referencial', '35.50')->call('guardarServicio')->assertHasNoErrors();
        $this->assertSame('35.50', $uno->fresh()->precio_referencial);
    }

    public function test_crear_servicio_con_categoria_y_sin_repetir_nombre(): void
    {
        $lw = Livewire::test(Catalogos::class)->call('nuevoServicio')->set('servicio.nombre', 'lavado  EXTERIOR')->set('servicio.precio_referencial', '5');
        $lw->call('guardarServicio')->assertHasErrors('servicio.nombre');
        $lw->set('servicio.nombre', 'Lavado de chasis')->set('servicio.categoria', 'Limpieza y estética')->call('guardarServicio')->assertHasNoErrors();
        $this->assertSame('Limpieza y estética', Servicio::where('nombre', 'Lavado de chasis')->value('categoria'));
    }

    public function test_un_servicio_usado_en_ordenes_no_se_elimina(): void
    {
        $usado = Servicio::has('items')->firstOrFail();
        $libre = Servicio::create(['nombre' => 'Servicio sin uso', 'categoria' => 'Limpieza y estética', 'activo' => true]);

        Livewire::test(Catalogos::class)->call('eliminarServicio', $usado->id)->assertDispatched('toast', tipo: 'error')->call('eliminarServicio', $libre->id);
        $this->assertModelExists($usado);
        $this->assertModelMissing($libre);
    }

    public function test_los_inactivos_no_llegan_a_la_ot_hasta_activarlos(): void
    {
        $futuro = Servicio::create(['nombre' => 'Mecánica general', 'categoria' => 'Mecánica', 'activo' => false]);
        $this->assertFalse(CacheCatalogos::servicios()->contains('id', $futuro->id));

        Livewire::test(Catalogos::class)->call('toggleServicio', $futuro->id);
        $this->assertTrue(CacheCatalogos::servicios()->contains('id', $futuro->id));
    }

    public function test_checklist_renombrar_desactivar_y_eliminar(): void
    {
        $luces = ChecklistItem::create(['nombre' => 'luces']);
        ChecklistItem::create(['nombre' => 'Antena']);
        $this->assertSame('Luces', $luces->nombre, 'Primera letra en mayúscula.');

        $lw = Livewire::test(Catalogos::class)->set('tab', 'checklist');
        $lw->call('renombrarChecklist', $luces->id)->set('c_renombrar', 'ANTENA')->call('guardarNombreChecklist')->assertHasErrors('c_renombrar');
        $lw->set('c_renombrar', '  luces   altas ')->call('guardarNombreChecklist')->assertHasNoErrors()->assertSet('renombrandoId', null);
        $this->assertSame('Luces altas', $luces->fresh()->nombre);

        $lw->call('toggleChecklist', $luces->id);
        $this->assertFalse(CacheCatalogos::checklist()->contains('id', $luces->id));
        $lw->call('eliminarChecklist', $luces->id);
        $this->assertModelMissing($luces);
    }

    public function test_un_item_marcado_en_una_orden_no_se_elimina_y_uno_solo_listado_si(): void
    {
        $usado = ChecklistItem::create(['nombre' => 'Rayón en la puerta']);
        $listado = ChecklistItem::create(['nombre' => 'Gata']);
        OrdenTrabajo::firstOrFail()->update(['checklist' => [
            ['nombre' => 'Rayón en la puerta', 'ok' => true, 'nota' => '', 'manual' => false],
            ['nombre' => 'Gata', 'ok' => false, 'nota' => '', 'manual' => false],
        ]]);

        Livewire::test(Catalogos::class)->call('eliminarChecklist', $usado->id)->assertDispatched('toast', tipo: 'error')->call('eliminarChecklist', $listado->id);
        $this->assertModelExists($usado);
        $this->assertModelMissing($listado);
    }

    public function test_agregar_repetido_da_error(): void
    {
        ChecklistItem::create(['nombre' => 'Antena']);
        Livewire::test(Catalogos::class)->set('c_nombre', ' antena ')->call('agregarChecklist')->assertHasErrors('c_nombre');
        $this->assertSame(1, ChecklistItem::count());
    }
}
