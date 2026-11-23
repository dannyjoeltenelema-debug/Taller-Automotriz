<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\Listado;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Interruptor de IVA por OT, formas de cobro y resumen guiado (FASE 4). */
class FormularioOtIvaCobroTest extends TestCase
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

    /** Nueva OT de un cliente sin convenio con una línea de $100. */
    private function nuevaOt(): Testable
    {
        $v = Vehiculo::whereHas('cliente', fn ($q) => $q->whereNull('empresa_colaboradora_id'))->firstOrFail();
        $s = Servicio::where('activo', true)->firstOrFail();

        return Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)->set('vehiculo_id', $v->id)->set('kilometraje_ingreso', 70000)
            ->set('items', [['tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => $s->nombre, 'cantidad' => '1', 'precio_unitario' => '100.00']]);
    }

    public function test_ot_con_iva_por_defecto(): void
    {
        $this->nuevaOt()->assertSet('incluye_iva', true)->call('guardar', '115.00')->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertTrue($ot->incluye_iva);
        $this->assertSame(['100.00', '15.00', '115.00', '15.00'], [$ot->subtotal, $ot->iva, $ot->total, $ot->iva_porcentaje]);
    }

    public function test_ot_sin_iva_guarda_iva_cero_y_conserva_la_tasa(): void
    {
        Log::spy();
        $this->nuevaOt()->set('incluye_iva', false)->call('guardar', '100.00')->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertFalse($ot->incluye_iva);
        $this->assertSame(['100.00', '0.00', '100.00', '15.00'], [$ot->subtotal, $ot->iva, $ot->total, $ot->iva_porcentaje],
            'Sin IVA: iva 0; la tasa vigente queda guardada en la OT.');
        Log::shouldNotHaveReceived('warning');
    }

    public function test_payload_sin_iva_que_manda_total_con_iva_se_recalcula_en_servidor(): void
    {
        Log::spy();
        $this->nuevaOt()->set('incluye_iva', false)->call('guardar', '115.00')->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame(['0.00', '100.00'], [$ot->iva, $ot->total]);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m, $c) => $c['navegador'] === '115.00' && $c['servidor'] === '100.00');
    }

    public function test_el_cambio_de_iva_queda_en_la_auditoria_de_la_ot(): void
    {
        $ot = OrdenTrabajo::firstOrFail();

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->assertSet('incluye_iva', true)->set('incluye_iva', false)->call('guardar')->assertHasNoErrors();

        $a = Auditoria::where('auditable_type', $ot->getMorphClass())->where('auditable_id', $ot->id)->where('accion', 'actualizado')->latest('id')->firstOrFail();
        $this->assertArrayHasKey('incluye_iva', $a->valores_despues);
        $this->assertFalse((bool) $a->valores_despues['incluye_iva']);
        $this->assertTrue((bool) $a->valores_antes['incluye_iva']);
        $this->assertSame('0.00', $ot->fresh()->iva);
    }

    public function test_las_ot_existentes_siguen_con_iva_tras_la_migracion(): void
    {
        $this->assertSame(0, OrdenTrabajo::where('incluye_iva', false)->count());
        $this->assertSame(0, OrdenTrabajo::where('iva', 0)->where('subtotal', '>', 0)->count());
    }

    public static function formasInvalidas(): array
    {
        return ['tarjeta (ya no se ofrece)' => ['tarjeta'], 'inventada' => ['cheque']];
    }

    #[DataProvider('formasInvalidas')]
    public function test_forma_de_cobro_fuera_de_efectivo_y_transferencia_da_error(string $forma): void
    {
        $this->nuevaOt()->set('estado_cobro', 'pagado')->set('forma_cobro', $forma)->call('guardar')
            ->assertHasErrors(['forma_cobro' => 'in']);
    }

    public function test_pagado_sin_forma_de_cobro_da_error_y_pendiente_no(): void
    {
        $this->nuevaOt()->set('estado_cobro', 'pagado')->set('forma_cobro', null)->call('guardar')
            ->assertHasErrors(['forma_cobro' => 'required_if']);

        $this->nuevaOt()->set('estado_cobro', 'pendiente')->set('forma_cobro', null)->call('guardar')->assertHasNoErrors();
    }

    public function test_pagado_por_transferencia_se_guarda(): void
    {
        $this->nuevaOt()->set('estado_cobro', 'pagado')->set('forma_cobro', 'transferencia')->call('guardar')->assertHasNoErrors();

        $this->assertSame(['pagado', 'transferencia'], [OrdenTrabajo::latest('id')->value('estado_cobro'), OrdenTrabajo::latest('id')->value('forma_cobro')]);
    }

    public function test_ot_antigua_con_tarjeta_se_puede_editar_sin_cambiar_su_forma(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['estado_cobro' => 'pagado', 'forma_cobro' => 'tarjeta']);

        $html = $this->actingAs($this->admin())->get(route('ordenes.edit', $ot))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('ordenes.forma_anterior', ['forma' => 'Tarjeta'])), $html);

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->assertSet('forma_cobro', 'tarjeta')->set('diagnostico', 'Sin cambios de cobro')->call('guardar')->assertHasNoErrors();
        $this->assertSame('tarjeta', $ot->fresh()->forma_cobro);

        // Una OT nueva no la ofrece.
        $nueva = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->getContent();
        $this->assertStringNotContainsString('value="tarjeta"', $nueva);
    }

    public function test_detalle_pdf_y_listado_muestran_sin_iva_y_la_forma_de_cobro(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot])
            ->set('incluye_iva', false)->set('estado_cobro', 'pagado')->set('forma_cobro', 'transferencia')->call('guardar')->assertHasNoErrors();
        $ot = $ot->fresh(['vehiculo.modelo.marca', 'cliente.empresaColaboradora', 'asesor', 'tecnico', 'sede', 'items']);

        $detalle = $this->actingAs($this->admin())->get(route('ordenes.edit', $ot))->assertOk()->getContent();
        $this->assertStringContainsString(e(__('ordenes.resumen.sin_iva')), $detalle);

        $pdf = view('pdf.orden', ['orden' => $ot, 'empresa' => Empresa::actual(), 'qr' => ''])->render();
        $this->assertStringContainsString(e(__('ordenes.resumen.sin_iva')), $pdf);
        $this->assertStringContainsString('(Transferencia)', $pdf);

        Livewire::actingAs($this->admin())->test(Listado::class)->set('estado', 'todas')->set('buscar', $ot->vehiculo->placa)
            ->assertSee(__('ordenes.resumen.sin_iva'))->assertSee('Transferencia');
    }

    public function test_resumen_guiado_esta_en_la_pagina_con_sus_cinco_pasos(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();

        $this->assertStringContainsString('progresoOt(', $html);
        $this->assertStringContainsString((string) \Illuminate\Support\Js::from(__('ordenes.progreso.pasos')), $html, 'Los 5 pasos con sus nombres desde lang.');
        $this->assertCount(5, __('ordenes.progreso.pasos'));
        foreach (['ot-seccion-cliente', 'ot-seccion-recepcion', 'ot-seccion-diagnostico', 'ot-seccion-tecnico', 'ot-seccion-cobro'] as $ancla) {
            $this->assertStringContainsString('id="'.$ancla.'"', $html, "El paso necesita la sección {$ancla} para el scroll.");
        }
        $this->assertStringContainsString('role="switch"', $html);
    }
}
