<?php

namespace Tests\Feature;

use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Estructura del formulario de OT (FASE 3): tarjetas iguales con ancla, textos desde lang y barra de acciones. */
class FormularioOtDisenoTest extends TestCase
{
    use RefreshDatabase;

    private const SECCIONES = ['cliente', 'ingreso', 'recepcion', 'diagnostico', 'tecnico', 'resumen', 'cobro'];

    private const TARJETAS = 8; // las 7 secciones + Progreso (FASE 4)

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function html(string $url): string
    {
        return $this->actingAs(User::where('cedula', '1710000009')->firstOrFail())->get($url)->assertOk()->getContent();
    }

    public function test_nueva_ot_tiene_una_tarjeta_por_seccion_con_titulo_y_ancla(): void
    {
        $html = $this->html('/panel/ordenes/nueva');

        foreach (self::SECCIONES as $s) {
            $this->assertStringContainsString('id="ot-seccion-'.$s.'" class="seccion-ot"', $html, "Falta la sección {$s}.");
            $this->assertStringContainsString(e(__("ordenes.secciones.{$s}.titulo")), $html);
        }
        $this->assertSame(self::TARJETAS, substr_count($html, 'class="seccion-ot"'));

        // Una sola jerarquía de cajas: el formulario ya no usa la cabecera gris de .panel.
        $form = substr($html, strpos($html, 'ot-seccion-cliente'), strpos($html, 'barra-ot') - strpos($html, 'ot-seccion-cliente'));
        $this->assertStringNotContainsString('panel-head', $form);
    }

    public function test_recepcion_muestra_km_y_combustible_arriba_del_checklist(): void
    {
        $html = $this->html('/panel/ordenes/nueva');
        $recepcion = strpos($html, 'id="ot-seccion-recepcion"');

        foreach (['kilometraje_ingreso', 'proximo_kilometraje', 'nivel_combustible'] as $campo) {
            $pos = strpos($html, 'wire:model.live.debounce.500ms="'.$campo.'"') ?: strpos($html, 'wire:model.blur="'.$campo.'"') ?: strpos($html, 'wire:model="'.$campo.'"');
            $this->assertNotFalse($pos, $campo);
            $this->assertGreaterThan($recepcion, $pos, "{$campo} va en Recepción.");
            $this->assertLessThan(strpos($html, 'checklistRecepcion('), $pos, "{$campo} va arriba de Observaciones y checklist.");
        }
    }

    public function test_barra_inferior_con_cancelar_y_un_solo_guardar(): void
    {
        $html = $this->html('/panel/ordenes/nueva');
        $barra = substr($html, strpos($html, 'class="barra-ot"'));

        $this->assertSame(1, substr_count($html, e(__('ordenes.acciones.guardar'))), 'Un solo botón Guardar, en la barra.');
        $this->assertStringContainsString(e(__('ordenes.acciones.guardar')), $barra);
        $this->assertStringContainsString(e(__('ordenes.acciones.guardando')), $barra);
        $this->assertStringContainsString('wire:loading.attr="disabled"', $barra);
        $this->assertMatchesRegularExpression('#href="[^"]*/panel/ordenes"\s+wire:navigate class="btn">'.preg_quote(e(__('ordenes.acciones.cancelar')), '#').'#', $barra);
    }

    public function test_editar_ot_mantiene_pdf_e_historial_en_la_misma_tarjeta(): void
    {
        $ot = OrdenTrabajo::whereHas('historialEstados')->firstOrFail();
        $html = $this->html(route('ordenes.edit', $ot, false));

        $this->assertStringContainsString(e(__('ordenes.acciones.imprimir')), $html);
        $this->assertStringContainsString('id="ot-seccion-historial" class="seccion-ot"', $html);
    }
}
