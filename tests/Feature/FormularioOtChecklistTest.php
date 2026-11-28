<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Models\Auditoria;
use App\Models\ChecklistItem;
use App\Models\Empresa;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Checklist de recepción de la OT: ítems del catálogo, ítems propios de la orden y Observaciones (FASE 1). */
class FormularioOtChecklistTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** El catálogo se siembra vacío: lo construyen los usuarios. */
    private function catalogo(string ...$nombres): void
    {
        foreach ($nombres ?: ['Luces', 'Llanta de emergencia'] as $i => $n) {
            ChecklistItem::create(['nombre' => $n, 'orden' => $i + 1]);
        }
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    /** Nueva OT lista para guardar (cliente, vehículo y km), sin tocar el checklist. */
    private function nuevaOt(): Testable
    {
        $v = Vehiculo::firstOrFail();

        return Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)
            ->set('vehiculo_id', $v->id)
            ->set('kilometraje_ingreso', 50000);
    }

    /** Checklist como lo arma el navegador: el del catálogo con algunos marcados + los propios. */
    private function checklistCon(array $marcados, array $propios): array
    {
        $lista = Catalogos::checklist()->values()->map(fn ($c, $i) => [
            'nombre' => $c->nombre, 'ok' => in_array($i, $marcados, true), 'nota' => '', 'manual' => false,
        ])->all();
        foreach ($propios as $nombre) {
            $lista[] = ['nombre' => $nombre, 'ok' => true, 'nota' => '', 'manual' => true];
        }

        return $lista;
    }

    public function test_nueva_ot_empieza_vacia_y_luego_trae_el_catalogo_sin_marcar(): void
    {
        Livewire::actingAs($this->admin())->test(Formulario::class)->assertSet('checklist', []);

        $this->catalogo();
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);
        $this->assertSame(['Luces', 'Llanta de emergencia'], array_column($lw->get('checklist'), 'nombre'));
        $this->assertSame([false, false], array_column($lw->get('checklist'), 'ok'));

        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();
        $this->assertStringNotContainsString('wire:model="checklist.', $html, 'El checklist vive en Alpine.');
        $this->assertStringContainsString('@keydown.enter.prevent="agregar()"', $html, 'Enter agrega el ítem sin enviar el formulario.');
        $this->assertStringContainsString(e(__('ordenes.recepcion.observaciones_placeholder')), $html);
    }

    public function test_agregar_un_item_lo_guarda_en_el_catalogo_normalizado_y_sin_duplicar(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);

        $lw->call('crearItemChecklist', '  llanta   de emergencia ')->assertReturned(['nombre' => 'Llanta de emergencia', 'error' => null]);
        // Ya existe (sin distinguir mayúsculas ni espacios): se usa el existente.
        $lw->call('crearItemChecklist', 'LLANTA  DE EMERGENCIA')->assertReturned(['nombre' => 'Llanta de emergencia', 'error' => null]);
        $this->assertSame(['Llanta de emergencia'], ChecklistItem::pluck('nombre')->all());

        // Aparece en la siguiente orden.
        $this->assertSame(['Llanta de emergencia'], array_column(Livewire::actingAs($this->admin())->test(Formulario::class)->get('checklist'), 'nombre'));
    }

    public function test_agregar_un_item_invalido_devuelve_el_error_y_no_lo_guarda(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);
        foreach (['   ' => 'error_vacio', '<b>x</b>' => 'error_html'] as $nombre => $clave) {
            $lw->call('crearItemChecklist', $nombre)->assertReturned(['nombre' => null, 'error' => __('ordenes.recepcion.'.$clave)]);
        }
        $this->assertSame(0, ChecklistItem::count());
    }

    /** La lógica de marcar/anotar vive en el navegador: se vigila que el ítem nuevo use la misma línea "- Nombre". */
    public function test_el_item_nuevo_se_anota_con_el_mismo_formato_que_uno_existente(): void
    {
        $js = file_get_contents(resource_path('js/app.js'));
        $this->assertStringContainsString("return '- ' + it.nombre", $js);
        $this->assertStringContainsString('this.marcar(this.buscar(nombre), true)', $js, 'El ítem nuevo pasa por el mismo marcar() que los demás.');
        $this->assertSame(1, substr_count($js, 'ok ? this.anotar(this.linea(it)) : this.desanotar(this.linea(it))'));
    }

    public function test_guarda_items_marcados_y_observaciones(): void
    {
        $this->catalogo('Luces', 'Antena');
        $obs = "Cliente reporta ruido al frenar.\n- Luces";

        $this->nuevaOt()
            ->set('checklist', $this->checklistCon([0], []))
            ->set('observaciones_recepcion', $obs)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame("- Cliente reporta ruido al frenar.
- Luces", $ot->observaciones_recepcion, 'Se guarda como lista con viñetas.');
        $this->assertSame([true, false], array_column($ot->checklist, 'ok'));
    }

    public static function itemsInvalidos(): array
    {
        return [
            'vacío' => ['   '],
            'con HTML' => ['<b>Antena</b>'],
            'con script' => ['Antena <script>alert(1)</script>'],
            'demasiado largo' => [str_repeat('a', 101)],
        ];
    }

    #[DataProvider('itemsInvalidos')]
    public function test_item_propio_invalido_da_error_en_su_campo(string $nombre): void
    {
        $indice = Catalogos::checklist()->count();

        $this->nuevaOt()
            ->set('checklist', $this->checklistCon([], [$nombre]))
            ->call('guardar')
            ->assertHasErrors(["checklist.{$indice}.nombre"]);

        $this->assertSame(0, OrdenTrabajo::where('kilometraje_ingreso', 50000)->count());
    }

    public function test_mas_items_que_el_maximo_da_error(): void
    {
        config(['taller.ordenes.checklist.items_max' => 2]);

        $this->nuevaOt()
            ->set('checklist', $this->checklistCon([], ['Uno', 'Dos', 'Tres']))
            ->call('guardar')
            ->assertHasErrors(['checklist']);
    }

    public function test_guardar_sin_cambios_no_audita_el_checklist_aunque_el_json_tenga_otro_orden_de_claves(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        // Como lo devuelve MySQL: claves ordenadas por su tipo JSON, distinto del orden en que se guardaron.
        $reordenado = collect($ot->checklist)->map(fn ($c) => ['ok' => (bool) $c['ok'], 'nota' => (string) ($c['nota'] ?? ''), 'manual' => false, 'nombre' => $c['nombre']])->all();
        DB::table('ordenes_trabajo')->where('id', $ot->id)->update(['checklist' => json_encode($reordenado)]);
        $ot = $ot->fresh();
        $antes = Auditoria::count();

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])->call('guardar')->assertHasNoErrors();

        $nuevas = Auditoria::where('id', '>', 0)->latest('id')->take(Auditoria::count() - $antes)->get();
        $this->assertFalse($nuevas->contains(fn ($a) => array_key_exists('checklist', $a->valores_despues ?? [])),
            'Un guardado sin cambios no debe registrar el checklist como modificado.');
        $this->assertSame($reordenado, $ot->fresh()->checklist, 'No se reescribe.');
    }

    public function test_ot_antigua_conserva_y_muestra_sus_notas_por_item(): void
    {
        $nota = 'Rayón leve puerta posterior derecha';
        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['checklist' => [['nombre' => 'Luces', 'ok' => true, 'nota' => ''], ['nombre' => 'Golpes', 'ok' => false, 'nota' => $nota]]]);
        $ot = $ot->fresh();

        // Detalle (editar): la nota llega al checklist de solo lectura y sobrevive al guardar.
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->assertSet('checklist.1.nota', $nota)
            ->set('observaciones_recepcion', 'Revisión general')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame($nota, collect($ot->fresh()->checklist)->pluck('nota')->filter()->first());

        $html = $this->actingAs($this->admin())->get(route('ordenes.edit', $ot))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('ordenes.recepcion.nota')), $html, 'El detalle tiene dónde mostrar la nota.');

        // PDF: la vista sigue imprimiendo la nota.
        $ot = $ot->fresh(['vehiculo.marca', 'cliente.empresaColaboradora', 'asesor', 'tecnico', 'sede', 'items']);
        $pdf = view('pdf.orden', ['orden' => $ot, 'empresa' => Empresa::actual(), 'qr' => ''])->render();
        $this->assertStringContainsString(e($nota), $pdf);
    }
}
