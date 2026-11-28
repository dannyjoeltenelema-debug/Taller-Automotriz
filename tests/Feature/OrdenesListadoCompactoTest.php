<?php

namespace Tests\Feature;

use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listado de OT compacto: tabla de ancho fijo (tarjetas en móvil) y acciones como botones de ícono con tooltip. */
class OrdenesListadoCompactoTest extends TestCase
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

    public function test_cada_fila_tiene_facturar_ver_editar_y_etiqueta_qr_como_botones_de_icono(): void
    {
        $html = $this->actingAs($this->superadmin())->get(route('ordenes.index', ['estado' => 'todas']))->assertOk()->getContent();
        $filas = min(OrdenTrabajo::count(), (int) config('taller.paginacion.ordenes'));

        $this->assertStringContainsString('class="tbl tbl-ot"', $html);
        $this->assertSame($filas, substr_count($html, 'wire:key="ot-'));
        $html = substr($html, strpos($html, '<tbody>'), strpos($html, '</tbody>') - strpos($html, '<tbody>')); // solo las filas
        foreach ([__('ordenes.acciones.facturar'), __('ordenes.acciones.ver_editar'), __('vehiculos.etiqueta.boton')] as $etiqueta) {
            $this->assertSame($filas, substr_count($html, 'aria-label="'.e($etiqueta).'"'), $etiqueta);
            $this->assertSame($filas, substr_count($html, 'title="'.e($etiqueta).'"'), $etiqueta);
        }
        $this->assertSame($filas * 3, substr_count($html, 'btn btn-icono'));

        // En ese orden dentro de la celda de acciones.
        $celda = substr($html, strpos($html, 'class="c-acciones acciones"'));
        $this->assertLessThan(strpos($celda, 'aria-label="'.__('ordenes.acciones.ver_editar').'"'), strpos($celda, 'aria-label="'.__('ordenes.acciones.facturar').'"'));
        $this->assertLessThan(strpos($celda, 'aria-label="'.__('vehiculos.etiqueta.boton').'"'), strpos($celda, 'aria-label="'.__('ordenes.acciones.ver_editar').'"'));
    }

    public function test_el_listado_responde_y_trae_las_columnas_y_el_css_compacto(): void
    {
        $this->actingAs($this->superadmin())->get(route('ordenes.index'))->assertOk()
            ->assertSee('tbl-ot-wrap', false)
            ->assertSee('filtros-una-fila', false)
            ->assertSeeInOrder(['Código OT', 'Ingreso', 'Placa / Vehículo', 'Cliente', 'Técnico', 'Total', 'Estado', 'Cobro', 'Acciones']);

        $css = file_get_contents(resource_path('css/panel.css'));
        $this->assertStringContainsString('.tbl-ot { table-layout: fixed;', $css);
        $this->assertStringContainsString('@media (max-width: 1023.98px)', $css);
        $this->assertStringContainsString('@media (min-width: 1024px) and (max-width: 1279.98px)', $css);
    }
}
