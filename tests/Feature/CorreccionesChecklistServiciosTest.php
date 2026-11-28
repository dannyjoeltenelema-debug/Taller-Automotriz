<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Models\ChecklistItem;
use App\Models\OrdenTrabajo;
use App\Models\OtItem;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use App\Support\TextoVinetas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/**
 * Correcciones: checklist sin catálogo inicial, viñetas en Observaciones y catálogo de servicios reducido a 3
 * (migraciones de datos 2026_11_29_000001 y 2026_11_29_000002, que se aplican sobre una BD ya sembrada).
 */
class CorreccionesChecklistServiciosTest extends TestCase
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

    /** Las migraciones de datos solo hacen DML: se ejecutan dentro de la transacción del test. */
    private function migrar(string $archivo): void
    {
        (require database_path('migrations/'.$archivo))->up();
    }

    // ───────────── Checklist ─────────────

    public function test_la_migracion_vacia_el_catalogo_precargado_sin_tocar_las_ot(): void
    {
        $precargados = ['Luces delanteras y posteriores', 'Plumas limpiaparabrisas', 'Llanta de emergencia', 'Gata y llave de ruedas',
            'Radio / pantalla', 'Golpes o rayones visibles', 'Documentos (matrícula)', 'Tapacubos completos'];
        foreach ($precargados as $i => $nombre) {
            ChecklistItem::create(['nombre' => $nombre, 'orden' => $i + 1]);
        }
        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['observaciones_recepcion' => "- Luces delanteras y posteriores\n- Rayón", 'checklist' => [['nombre' => 'Luces delanteras y posteriores', 'ok' => true, 'nota' => '', 'manual' => false]]]);
        Catalogos::checklist(); // caché caliente: la migración debe invalidarla

        $this->migrar('2026_11_29_000001_vacia_catalogo_checklist.php');

        $this->assertSame(0, ChecklistItem::count());
        $this->assertCount(0, Catalogos::checklist());
        $ot->refresh();
        $this->assertSame("- Luces delanteras y posteriores\n- Rayón", $ot->observaciones_recepcion);
        $this->assertSame('Luces delanteras y posteriores', $ot->checklist[0]['nombre']);
    }

    public function test_una_ot_nueva_arranca_sin_checklist(): void
    {
        Livewire::actingAs($this->admin())->test(Formulario::class)->assertSet('checklist', []);
    }

    public function test_agregar_un_item_lo_guarda_sin_duplicar_por_mayusculas(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);
        $this->assertSame('Antena de radio', $lw->instance()->crearItemChecklist('antena de radio')['nombre']);
        $this->assertSame('Antena de radio', $lw->instance()->crearItemChecklist('ANTENA DE RADIO')['nombre']);
        $this->assertSame('Antena de radio', $lw->instance()->crearItemChecklist('  Antena  de  RADIO ')['nombre']);

        $this->assertSame(1, ChecklistItem::count());
        $this->assertSame(['Antena de radio'], Catalogos::checklist()->pluck('nombre')->all(), 'Aparece en las próximas órdenes.');
    }

    public function test_las_observaciones_se_guardan_como_lista_con_vinetas(): void
    {
        $v = Vehiculo::firstOrFail();
        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)->set('vehiculo_id', $v->id)->set('kilometraje_ingreso', 50000)
            ->set('observaciones_recepcion', "sdfsdf\n\n- \n-Ruido al frenar\n  - Antena doblada  \n-\n- - Doble guion\r\n")
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame(
            "- sdfsdf\n- Ruido al frenar\n- Antena doblada\n- Doble guion",
            OrdenTrabajo::latest('id')->firstOrFail()->observaciones_recepcion,
        );
    }

    public function test_observaciones_solo_con_vinetas_vacias_se_guardan_como_null(): void
    {
        $this->assertSame('', TextoVinetas::normalizar("- \n-\n\n"));
        $this->assertSame('- Uno', TextoVinetas::normalizar('Uno'));
    }

    public function test_el_textarea_usa_la_directiva_de_vinetas(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<textarea id="ot-observaciones"[^>]*x-model="obs"[^>]*x-vinetas/', $html);
        $this->assertStringNotContainsString('wire:model.live="observaciones_recepcion"', $html, 'Sin petición por tecla.');
    }

    // ───────────── Servicios ─────────────

    /**
     * Esa migración escribe columnas que 2026_12_01_000003 quitó: se vuelven a poner con su down() (DDL), así que
     * esta prueba solo corre en SQLite (en MySQL el DDL hace commit implícito y rompe RefreshDatabase).
     */
    public function test_la_migracion_deja_exactamente_los_3_servicios_con_su_categoria(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Requiere DDL dentro de la transacción del test.');
        }
        if (! Schema::hasColumn('servicios', 'categoria')) {
            (require database_path('migrations/2026_12_01_000003_servicios_sin_categoria_estado_destacado_ni_orden.php'))->down();
        }
        // Como la BD del dueño: servicios antiguos sin categoría, uno de los 3 con precio y otro escrito distinto.
        DB::table('ot_items')->update(['servicio_id' => null]);
        DB::table('servicios')->delete();
        foreach ([['ABC de motor', 85], ['Alineación y balanceo', 28], ['cambio de aceite DE MOTOR', 35], ['Diagnóstico por escáner', 20]] as [$n, $p]) {
            DB::table('servicios')->insert(['nombre' => $n, 'precio_referencial' => $p, 'activo' => true]);
        }

        $this->migrar('2026_11_29_000002_reduce_catalogo_servicios.php');

        $this->assertSame([
            'Cambio de aceite de motor' => 'Mantenimiento preventivo',
            'Lavado exterior' => 'Limpieza y estética',
            'Limpieza interior completa' => 'Limpieza y estética',
        ], DB::table('servicios')->orderBy('orden')->pluck('categoria', 'nombre')->all());
        $this->assertSame(3, DB::table('servicios')->where('activo', true)->where('destacado', true)->count());
        $this->assertEquals(35, DB::table('servicios')->where('nombre', 'Cambio de aceite de motor')->value('precio_referencial'), 'Conserva el precio que tenía.');
        $this->assertEquals(0, DB::table('servicios')->where('nombre', 'Lavado exterior')->value('precio_referencial'), 'Nuevo: 0.00, sin inventar precios.');

        // Idempotente: correrla otra vez no duplica nada.
        $this->migrar('2026_11_29_000002_reduce_catalogo_servicios.php');
        $this->assertSame(3, DB::table('servicios')->count());
    }

    /** Eliminar un servicio en Catálogos es definitivo: las OT conservan su línea (FK nullOnDelete). */
    public function test_una_ot_antigua_conserva_la_linea_de_un_servicio_borrado(): void
    {
        $viejo = Servicio::create(['nombre' => 'ABC de motor', 'precio_referencial' => 85]);
        $ot = OrdenTrabajo::where('estado', 'entregado')->firstOrFail();
        $linea = $ot->items()->create(['tipo' => 'servicio_fijo', 'servicio_id' => $viejo->id, 'descripcion' => 'ABC de motor', 'cantidad' => 1, 'precio_unitario' => 85, 'subtotal' => 85]);

        Livewire::actingAs($this->admin())->test(\App\Livewire\Configuracion\Catalogos::class)->call('eliminarServicio', $viejo->id);

        $this->assertModelMissing($viejo);
        $linea = OtItem::findOrFail($linea->id);
        $this->assertNull($linea->servicio_id);
        $this->assertSame(['ABC de motor', '1.00', '85.00', '85.00'], [$linea->descripcion, (string) $linea->cantidad, (string) $linea->precio_unitario, (string) $linea->subtotal]);

        $this->actingAs($this->admin());
        $this->get(route('ordenes.edit', $ot))->assertOk()->assertSee('ABC de motor');
        $this->get(route('ordenes.pdf', $ot))->assertOk();
        $this->get(route('vehiculos.show', $ot->vehiculo_id))->assertOk()->assertSee('ABC de motor');
        $this->get(route('publico.vehiculo', $ot->vehiculo->qr_token))->assertOk()->assertSee('ABC de motor');
    }

    public function test_una_ot_antigua_con_servicio_borrado_se_puede_volver_a_guardar(): void
    {
        $viejo = Servicio::create(['nombre' => 'ABC de motor', 'precio_referencial' => 85]);
        $ot = OrdenTrabajo::where('estado', 'recibido')->firstOrFail();
        $ot->items()->create(['tipo' => 'servicio_fijo', 'servicio_id' => $viejo->id, 'descripcion' => 'ABC de motor', 'cantidad' => 1, 'precio_unitario' => 85, 'subtotal' => 85]);
        Livewire::actingAs($this->admin())->test(\App\Livewire\Configuracion\Catalogos::class)->call('eliminarServicio', $viejo->id);

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot->fresh()])
            ->call('guardar')->assertHasNoErrors();

        $linea = $ot->items()->where('descripcion', 'ABC de motor')->sole();
        $this->assertSame(['libre', null, '85.00'], [$linea->tipo, $linea->servicio_id, (string) $linea->precio_unitario]);
    }

    public function test_la_ot_recibe_los_3_servicios_como_botones(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();
        foreach (['Cambio de aceite de motor', 'Lavado exterior', 'Limpieza interior completa'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        $this->assertSame(3, Catalogos::servicios()->count());
    }
}
