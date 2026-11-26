<?php

namespace Tests\Feature;

use App\Livewire;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire as LW;
use Tests\Concerns\PeticionLivewire;
use Tests\TestCase;

/**
 * Regresión del modal "404 Not Found" en /panel/ordenes/nueva.
 *
 * La causa real fue de entorno (ver EntornoConcurrenteTest). Aquí se cubre la secuencia exacta que
 * hizo el usuario, por Livewire::test y por la ruta real de update, y los caminos del componente que
 * SÍ podían dar 404 (findOrFail en acciones, modelo público que ya no existe).
 */
class NuevaOt404Test extends TestCase
{
    use PeticionLivewire, RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->super = User::where('cedula', '1729057412')->firstOrFail();
    }

    public function test_secuencia_del_usuario_con_livewire_test_crea_la_ot_sin_404(): void
    {
        $this->super->empleado->update(['user_id' => null]); // superadmin sin empleado: elige el asesor
        $convenio = EmpresaColaboradora::firstOrFail();
        $servicio = Servicio::where('activo', true)->firstOrFail();

        LW::actingAs($this->super)->test(Livewire\Ordenes\RegistroRapido::class)
            ->call('abrir')
            ->set('cliente.empresa_colaboradora_id', (string) $convenio->id)
            ->set('cliente.tipo_documento', 'cedula')->set('cliente.numero_documento', '1710034065')
            ->set('cliente.nombres', 'Cliente Regresión')->set('cliente.telefono', '0991234567')
            ->set('vehiculo.placa', 'PRB-1234')->set('vehiculo.marca', 'Toyota')->set('vehiculo.modelo', 'Hilux')
            ->set('vehiculo.anio', '2020')->set('vehiculo.color', 'Blanco')
            ->call('guardar')->assertHasNoErrors()->assertSet('modal', false);
        $vehiculo = Vehiculo::porPlaca('PRB-1234');

        LW::actingAs($this->super)->test(Livewire\Ordenes\Formulario::class)
            ->set('buscarCliente', '')              // el @click.outside del buscador
            ->call('clienteRegistrado', $vehiculo->cliente_id, $vehiculo->id)
            ->set('kilometraje_ingreso', '1000')
            ->call('agregarServicio', $servicio->id)->call('agregarLibre')->set('items.1.descripcion', 'Lavado')
            ->call('quitarItem', 1)
            ->set('tecnico_id', (string) DB::table('empleados')->where('cargo', 'tecnico')->value('id'))
            ->set('asesor_id', (string) DB::table('empleados')->where('cedula', '1712345675')->value('id'))
            ->call('guardar')->assertHasNoErrors()->assertRedirect();

        $cliente = Cliente::where('numero_documento', '1710034065')->firstOrFail();
        $this->assertSame($convenio->id, $cliente->empresa_colaboradora_id);
        $this->assertSame(1, OrdenTrabajo::where('cliente_id', $cliente->id)->count());
    }

    public function test_la_ruta_real_de_update_responde_200_en_cada_interaccion(): void
    {
        $this->actingAs($this->super);
        $html = $this->get('/panel/ordenes/nueva')->assertOk()->getContent();
        $this->assertStringContainsString('data-update-uri="'.url(app('livewire')->getUpdateUri()).'"', $html);
        $snap = $this->snapshotDe($html, 'ordenes.formulario');

        $cliente = Cliente::has('vehiculos')->firstOrFail();
        $pasos = [
            [['buscarCliente' => 'PBA'], []],
            [[], [['seleccionarCliente', [$cliente->id]]]],
            [['kilometraje_ingreso' => '45000'], []],
            [[], [['agregarServicio', [Servicio::where('activo', true)->value('id')]]]],
            [['buscarCliente' => '', 'descuento_tipo' => 'ninguno'], [['crearItemChecklist', ['Antena']]]],
        ];
        foreach ($pasos as $i => [$updates, $calls]) {
            $r = $this->postLivewire($snap, $updates, $calls);
            $r->assertOk();
            $this->assertNotNull($r->json('components.0.snapshot'), "Paso {$i} sin snapshot");
            $snap = $this->snapshotNuevo($r);
        }
    }

    public function test_cliente_o_servicio_que_ya_no_existe_da_error_en_el_campo_no_404(): void
    {
        $inactivo = Servicio::create(['nombre' => 'Servicio retirado', 'precio_referencial' => 10, 'activo' => false]);

        LW::actingAs($this->super)->test(Livewire\Ordenes\Formulario::class)
            ->call('seleccionarCliente', 999999)->assertOk()->assertHasErrors('cliente_id')->assertSet('cliente_id', null)
            ->call('agregarServicio', $inactivo->id)->assertOk()->assertHasErrors('items')->assertSet('items', []);
    }

    public function test_ot_que_ya_no_existe_avisa_al_guardar_y_no_crea_otra(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        $total = OrdenTrabajo::count();
        $lw = LW::actingAs($this->super)->test(Livewire\Ordenes\Formulario::class, ['orden' => $ot])
            ->assertSet('ordenId', $ot->id);

        DB::table('ot_items')->where('orden_id', $ot->id)->delete();
        DB::table('ot_estados')->where('orden_id', $ot->id)->delete();
        DB::table('citas')->where('orden_id', $ot->id)->update(['orden_id' => null]);
        DB::table('ordenes_trabajo')->where('id', $ot->id)->delete();

        $lw->call('guardar')->assertOk()->assertDispatched('toast', tipo: 'error')->assertNoRedirect();
        $this->assertSame($total - 1, OrdenTrabajo::count());
    }

    public function test_el_snapshot_lleva_el_id_de_la_ot_y_no_el_modelo(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        $this->actingAs($this->super);
        $snap = json_decode($this->snapshotDe($this->get("/panel/ordenes/{$ot->id}/editar")->assertOk()->getContent(), 'ordenes.formulario'), true);

        $this->assertSame($ot->id, $snap['data']['ordenId']);
        $this->assertArrayNotHasKey('orden', $snap['data']);
    }

    public function test_convenio_eliminado_con_el_modal_abierto_no_bloquea_la_pantalla(): void
    {
        $admin = User::where('cedula', '1710000009')->firstOrFail();
        $e = EmpresaColaboradora::create(['nombre' => 'CFN']);
        $lw = LW::actingAs($admin)->test(Livewire\Convenios\Listado::class)->call('confirmarEliminar', $e->id);

        $e->delete(); // otro usuario lo elimina mientras el modal está abierto

        $lw->call('$refresh')->assertOk();
        $lw->call('eliminar')->assertOk()->assertSet('eliminandoId', null)->assertDispatched('toast', tipo: 'error');
    }

    public function test_acciones_de_listados_con_id_inexistente_avisan_sin_404(): void
    {
        $admin = User::where('cedula', '1710000009')->firstOrFail();
        $casos = [
            [Livewire\Ordenes\Listado::class, 'cambiarEstado', [999999, 'en_proceso']],
            [Livewire\Clientes\Listado::class, 'editar', [999999]],
            [Livewire\Convenios\Listado::class, 'editar', [999999]],
            [Livewire\Empleados\Listado::class, 'editar', [999999]],
            [Livewire\Citas\Listado::class, 'convertir', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'editarServicio', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'toggleServicio', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'toggleChecklist', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'renombrarChecklist', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'eliminarChecklist', [999999]],
            [Livewire\Configuracion\Catalogos::class, 'eliminarServicio', [999999]],
            [Livewire\Convenios\Listado::class, 'confirmarEliminar', [999999]],
            [Livewire\Empleados\Listado::class, 'confirmarEliminar', [999999]],
            [Livewire\Empleados\Listado::class, 'confirmarRestablecer', [999999]],
            [Livewire\Vehiculos\Formulario::class, 'eliminarFoto', [999999]],
            [Livewire\Ordenes\RegistroRapido::class, 'abrir', [999999]],
        ];
        foreach ($casos as [$clase, $metodo, $params]) {
            LW::actingAs($admin)->test($clase)->call($metodo, ...$params)->assertOk()->assertDispatched('toast', tipo: 'error');
        }
    }
}
