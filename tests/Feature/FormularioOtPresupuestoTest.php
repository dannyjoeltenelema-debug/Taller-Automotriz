<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Presupuesto de la OT editado en el navegador ($wire.items) y recalculado en el servidor al guardar (FASE 2). */
class FormularioOtPresupuestoTest extends TestCase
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

    /** Nueva OT de un cliente de Avianca con 10 % de descuento en la orden, lista para recibir líneas. */
    private function nuevaOt(): Testable
    {
        $convenio = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();
        $cliente = Cliente::has('vehiculos')->with('vehiculos')->firstOrFail();
        $cliente->update(['empresa_colaboradora_id' => $convenio->id]);

        return Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $cliente->id)
            ->set('vehiculo_id', $cliente->vehiculos->first()->id)
            ->set('kilometraje_ingreso', 61000)
            ->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', '10');
    }

    private function fijo(Servicio $s, string $cantidad = '1', ?string $precio = null): array
    {
        return ['tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => $s->nombre, 'cantidad' => $cantidad, 'precio_unitario' => $precio ?? (string) $s->precio_referencial];
    }

    private function libre(string $descripcion, string $cantidad, string $precio): array
    {
        return ['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => $descripcion, 'cantidad' => $cantidad, 'precio_unitario' => $precio];
    }

    public function test_la_pagina_entrega_el_catalogo_una_vez_y_los_chips_no_van_al_servidor(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();

        $this->assertStringNotContainsString('wire:click="agregarServicio', $html, 'Un clic en un chip no debe hacer una petición.');
        $this->assertStringNotContainsString('wire:click="quitarItem', $html);
        $this->assertStringContainsString('presupuestoOt(', $html);
        // El catálogo activo viaja una vez con la página; los 3 servicios (todos destacados), en su orden.
        preg_match_all('/presupuestoOt\(/', $html, $m);
        $this->assertCount(1, $m[0]);
        $this->assertSame(3, Catalogos::servicios()->where('destacado', true)->count());
        $this->assertSame(3, Catalogos::servicios()->count());
        $this->assertStringNotContainsString('Agregar otro servicio', $html, 'El buscador de servicios se quitó.');
    }

    public function test_varias_lineas_fijas_y_libres_guardan_totales_exactos(): void
    {
        [$a, $b] = Catalogos::servicios()->take(2)->map(fn ($s) => Servicio::find($s->id))->all();
        $this->nuevaOt()
            ->set('items', [
                $this->fijo($a, '2', '35.00'),             // 70.00
                $this->fijo($b, '1', '28.50'),             // 28.50
                $this->libre('Filtro de aire', '3', '7.34'),  // 3 × 7.34 = 22.02 (el ítem libre admite hasta 2 decimales)
            ])
            ->assertSet('presupuesto.aplica', true)
            ->call('guardar')
            ->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        // subtotal 120.52 → descuento 12.05 → base 108.47 → IVA 15 % 16.27 → total 124.74
        $this->assertSame(['120.52', '12.05', '16.27', '124.74', '15.00'],
            [$ot->subtotal, $ot->descuento, $ot->iva, $ot->total, $ot->iva_porcentaje]);
        $this->assertSame(['70.00', '28.50', '22.02'], $ot->items()->orderBy('id')->pluck('subtotal')->all());
    }

    public function test_total_o_subtotal_manipulados_se_recalculan_y_queda_advertencia(): void
    {
        Log::spy();
        $s = Servicio::where('activo', true)->firstOrFail();
        $linea = $this->fijo($s, '1', '100.00') + ['subtotal' => '0.01', 'total' => '0.01']; // claves ajenas: se ignoran

        $this->nuevaOt()->set('items', [$linea])->call('guardar', '1.00')->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame(['100.00', '10.00', '13.50', '103.50'], [$ot->subtotal, $ot->descuento, $ot->iva, $ot->total]);
        $this->assertSame('100.00', $ot->items()->value('subtotal'));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($msg, $ctx) => str_contains($msg, 'total del navegador')
            && $ctx['navegador'] === '1.00' && $ctx['servidor'] === '103.50' && $ctx['orden'] === $ot->codigo);
    }

    public function test_total_del_navegador_correcto_no_deja_advertencia(): void
    {
        Log::spy();
        $s = Servicio::where('activo', true)->firstOrFail();

        $this->nuevaOt()->set('items', [$this->fijo($s, '1', '100.00')])->call('guardar', '103.50')->assertHasNoErrors();

        Log::shouldNotHaveReceived('warning');
    }

    public function test_servicio_inactivo_o_inexistente_da_error_de_validacion_sin_404(): void
    {
        $inactivo = Servicio::where('activo', true)->firstOrFail();
        $inactivo->update(['activo' => false]);
        $antes = OrdenTrabajo::count();

        $this->nuevaOt()
            ->set('items', [$this->fijo($inactivo), ['tipo' => 'servicio_fijo', 'servicio_id' => 999999, 'descripcion' => 'Fantasma', 'cantidad' => '1', 'precio_unitario' => '5']])
            ->call('guardar')
            ->assertOk()
            ->assertHasErrors(['items.0.servicio_id', 'items.1.servicio_id']);

        $this->assertSame($antes, OrdenTrabajo::count());
    }

    public function test_cantidad_cero_o_negativa_y_libre_sin_descripcion_dan_error_en_la_fila(): void
    {
        $s = Servicio::where('activo', true)->firstOrFail();

        $this->nuevaOt()
            ->set('items', [$this->fijo($s, '0'), $this->fijo($s, '-2'), $this->libre('  ', '1', '10'), $this->libre('Lavado', '1', '-1')])
            ->call('guardar')
            ->assertHasErrors(['items.0.cantidad', 'items.1.cantidad', 'items.2.descripcion', 'items.3.precio_unitario'])
            ->assertHasNoErrors(['items.0.servicio_id']);
    }

    public function test_editar_ot_con_un_servicio_que_hoy_esta_inactivo_sigue_guardando(): void
    {
        $ot = OrdenTrabajo::whereHas('items', fn ($q) => $q->where('tipo', 'servicio_fijo'))->firstOrFail();
        Servicio::whereIn('id', $ot->items()->pluck('servicio_id'))->update(['activo' => false]);
        Catalogos::olvidar();

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->set('observaciones_recepcion', 'Sin cambios en las líneas')
            ->call('guardar')
            ->assertHasNoErrors();
    }

    public function test_presupuesto_sigue_al_cliente_y_al_iva_guardado(): void
    {
        $lw = $this->nuevaOt()->assertSet('presupuesto.aplica', true)->assertSet('presupuesto.convenio', 'Avianca')
            ->assertSet('presupuesto.iva', '15.00')
            ->call('quitarCliente')
            ->assertSet('presupuesto.aplica', false)->assertSet('presupuesto.convenio', null)
            ->assertSet('descuento_tipo', 'ninguno')->assertSet('descuento_porcentaje', '0');

        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['iva_porcentaje' => 12]);
        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])->assertSet('presupuesto.iva', '12.00');
    }
}
