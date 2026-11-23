<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Models\ChecklistItem;
use App\Models\Empresa;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Checklist de recepción de la OT: ítems del catálogo, ítems propios de la orden y Observaciones (FASE 1). */
class FormularioOtChecklistTest extends TestCase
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

    public function test_nueva_ot_trae_el_catalogo_sin_marcar_y_sin_campo_de_nota(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);

        $this->assertSame(Catalogos::checklist()->pluck('nombre')->all(), array_column($lw->get('checklist'), 'nombre'));
        $this->assertSame([false], array_values(array_unique(array_column($lw->get('checklist'), 'ok'))));

        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();
        $this->assertStringNotContainsString('wire:model="checklist.', $html, 'El checklist vive en Alpine y ya no edita notas por ítem.');
        $this->assertStringNotContainsString('<th>Nota</th>', $html);
        $this->assertStringContainsString(__('ordenes.recepcion.agregar_item'), $html);
        $this->assertStringContainsString(e(__('ordenes.recepcion.observaciones_placeholder')), $html);
    }

    public function test_guarda_items_marcados_propios_y_observaciones_sin_tocar_el_catalogo(): void
    {
        $catalogoAntes = ChecklistItem::orderBy('id')->get(['id', 'nombre', 'activo', 'orden'])->toArray();
        $primero = Catalogos::checklist()->first()->nombre;
        $obs = "Cliente reporta ruido al frenar.\n- {$primero}\n- Antena doblada";

        $this->nuevaOt()
            ->set('checklist', $this->checklistCon([0], ['  Antena   doblada ']))
            ->set('observaciones_recepcion', $obs)
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame($obs, $ot->observaciones_recepcion);
        $this->assertTrue($ot->checklist[0]['ok']);
        $this->assertFalse($ot->checklist[1]['ok']);
        $propio = collect($ot->checklist)->firstWhere('manual', true);
        ksort($propio); // el tipo JSON de MySQL reordena las claves
        $this->assertSame(['manual' => true, 'nombre' => 'Antena doblada', 'nota' => '', 'ok' => true], $propio);

        $this->assertSame($catalogoAntes, ChecklistItem::orderBy('id')->get(['id', 'nombre', 'activo', 'orden'])->toArray(),
            'Los ítems propios de una OT no van al catálogo.');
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

    public function test_mas_items_propios_que_el_maximo_da_error(): void
    {
        config(['taller.ordenes.checklist.manuales_max' => 2]);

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
        \Illuminate\Support\Facades\DB::table('ordenes_trabajo')->where('id', $ot->id)->update(['checklist' => json_encode($reordenado)]);
        $ot = $ot->fresh();
        $antes = \App\Models\Auditoria::count();

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])->call('guardar')->assertHasNoErrors();

        $nuevas = \App\Models\Auditoria::where('id', '>', 0)->latest('id')->take(\App\Models\Auditoria::count() - $antes)->get();
        $this->assertFalse($nuevas->contains(fn ($a) => array_key_exists('checklist', $a->valores_despues ?? [])),
            'Un guardado sin cambios no debe registrar el checklist como modificado.');
        $this->assertSame($reordenado, $ot->fresh()->checklist, 'No se reescribe.');
    }

    public function test_ot_antigua_conserva_y_muestra_sus_notas_por_item(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        $nota = collect($ot->checklist)->pluck('nota')->filter()->first();
        $this->assertNotEmpty($nota, 'Los datos de demo traen una nota por ítem.');

        // Detalle (editar): la nota llega al checklist de solo lectura y sobrevive al guardar.
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->assertSet('checklist.1.nota', $nota)
            ->set('diagnostico', 'Revisión general')
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame($nota, collect($ot->fresh()->checklist)->pluck('nota')->filter()->first());

        $html = $this->actingAs($this->admin())->get(route('ordenes.edit', $ot))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('ordenes.recepcion.nota')), $html, 'El detalle tiene dónde mostrar la nota.');

        // PDF: la vista sigue imprimiendo la nota.
        $ot = $ot->fresh(['vehiculo.modelo.marca', 'cliente.empresaColaboradora', 'asesor', 'tecnico', 'sede', 'items']);
        $pdf = view('pdf.orden', ['orden' => $ot, 'empresa' => Empresa::actual(), 'qr' => ''])->render();
        $this->assertStringContainsString(e($nota), $pdf);
    }
}
