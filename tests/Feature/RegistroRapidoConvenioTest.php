<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\RegistroRapido;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\Marca;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Selector de empresa colaboradora en el registro rápido de cliente y vehículo (formulario de OT). */
class RegistroRapidoConvenioTest extends TestCase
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

    private function alta(string $cedula, string $placa): Testable
    {
        return Livewire::actingAs($this->admin())->test(RegistroRapido::class)
            ->call('abrir')
            ->set('cliente.nombres', 'Cliente Registro Rápido')
            ->set('cliente.tipo_documento', 'cedula')
            ->set('cliente.numero_documento', $cedula)
            ->set('cliente.telefono', '0991112222')
            ->set('vehiculo.placa', $placa)
            ->set('vehiculo.marca', 'Kia')
            ->set('vehiculo.modelo', 'Rio')
            ->set('vehiculo.anio', 2022)
            ->set('vehiculo.color', 'Blanco');
    }

    public function test_el_select_muestra_no_aplica_y_las_empresas_sin_porcentaje(): void
    {
        EmpresaColaboradora::create(['nombre' => 'CFN']);

        Livewire::actingAs($this->admin())->test(RegistroRapido::class)
            ->call('abrir')
            ->assertSet('cliente.empresa_colaboradora_id', '')
            ->assertSee(__('convenios.etiqueta'))->assertDontSee('/ Descuento')
            ->assertSeeHtml('<option value="" wire:key="conv-ninguno">No aplica</option>')
            ->assertSee('Avianca')->assertSee('CFN')->assertDontSee('Avianca —');
    }

    public function test_sin_tocar_el_select_el_cliente_queda_en_no_aplica(): void
    {
        $this->alta('1715550008', 'PRR-1001')->call('guardar')->assertHasNoErrors();

        $this->assertNull(Cliente::where('numero_documento', '1715550008')->value('empresa_colaboradora_id'));
    }

    public function test_eligiendo_avianca_se_guarda_su_id(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();

        $this->alta('1715550016', 'PRR-1002')->set('cliente.empresa_colaboradora_id', (string) $avianca->id)
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame($avianca->id, Cliente::where('numero_documento', '1715550016')->value('empresa_colaboradora_id'));
    }

    public function test_id_inexistente_o_eliminado_da_error_y_no_guarda_nada(): void
    {
        $eliminada = EmpresaColaboradora::create(['nombre' => 'CFN']);
        $eliminada->delete();
        $clientes = Cliente::count();
        $vehiculos = Vehiculo::count();

        foreach ([999999, $eliminada->id] as $id) {
            $this->alta('1715550024', 'PRR-1003')->set('cliente.empresa_colaboradora_id', (string) $id)
                ->call('guardar')
                ->assertHasErrors(['cliente.empresa_colaboradora_id' => 'exists'])
                ->assertSee('La empresa colaboradora elegida no existe o fue eliminada.');
        }

        $this->assertSame($clientes, Cliente::count());
        $this->assertSame($vehiculos, Vehiculo::count());
    }

    public function test_con_cliente_existente_no_cambia_su_convenio_y_le_agrega_el_vehiculo(): void
    {
        $ana = Cliente::where('numero_documento', '0912345675')->firstOrFail(); // convenio Avianca
        $convenio = $ana->empresa_colaboradora_id;
        $otra = EmpresaColaboradora::create(['nombre' => 'QUIFATEX']);

        $this->alta('0912345675', 'PRR-1004')
            ->assertSet('clienteExistenteId', $ana->id)
            ->assertSee('Ya existe un cliente con este documento')
            ->assertSee('Avianca')
            ->assertSeeHtml('href="'.route('clientes.index', ['editar' => $ana->id]).'"')
            ->set('cliente.empresa_colaboradora_id', (string) $otra->id) // intento de cambiarlo: se ignora
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDispatched('cliente-registrado', clienteId: $ana->id);

        $this->assertSame($convenio, $ana->fresh()->empresa_colaboradora_id);
        $this->assertSame('Ana Lucía Torres Villacís', $ana->fresh()->nombres);
        $this->assertSame($ana->id, Vehiculo::porPlaca('PRR-1004')->cliente_id);
        $this->assertSame(1, Cliente::where('numero_documento', '0912345675')->count());
    }

    public function test_el_enlace_editar_cliente_abre_su_modal(): void
    {
        $ana = Cliente::where('numero_documento', '0912345675')->firstOrFail();

        $this->actingAs($this->admin())->get(route('clientes.index', ['editar' => $ana->id]))
            ->assertOk()->assertSee('Ana Lucía Torres Villacís')->assertSee('Avianca');
    }

    public function test_la_ot_queda_con_lo_registrado_y_muestra_el_descuento_solo_con_empresa(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();

        foreach (['1715550032' => ['PRR-1005', ''], '1001234564' => ['PRR-1006', (string) $avianca->id]] as $cedula => [$placa, $empresa]) {
            $this->alta((string) $cedula, $placa)->set('cliente.empresa_colaboradora_id', $empresa)
                ->call('guardar')->assertHasNoErrors()->assertSet('modal', false);
            $v = Vehiculo::porPlaca($placa);

            $lw = Livewire::actingAs($this->admin())->test(Formulario::class)
                ->dispatch('cliente-registrado', clienteId: $v->cliente_id, vehiculoId: $v->id)
                ->assertSet('cliente_id', $v->cliente_id)->assertSet('vehiculo_id', $v->id);
            $empresa !== '' ? $lw->assertSeeHtml('id="ot-seccion-descuento"')->assertSee('Descuento — Avianca') : $lw->assertDontSeeHtml('id="ot-seccion-descuento"');
        }
    }

    public function test_otro_vehiculo_de_un_cliente_ya_elegido(): void
    {
        $ana = Cliente::where('numero_documento', '0912345675')->firstOrFail();

        Livewire::actingAs($this->admin())->test(RegistroRapido::class)
            ->call('abrir', $ana->id)->assertSee('Agregar vehículo a '.$ana->nombres)
            ->set('vehiculo.placa', 'prr1007')->set('vehiculo.marca', 'kia')->set('vehiculo.modelo', 'Rio')->set('vehiculo.anio', '2022')->set('vehiculo.color', 'Blanco')
            ->call('guardar')->assertHasNoErrors()->assertDispatched('cliente-registrado');

        $this->assertSame($ana->id, Vehiculo::porPlaca('PRR-1007')->cliente_id);
    }

    public function test_lo_buscado_en_la_ot_precarga_documento_placa_o_nombre(): void
    {
        $abrir = fn (string $texto) => Livewire::actingAs($this->admin())->test(RegistroRapido::class)->call('abrir', null, $texto)->assertSet('modal', true);

        $abrir('1715550008')->assertSet('cliente.tipo_documento', 'cedula')->assertSet('cliente.numero_documento', '1715550008');
        $abrir('1790012345001')->assertSet('cliente.tipo_documento', 'ruc');
        $abrir('pxx1234')->assertSet('vehiculo.placa', 'PXX-1234');
        $abrir('Juana Pérez')->assertSet('cliente.nombres', 'Juana Pérez');
    }

    public function test_marca_nueva_se_crea_una_sola_vez_y_queda_en_el_catalogo(): void
    {
        $this->alta('1715550008', 'PRR-1001')->set('vehiculo.marca', 'BYD')->call('guardar')->assertHasNoErrors();
        $this->alta('1715550016', 'PRR-1002')->set('vehiculo.marca', '  byd ')->call('guardar')->assertHasNoErrors();

        $this->assertSame(['BYD'], Marca::where('nombre', 'like', 'byd')->pluck('nombre')->all());
        $this->assertTrue(Catalogos::marcas()->contains('BYD'), 'La caché de marcas se invalida.');
        $this->assertSame(Vehiculo::porPlaca('PRR-1001')->marca_id, Vehiculo::porPlaca('PRR-1002')->marca_id);
    }

    public function test_la_placa_se_valida_al_salir_del_campo(): void
    {
        Livewire::actingAs($this->admin())->test(RegistroRapido::class)->call('abrir')
            ->set('vehiculo.placa', 'pba4521')->assertHasErrors('vehiculo.placa')->assertSee(__('vehiculos.errores.placa_repetida'))
            ->assertSet('vehiculo.placa', 'PBA-4521')
            ->set('vehiculo.placa', 'abc12345')->assertHasErrors('vehiculo.placa')
            ->set('vehiculo.placa', 'ab123c')->assertHasNoErrors('vehiculo.placa');
    }

    public function test_el_select_no_suma_consultas_al_render(): void
    {
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = str_replace('`', '"', $q->sql);
        });
        $deEmpresas = function () use (&$sql) {
            return collect($sql)->filter(fn ($s) => str_contains($s, 'from "empresas_colaboradoras"'))->count();
        };

        $lw = Livewire::actingAs($this->admin())->test(RegistroRapido::class);

        // Caché caliente: abrir el modal (render con el select) no consulta empresas colaboradoras.
        $sql = [];
        $lw->call('abrir');
        $this->assertSame(0, $deEmpresas(), implode("\n", $sql));

        // Caché fría: una sola consulta (la reconstrucción del catálogo), no una por opción ni por render.
        Cache::flush();
        Once::flush();
        $this->app->forgetScopedInstances();
        $sql = [];
        $lw->set('vehiculo.color', 'Rojo')->set('vehiculo.anio', 2020);
        $this->assertSame(1, $deEmpresas(), implode("\n", $sql));
    }
}
