<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Selector de empresa colaboradora en el registro rápido de cliente y vehículo (formulario de OT). */
class RegistroRapidoConvenioTest extends TestCase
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

    private function alta(string $cedula, string $placa): Testable
    {
        return Livewire::actingAs($this->admin())->test(Formulario::class)
            ->call('abrirAlta')
            ->set('nuevo.nombres', 'Cliente Registro Rápido')
            ->set('nuevo.tipo_documento', 'cedula')
            ->set('nuevo.numero_documento', $cedula)
            ->set('nuevo.telefono', '0991112222')
            ->set('nuevo.placa', $placa)
            ->set('nuevo.marca', 'Kia')
            ->set('nuevo.modelo', 'Rio')
            ->set('nuevo.anio', 2022)
            ->set('nuevo.color', 'Blanco');
    }

    public function test_el_select_muestra_no_aplica_y_las_empresas_con_su_porcentaje(): void
    {
        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->call('abrirAlta')
            ->assertSet('nuevo.empresa_colaboradora_id', '')
            ->assertSeeHtml('<option value="" wire:key="conv-ninguno">No aplica</option>')
            ->assertSee('Avianca — 0 %')
            ->assertSee('Hauwei — 0 %');
    }

    public function test_sin_tocar_el_select_el_cliente_queda_en_no_aplica(): void
    {
        $this->alta('1715550008', 'PRR-1001')->call('guardarAlta')->assertHasNoErrors();

        $this->assertNull(Cliente::where('numero_documento', '1715550008')->value('empresa_colaboradora_id'));
    }

    public function test_eligiendo_avianca_se_guarda_su_id(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();

        $this->alta('1715550016', 'PRR-1002')->set('nuevo.empresa_colaboradora_id', (string) $avianca->id)
            ->call('guardarAlta')->assertHasNoErrors();

        $this->assertSame($avianca->id, Cliente::where('numero_documento', '1715550016')->value('empresa_colaboradora_id'));
    }

    public function test_id_inexistente_o_eliminado_da_error_y_no_guarda_nada(): void
    {
        $eliminada = EmpresaColaboradora::where('nombre', 'CFN')->firstOrFail();
        $eliminada->delete();
        $clientes = Cliente::count();
        $vehiculos = Vehiculo::count();

        foreach ([999999, $eliminada->id] as $id) {
            $this->alta('1715550024', 'PRR-1003')->set('nuevo.empresa_colaboradora_id', (string) $id)
                ->call('guardarAlta')
                ->assertHasErrors(['nuevo.empresa_colaboradora_id' => 'exists'])
                ->assertSee('La empresa colaboradora elegida no existe o fue eliminada.');
        }

        $this->assertSame($clientes, Cliente::count());
        $this->assertSame($vehiculos, Vehiculo::count());
    }

    public function test_con_cliente_existente_no_cambia_su_convenio_y_le_agrega_el_vehiculo(): void
    {
        $ana = Cliente::where('numero_documento', '0912345675')->firstOrFail(); // convenio Avianca
        $convenio = $ana->empresa_colaboradora_id;
        $otra = EmpresaColaboradora::where('nombre', 'QUIFATEX')->firstOrFail();

        $this->alta('0912345675', 'PRR-1004')
            ->assertSet('clienteExistenteId', $ana->id)
            ->assertSee('Ya existe un cliente con este documento')
            ->assertSee('Avianca — 0 %')
            ->assertSeeHtml('href="'.route('clientes.index', ['editar' => $ana->id]).'"')
            ->set('nuevo.empresa_colaboradora_id', (string) $otra->id) // intento de cambiarlo: se ignora
            ->call('guardarAlta')
            ->assertHasNoErrors()
            ->assertSet('cliente_id', $ana->id);

        $this->assertSame($convenio, $ana->fresh()->empresa_colaboradora_id);
        $this->assertSame('Ana Lucía Torres Villacís', $ana->fresh()->nombres);
        $this->assertSame($ana->id, Vehiculo::porPlaca('PRR-1004')->cliente_id);
        $this->assertSame(1, Cliente::where('numero_documento', '0912345675')->count());
    }

    public function test_el_enlace_editar_cliente_abre_su_modal(): void
    {
        $ana = Cliente::where('numero_documento', '0912345675')->firstOrFail();

        $this->actingAs($this->admin())->get(route('clientes.index', ['editar' => $ana->id]))
            ->assertOk()->assertSee('Ana Lucía Torres Villacís')->assertSee('Avianca — 0 %');
    }

    public function test_la_ot_creada_aplica_el_porcentaje_del_convenio(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();
        $servicio = Servicio::where('nombre', 'Diagnóstico por escáner')->firstOrFail(); // 20.00

        foreach (['1715550032' => ['PRR-1005', 0], '1001234564' => ['PRR-1006', 10]] as $cedula => [$placa, $porcentaje]) {
            $avianca->update(['porcentaje_descuento' => $porcentaje]);

            $this->alta($cedula, $placa)->set('nuevo.empresa_colaboradora_id', (string) $avianca->id)
                ->call('guardarAlta')->assertHasNoErrors()
                ->set('kilometraje_ingreso', 1000)
                ->call('agregarServicio', $servicio->id)
                ->call('guardar')->assertHasNoErrors();

            $orden = OrdenTrabajo::where('vehiculo_id', Vehiculo::porPlaca($placa)->id)->firstOrFail();
            $this->assertSame('20.00', (string) $orden->subtotal);
            $this->assertSame($porcentaje ? '2.00' : '0.00', (string) $orden->descuento, "Convenio al {$porcentaje} %");
        }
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

        $lw = Livewire::actingAs($this->admin())->test(Formulario::class);

        // Caché caliente: abrir el modal (render con el select) no consulta empresas colaboradoras.
        $sql = [];
        $lw->call('abrirAlta');
        $this->assertSame(0, $deEmpresas(), implode("\n", $sql));

        // Caché fría: una sola consulta (la reconstrucción del catálogo), no una por opción ni por render.
        Cache::flush();
        Once::flush();
        $this->app->forgetScopedInstances();
        $sql = [];
        $lw->set('nuevo.color', 'Rojo')->set('nuevo.anio', 2020);
        $this->assertSame(1, $deEmpresas(), implode("\n", $sql));
    }
}
