<?php

namespace Tests\Feature;

use App\Enums\TipoDescuento;
use App\Livewire\Ordenes\Formulario;
use App\Livewire\Publico\VistaVehiculo;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\CalculadorDescuento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Descuento por orden: ninguno, ROL o %; solo para clientes de una empresa colaboradora. */
class DescuentoOrdenTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs($this->administrador());
    }

    private function vehiculo(bool $conEmpresa): Vehiculo
    {
        return Vehiculo::whereHas('cliente', fn ($q) => $conEmpresa ? $q->whereNotNull('empresa_colaboradora_id') : $q->whereNull('empresa_colaboradora_id'))->firstOrFail();
    }

    private function nuevaOt(bool $conEmpresa = true): Testable
    {
        $v = $this->vehiculo($conEmpresa);

        return Livewire::test(Formulario::class)
            ->call('seleccionarCliente', $v->cliente_id, $v->id)
            ->set('kilometraje_ingreso', 200000)
            ->set('items', [['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => 'Trabajo', 'cantidad' => '2', 'precio_unitario' => '50.00']]);
    }

    private function ultima(): OrdenTrabajo
    {
        return OrdenTrabajo::latest('id')->firstOrFail();
    }

    /** subtotal 100.00, IVA 15 %. */
    public static function casos(): array
    {
        return [
            'ninguno' => ['ninguno', '0', ['100.00', '0.00', '15.00', '115.00'], '0.00'],
            'ninguno ignora el %' => ['ninguno', '50', ['100.00', '0.00', '15.00', '115.00'], '0.00'],
            'ROL no descuenta' => ['rol', '50', ['100.00', '0.00', '15.00', '115.00'], '0.00'],
            '% sobre el subtotal antes de IVA' => ['porcentaje', '12.5', ['100.00', '12.50', '13.13', '100.63'], '12.50'],
            '% por defecto 0' => ['porcentaje', '0', ['100.00', '0.00', '15.00', '115.00'], '0.00'],
            '100 %' => ['porcentaje', '100', ['100.00', '100.00', '0.00', '0.00'], '100.00'],
        ];
    }

    #[DataProvider('casos')]
    public function test_totales_segun_el_tipo(string $tipo, string $porcentaje, array $totales, string $guardado): void
    {
        $this->nuevaOt()->set('descuento_tipo', $tipo)->set('descuento_porcentaje', $porcentaje)->call('guardar')->assertHasNoErrors();

        $ot = $this->ultima();
        $this->assertSame($totales, [$ot->subtotal, $ot->descuento, $ot->iva, $ot->total]);
        $this->assertSame($tipo, $ot->descuento_tipo->value);
        $this->assertSame($guardado, $ot->descuento_porcentaje);
    }

    public static function porcentajesInvalidos(): array
    {
        return ['negativo' => ['-1'], 'más de 100' => ['100.01'], 'tres decimales' => ['10.555'], 'texto' => ['abc'], 'vacío' => ['']];
    }

    #[DataProvider('porcentajesInvalidos')]
    public function test_porcentaje_invalido_da_error_en_su_campo(string $valor): void
    {
        $this->nuevaOt()->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', $valor)->call('guardar')->assertHasErrors('descuento_porcentaje');
    }

    public function test_tipo_inventado_da_error_y_no_500(): void
    {
        $this->nuevaOt()->set('descuento_tipo', 'regalo')->call('guardar')->assertHasErrors('descuento_tipo');
    }

    public function test_el_bloque_solo_aparece_con_empresa_colaboradora(): void
    {
        $this->nuevaOt()->assertSeeHtml('id="ot-seccion-descuento"')->assertSee('Descuento — Avianca');
        $this->nuevaOt(false)->assertDontSeeHtml('id="ot-seccion-descuento"');
    }

    public function test_al_cambiar_a_un_cliente_sin_empresa_vuelve_a_ninguno(): void
    {
        $sin = $this->vehiculo(false);

        $this->nuevaOt()->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', '20')
            ->call('quitarCliente')->assertSet('descuento_tipo', 'ninguno')->assertSet('descuento_porcentaje', '0')
            ->call('seleccionarCliente', $sin->cliente_id, $sin->id)->assertDontSeeHtml('id="ot-seccion-descuento"')
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame(TipoDescuento::Ninguno, $this->ultima()->descuento_tipo);
    }

    public function test_un_payload_con_descuento_para_un_cliente_sin_empresa_se_ignora(): void
    {
        $this->nuevaOt(false)->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', '50')->call('guardar')->assertHasNoErrors();

        $this->assertSame(['ninguno', '0.00', '0.00', '115.00'], [$this->ultima()->descuento_tipo->value, $this->ultima()->descuento_porcentaje, $this->ultima()->descuento, $this->ultima()->total]);
    }

    public function test_una_ot_con_descuento_lo_conserva_aunque_el_cliente_salga_de_la_empresa(): void
    {
        $this->nuevaOt()->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', '10')->call('guardar');
        $ot = $this->ultima();
        Cliente::whereKey($ot->cliente_id)->update(['empresa_colaboradora_id' => null]);

        Livewire::test(Formulario::class, ['orden' => $ot])->assertSeeHtml('id="ot-seccion-descuento"')
            ->set('observaciones_recepcion', 'x')->call('guardar')->assertHasNoErrors();
        $this->assertSame('10.00', $ot->fresh()->descuento);
    }

    public function test_el_tipo_se_ve_en_el_detalle_en_el_pdf_y_en_la_consulta_publica(): void
    {
        foreach (['rol' => 'Descuento ROL', 'porcentaje' => 'Descuento 10%'] as $tipo => $texto) {
            $this->nuevaOt()->set('descuento_tipo', $tipo)->set('descuento_porcentaje', '10')->call('guardar')->assertHasNoErrors();
            $ot = $this->ultima();

            $this->get(route('ordenes.edit', $ot))->assertOk()->assertSee($texto);

            $pdf = view('pdf.orden', ['orden' => $ot->fresh(['vehiculo.marca', 'cliente.empresaColaboradora', 'asesor', 'tecnico', 'sede', 'items']), 'empresa' => null, 'qr' => ''])->render();
            $this->assertStringContainsString($texto.' (Avianca)', $pdf);

            OrdenTrabajo::where('vehiculo_id', $ot->vehiculo_id)->whereKeyNot($ot->id)->update(['estado' => 'entregado']);
            Livewire::test(VistaVehiculo::class, ['token' => $ot->vehiculo->qr_token])->assertSee($texto);
            $ot->update(['estado' => 'entregado']);
            Livewire::test(VistaVehiculo::class, ['token' => $ot->vehiculo->qr_token])->assertSee($texto)->assertDontSee($ot->total);
        }
    }

    public function test_calculador_acota_el_porcentaje(): void
    {
        $this->assertSame('0.00', CalculadorDescuento::porcentajeAplicado(TipoDescuento::Rol, '30'));
        $this->assertSame('100.00', CalculadorDescuento::porcentajeAplicado(TipoDescuento::Porcentaje, '130'));
        $this->assertSame('0.00', CalculadorDescuento::porcentajeAplicado(TipoDescuento::Porcentaje, '-5'));
        $this->assertSame('0.00', CalculadorDescuento::porcentajeAplicado(TipoDescuento::Porcentaje, null));
    }

    public function test_la_empresa_ya_no_define_porcentaje(): void
    {
        $this->assertArrayNotHasKey('porcentaje_descuento', EmpresaColaboradora::firstOrFail()->getAttributes());
    }
}
