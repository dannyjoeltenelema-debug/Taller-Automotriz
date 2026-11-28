<?php

namespace Tests\Feature;

use App\Livewire\Configuracion\Catalogos;
use App\Models\ChecklistItem;
use App\Models\OrdenTrabajo;
use App\Models\OtItem;
use App\Models\Servicio;
use App\Models\User;
use App\Services\ServiciosDestacados;
use App\Support\Catalogos as CacheCatalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Catálogos: servicios en una sola tabla (sin categoría ni estado; destacados por uso) y checklist de recepción. */
class CatalogosTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->administrador());
        // Punto de partida conocido: ninguna línea de servicio fijo en las OT de demo.
        OtItem::where('tipo', 'servicio_fijo')->get()->each->delete();
        ServiciosDestacados::olvidar();
    }

    /** Crea $n OT con fecha de ingreso hace $dias días, cada una con una línea del servicio. */
    private function usar(Servicio $s, int $n = 1, int $dias = 1): void
    {
        $base = OrdenTrabajo::firstOrFail();
        for ($i = 0; $i < $n; $i++) {
            DB::transaction(function () use ($base, $s, $dias) {
                $ot = OrdenTrabajo::create([
                    'sede_id' => $base->sede_id, 'vehiculo_id' => $base->vehiculo_id, 'cliente_id' => $base->cliente_id,
                    'asesor_id' => $base->asesor_id, 'fecha_ingreso' => now()->subDays($dias), 'kilometraje_ingreso' => 1000,
                ]);
                $ot->items()->create(['tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => $s->nombre, 'cantidad' => 1, 'precio_unitario' => 10, 'subtotal' => 10]);
                $ot->touch(); // la línea se agrega después de crear la OT, como en el formulario (guardar la OT invalida la caché)
            });
        }
    }

    private function servicio(string $nombre): Servicio
    {
        return Servicio::create(['nombre' => $nombre, 'precio_referencial' => 5]);
    }

    /** @return list<string> nombres destacados, en orden */
    private function destacados(): array
    {
        return app(ServiciosDestacados::class)->ordenar(CacheCatalogos::servicios())->where('destacado', true)->pluck('nombre')->values()->all();
    }

    public function test_tabla_sin_categorias_ni_estado_con_las_columnas_exactas(): void
    {
        $html = $this->get('/panel/catalogos')->assertOk()->assertDontSee('Marcas y modelos')->assertSee('Checklist de recepción')
            ->assertDontSee('Mantenimiento preventivo')->assertDontSee('Limpieza y estética')->assertDontSee('Desactivar')
            ->assertSee('Los servicios destacados se calculan automáticamente según su uso en las órdenes de los últimos 90 días')
            ->getContent();
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th[^>]*>(.*?)<\/th>/s', $m[1], $th);
        $this->assertSame(['Orden', 'Servicio', 'Descripción', 'Precio ref.', 'Destacado', 'Acciones'], array_map('trim', $th[1]));
    }

    public function test_las_columnas_eliminadas_ya_no_existen(): void
    {
        foreach (['categoria', 'activo', 'destacado', 'orden'] as $columna) {
            $this->assertFalse(Schema::hasColumn('servicios', $columna), $columna);
        }
        $this->assertSame(['nombre', 'descripcion', 'precio_referencial'], (new Servicio)->getFillable());
        $this->assertNull(config('taller.ordenes.destacados_max'));
    }

    public function test_destacado_se_calcula_por_uso_con_la_cantidad_de_config_y_empates_por_nombre(): void
    {
        [$aceite, $lavado, $limpieza] = [Servicio::where('nombre', 'Cambio de aceite de motor')->sole(), Servicio::where('nombre', 'Lavado exterior')->sole(), Servicio::where('nombre', 'Limpieza interior completa')->sole()];
        $frenos = $this->servicio('Revisión de frenos');
        $this->servicio('Alineación'); // 0 usos: nunca destacado

        $this->assertSame([], $this->destacados(), 'Sin uso no hay destacados.');

        $this->usar($frenos, 3);
        $this->usar($lavado, 2);
        $this->usar($aceite, 1);
        $this->usar($limpieza, 1);
        // Top 3: frenos (3), lavado (2) y, por empate de 1, "Cambio de aceite…" antes que "Limpieza…".
        $this->assertSame(['Revisión de frenos', 'Lavado exterior', 'Cambio de aceite de motor'], $this->destacados());

        config(['taller.servicios_destacados_cantidad' => 1]);
        $this->assertSame(['Revisión de frenos'], $this->destacados());
    }

    public function test_respeta_los_dias_de_config(): void
    {
        $viejo = $this->servicio('Revisión de frenos');
        $this->usar($viejo, 2, dias: 120);
        $this->assertSame([], $this->destacados(), 'Usos de hace 120 días no cuentan con la ventana de 90.');

        config(['taller.servicios_destacados_dias' => 180]);
        ServiciosDestacados::olvidar();
        $this->assertSame(['Revisión de frenos'], $this->destacados());
    }

    public function test_el_uso_cuenta_ot_distintas_y_se_calcula_con_una_consulta_en_cache(): void
    {
        $s = $this->servicio('Revisión de frenos');
        $this->usar($s, 1);
        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $ot->items()->create(['tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => 'Otra vez', 'cantidad' => 1, 'precio_unitario' => 1, 'subtotal' => 1]);
        ServiciosDestacados::olvidar();

        DB::enableQueryLog();
        $usos = app(ServiciosDestacados::class)->usos();
        app(ServiciosDestacados::class)->usos();
        $consultas = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'ot_items'))->count();
        DB::disableQueryLog();

        $this->assertSame(1, $usos[$s->id], 'Dos líneas en la misma OT = 1 uso.');
        $this->assertSame(1, $consultas);
    }

    public function test_la_tabla_ordena_por_uso_y_numera_la_fila(): void
    {
        $frenos = $this->servicio('Revisión de frenos');
        $this->usar($frenos, 2);

        $servicios = Livewire::test(Catalogos::class)->viewData('servicios');
        $this->assertSame('Revisión de frenos', $servicios->first()->nombre);
        $this->assertTrue($servicios->first()->destacado);
        $this->assertSame(['Cambio de aceite de motor', 'Lavado exterior', 'Limpieza interior completa'], $servicios->slice(1)->pluck('nombre')->values()->all(), 'Sin uso: por nombre.');
    }

    public function test_formulario_solo_servicio_descripcion_y_precio(): void
    {
        $lw = Livewire::test(Catalogos::class)->call('nuevoServicio')
            ->assertSet('servicio', ['nombre' => '', 'descripcion' => '', 'precio_referencial' => ''])
            ->assertDontSee('Categoría')->assertDontSee('Destacado (botón fijo');

        $lw->set('servicio.nombre', 'lavado  EXTERIOR')->set('servicio.precio_referencial', '5')->call('guardarServicio')->assertHasErrors('servicio.nombre');
        $lw->set('servicio.nombre', 'Lavado de chasis')->set('servicio.precio_referencial', '-1')->call('guardarServicio')->assertHasErrors('servicio.precio_referencial');
        $lw->set('servicio.precio_referencial', '5.123')->call('guardarServicio')->assertHasErrors('servicio.precio_referencial');
        $lw->set('servicio.precio_referencial', '')->call('guardarServicio')->assertHasErrors('servicio.precio_referencial');
        $lw->set('servicio.precio_referencial', '12.50')->call('guardarServicio')->assertHasNoErrors();
        $this->assertSame('12.50', Servicio::where('nombre', 'Lavado de chasis')->value('precio_referencial'));

        $uno = Servicio::where('nombre', 'Lavado exterior')->sole();
        Livewire::test(Catalogos::class)->call('editarServicio', $uno->id)->set('servicio.precio_referencial', '35.50')->call('guardarServicio')->assertHasNoErrors();
        $this->assertSame('35.50', $uno->fresh()->precio_referencial);
    }

    public function test_eliminar_es_definitivo_y_las_ot_conservan_la_linea(): void
    {
        $s = $this->servicio('Revisión de frenos');
        $this->usar($s, 1);
        $linea = OtItem::where('servicio_id', $s->id)->sole();

        Livewire::test(Catalogos::class)->call('eliminarServicio', $s->id)->assertDispatched('toast');

        $this->assertModelMissing($s);
        $this->assertSame([null, 'Revisión de frenos', '10.00'], [$linea->fresh()->servicio_id, $linea->fresh()->descripcion, (string) $linea->fresh()->precio_unitario]);
        $this->assertFalse(CacheCatalogos::servicios()->contains('id', $s->id));
    }

    public function test_un_servicio_nuevo_sin_uso_aparece_como_boton_en_la_ot(): void
    {
        $nuevo = $this->servicio('Diagnóstico eléctrico');
        $this->usar(Servicio::where('nombre', 'Lavado exterior')->sole(), 1);

        $this->get('/panel/ordenes/nueva')->assertOk()->assertSee('Diagnóstico eléctrico');
        $servicios = Livewire::test(\App\Livewire\Ordenes\Formulario::class)->viewData('servicios');

        $this->assertTrue($servicios->contains('id', $nuevo->id));
        $this->assertSame('Lavado exterior', $servicios->first()->nombre, 'Los más usados primero.');
        $this->assertTrue($servicios->first()->destacado);
        $this->assertFalse($servicios->firstWhere('id', $nuevo->id)->destacado);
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
