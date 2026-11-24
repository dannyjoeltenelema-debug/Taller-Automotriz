<?php

namespace Tests\Feature;

use App\Livewire\Clientes\Listado as ClientesListado;
use App\Livewire\Convenios\Listado;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\Marca;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Empresas colaboradoras: sin "activo", se eliminan con soft delete. */
class ConveniosEliminarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::where('cedula', '1710000009')->first();
    }

    public function test_la_pantalla_ya_no_muestra_estado_ni_campo_activo(): void
    {
        $this->actingAs($this->admin())->get('/panel/empresas-colaboradoras')
            ->assertOk()->assertDontSee('<th>Estado</th>', false)->assertDontSee('Convenio activo')->assertSee('Eliminar');
        $this->assertFalse(Schema::hasColumn('empresas_colaboradoras', 'activo'));
    }

    public function test_no_se_elimina_una_empresa_con_clientes_y_avisa_cuantos(): void
    {
        $convenio = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail(); // tiene 2 clientes de demo
        $this->assertSame(2, $convenio->clientes()->count());

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $convenio->id)
            ->assertSet('eliminandoId', null)
            ->assertDispatched('toast', tipo: 'error', mensaje: trans_choice('convenios.con_clientes', 2, ['nombre' => 'Avianca', 'count' => 2]))
            ->set('eliminandoId', $convenio->id)->call('eliminar') // aunque se fuerce la acción
            ->assertDispatched('toast', tipo: 'error');

        $this->assertNotSoftDeleted($convenio);
        $this->assertSame(2, $convenio->clientes()->count());
    }

    public function test_sin_clientes_se_elimina_con_confirmacion(): void
    {
        $convenio = EmpresaColaboradora::create(['nombre' => 'Sin clientes']);

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $convenio->id)->assertSet('eliminandoId', $convenio->id)->assertSee('Se eliminará')
            ->call('eliminar')->assertSet('eliminandoId', null)->assertDispatched('toast')->assertDontSee('Sin clientes');

        $this->assertSoftDeleted($convenio);
        $this->assertFalse(Catalogos::convenios()->contains('id', $convenio->id));
    }

    public function test_la_tabla_cuenta_clientes_y_vehiculos_y_no_muestra_porcentaje_ni_telefono(): void
    {
        $this->actingAs($this->admin())->get('/panel/empresas-colaboradoras')->assertOk()
            ->assertSee('Empresas con las que el taller tiene convenio.')->assertDontSee('descuento')->assertDontSee('<th>Teléfono</th>', false);

        $fila = fn () => Livewire::actingAs($this->admin())->test(Listado::class)->viewData('empresas')->firstWhere('nombre', 'Avianca');
        $this->assertSame([2, 2], [$fila()->clientes_count, $fila()->vehiculos_count]);

        // Se actualizan solos al registrar un vehículo de un cliente de la empresa.
        $cliente = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail()->clientes()->firstOrFail();
        Vehiculo::create(['placa' => 'PZZ-9988', 'cliente_id' => $cliente->id, 'marca_id' => Marca::value('id'), 'modelo' => 'Rio', 'anio' => 2020, 'color' => 'Rojo']);
        $this->assertSame([2, 3], [$fila()->clientes_count, $fila()->vehiculos_count]);
    }

    public function test_ruc_opcional_pero_valido_si_se_llena(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Listado::class)->call('nuevo')->set('nombre', 'Con RUC');
        $lw->set('ruc', '1790012345002')->call('guardar')->assertHasErrors('ruc');
        $lw->set('ruc', '179001234500')->call('guardar')->assertHasErrors('ruc');
        $lw->set('ruc', '')->call('guardar')->assertHasNoErrors();
        $this->assertNull(EmpresaColaboradora::where('nombre', 'Con RUC')->value('ruc'));
    }

    public function test_cancelar_no_elimina(): void
    {
        $convenio = EmpresaColaboradora::create(['nombre' => 'Sin clientes']);

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $convenio->id)->set('eliminandoId', null);

        $this->assertNotSoftDeleted($convenio);
    }

    public function test_no_se_puede_asignar_un_convenio_eliminado_a_un_cliente(): void
    {
        $convenio = EmpresaColaboradora::firstOrFail();
        $convenio->delete();
        $cliente = Cliente::whereNull('empresa_colaboradora_id')->where('tipo_documento', 'cedula')->firstOrFail();

        Livewire::actingAs($this->admin())->test(ClientesListado::class)
            ->call('editar', $cliente->id)
            ->set('empresa_colaboradora_id', (string) $convenio->id)
            ->call('guardar')
            ->assertHasErrors('empresa_colaboradora_id');
    }

    public function test_el_ruc_de_un_convenio_eliminado_avisa_que_se_restaura(): void
    {
        $convenio = EmpresaColaboradora::create(['nombre' => 'AGRIPAC']);
        $convenio->update(['ruc' => '1790012345001']);
        $convenio->delete();

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('nuevo')->set('nombre', 'Otra')->set('ruc', $convenio->ruc)
            ->call('guardar')
            ->assertHasErrors(['ruc' => 'unique']);
    }

    /** La migración convierte "inactivo" en eliminado y deja a sus clientes en "No aplica". */
    public function test_la_migracion_convierte_inactivos_en_eliminados(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('En MySQL el DDL hace commit implícito y rompe la transacción de RefreshDatabase.');
        }

        // El esquema actual ya no tiene teléfono ni %: se recrean para poder correr la migración antigua.
        (require database_path('migrations/2026_11_28_000004_quita_descuento_y_telefono_de_empresas_colaboradoras.php'))->down();
        EmpresaColaboradora::create(['nombre' => 'PICHINCHA'])->clientes()->save(Cliente::whereNull('empresa_colaboradora_id')->firstOrFail());
        $migracion = require database_path('migrations/2026_11_23_000001_soft_delete_empresas_colaboradoras.php');
        $migracion->down();

        $activa = DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->value('id');
        $inactiva = DB::table('empresas_colaboradoras')->where('nombre', 'PICHINCHA')->value('id');
        DB::table('empresas_colaboradoras')->where('id', $inactiva)->update(['activo' => false]);
        $deLaInactiva = DB::table('clientes')->where('empresa_colaboradora_id', $inactiva)->pluck('id');
        $this->assertNotEmpty($deLaInactiva);

        $migracion->up();

        $this->assertFalse(Schema::hasColumn('empresas_colaboradoras', 'activo'));
        $this->assertNotNull(DB::table('empresas_colaboradoras')->where('id', $inactiva)->value('deleted_at'));
        $this->assertNull(DB::table('empresas_colaboradoras')->where('id', $activa)->value('deleted_at'));
        $this->assertSame(0, DB::table('clientes')->whereIn('id', $deLaInactiva)->whereNotNull('empresa_colaboradora_id')->count());
        $this->assertGreaterThan(0, DB::table('clientes')->where('empresa_colaboradora_id', $activa)->count());
    }
}
