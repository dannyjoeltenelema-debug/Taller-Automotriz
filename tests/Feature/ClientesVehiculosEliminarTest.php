<?php

namespace Tests\Feature;

use App\Livewire\Clientes\Listado as ClientesListado;
use App\Livewire\Vehiculos\Formulario as VehiculoFormulario;
use App\Livewire\Vehiculos\Listado as VehiculosListado;
use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Sede;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use App\Services\FotosVehiculo;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** CRUD de clientes y vehículos: ver detalle y borrado DEFINITIVO, bloqueado si hay historial (OT o citas). */
class ClientesVehiculosEliminarTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function asesor(): User
    {
        return $this->segundoAdministrador();
    }

    private function clienteNuevo(string $doc = 'AB12345'): Cliente
    {
        return Cliente::create(['tipo_documento' => 'pasaporte', 'numero_documento' => $doc, 'nombres' => 'Cliente Prueba', 'telefono' => '0990000001']);
    }

    private function vehiculoNuevo(Cliente $c, string $placa = 'PZZ1234'): Vehiculo
    {
        return Vehiculo::create(['cliente_id' => $c->id, 'placa' => $placa, 'marca_id' => Vehiculo::value('marca_id'), 'modelo' => 'Yaris',
            'anio' => 2021, 'color' => 'Rojo', 'tipo_combustible' => 'gasolina']);
    }

    /** @return list<string> rutas de los archivos de la foto */
    private function foto(Vehiculo $v): array
    {
        app(FotosVehiculo::class)->guardar($v, [UploadedFile::fake()->image('f.jpg', 800, 600)], $this->admin()->id);
        $f = $v->fotos()->latest('id')->firstOrFail();
        Storage::disk('local')->assertExists([$f->ruta, $f->ruta_miniatura]);

        return [$f->ruta, $f->ruta_miniatura];
    }

    // ───────────── Permisos ─────────────

    public function test_solo_administrador_y_superadmin_tienen_permiso_de_eliminar(): void
    {
        $this->assertSame(Permisos::ROLES, [Permisos::SUPERADMIN, Permisos::ADMINISTRADOR]); // no hay rol sin eliminar

        $administrador = Role::findByName(Permisos::ADMINISTRADOR)->permissions->pluck('name');
        $this->assertTrue($administrador->contains('clientes.eliminar') && $administrador->contains('vehiculos.eliminar'));
    }

    /** Ya no hay rol sin "eliminar" (el asesor desapareció): se prueba con un rol de solo consulta creado aquí. */
    public function test_sin_permiso_de_eliminar_no_ve_el_boton_ni_puede_llamar_la_accion(): void
    {
        $c = $this->clienteNuevo();
        $v = $this->vehiculoNuevo($this->clienteNuevo('CD67890'));
        $consulta = Role::create(['name' => 'consulta', 'guard_name' => 'web']);
        $consulta->givePermissionTo(['clientes.ver', 'vehiculos.ver']);
        $sinEliminar = User::factory()->create(['cedula' => '1700000001']);
        $sinEliminar->assignRole($consulta);

        $this->actingAs($sinEliminar);
        $this->get('/panel/clientes')->assertOk()->assertDontSee('confirmarEliminar')->assertSee('wire:click="ver(', false);
        $this->get('/panel/vehiculos')->assertOk()->assertDontSee('confirmarEliminar');

        Livewire::actingAs($sinEliminar)->test(ClientesListado::class)->call('confirmarEliminar', $c->id)->assertForbidden();
        Livewire::actingAs($sinEliminar)->test(ClientesListado::class)->set('eliminandoId', $c->id)->call('eliminar')->assertForbidden();
        Livewire::actingAs($sinEliminar)->test(VehiculosListado::class)->call('confirmarEliminar', $v->id)->assertForbidden();
        Livewire::actingAs($sinEliminar)->test(VehiculosListado::class)->set('eliminandoId', $v->id)->call('eliminar')->assertForbidden();

        $this->assertModelExists($c);
        $this->assertModelExists($v);
    }

    // ───────────── Clientes ─────────────

    public function test_ver_detalle_del_cliente(): void
    {
        $c = Cliente::has('ordenes')->with('vehiculos')->firstOrFail();
        $ot = OrdenTrabajo::where('cliente_id', $c->id)->latest('fecha_ingreso')->firstOrFail();

        Livewire::actingAs($this->asesor())->test(ClientesListado::class)
            ->call('ver', $c->id)->assertStatus(200)->assertSet('verId', $c->id)
            ->assertSee($c->numero_documento)->assertSee($c->vehiculos->first()->placa_formateada)->assertSee($ot->codigo)
            ->call('ver', 999999)->assertDispatched('toast', tipo: 'error');

        // ?ver=ID (enlace "Propietario" de la ficha del vehículo) abre el detalle.
        $this->actingAs($this->admin())->get('/panel/clientes?ver='.$c->id)->assertOk()->assertSee($ot->codigo);
        $this->get(route('vehiculos.show', $c->vehiculos->first()))->assertOk()->assertSee('/panel/clientes?ver='.$c->id, false);
    }

    public function test_eliminar_cliente_sin_historial_borra_cliente_vehiculos_y_fotos(): void
    {
        $c = $this->clienteNuevo();
        $v1 = $this->vehiculoNuevo($c, 'PZZ1234');
        $v2 = $this->vehiculoNuevo($c, 'PZZ5678');
        $archivos = $this->foto($v1);

        Livewire::actingAs($this->admin())->test(ClientesListado::class)
            ->call('confirmarEliminar', $c->id)->assertSet('eliminandoId', $c->id)
            ->assertSee('Cliente Prueba')->assertSee('AB12345')->assertSee('sus 2 vehículos')
            ->call('eliminar')->assertHasNoErrors()->assertSet('eliminandoId', null)
            ->assertDispatched('toast', mensaje: __('clientes.eliminar.hecho', ['nombre' => 'Cliente Prueba']));

        $this->assertDatabaseMissing('clientes', ['id' => $c->id]);
        $this->assertDatabaseMissing('vehiculos', ['id' => $v1->id]);
        $this->assertDatabaseMissing('vehiculos', ['id' => $v2->id]);
        $this->assertSame(0, VehiculoFoto::where('vehiculo_id', $v1->id)->count());
        Storage::disk('local')->assertMissing($archivos);
        $this->assertTrue(Auditoria::where('auditable_type', Cliente::class)->where('auditable_id', $c->id)->where('accion', 'eliminado')->exists());
    }

    public function test_eliminar_cliente_con_ot_queda_bloqueado(): void
    {
        $c = Cliente::has('ordenes')->withCount('ordenes', 'vehiculos')->firstOrFail();

        Livewire::actingAs($this->admin())->test(ClientesListado::class)
            ->call('confirmarEliminar', $c->id)->assertSet('eliminandoId', null)
            ->assertDispatched('toast', tipo: 'error', mensaje: trans_choice('clientes.eliminar.bloqueo_ordenes', $c->ordenes_count, ['count' => $c->ordenes_count]))
            ->set('eliminandoId', $c->id)->call('eliminar') // aunque se salte la confirmación
            ->assertDispatched('toast', tipo: 'error');

        $this->assertModelExists($c);
        $this->assertSame($c->vehiculos_count, Vehiculo::where('cliente_id', $c->id)->count());
        $this->assertStringContainsString('Se conserva por el historial', trans_choice('clientes.eliminar.bloqueo_ordenes', 2, ['count' => 2]));
    }

    public function test_eliminar_cliente_con_citas_queda_bloqueado(): void
    {
        $c = $this->clienteNuevo();
        $v = $this->vehiculoNuevo($c);
        Cita::create(['sede_id' => Sede::value('id'), 'vehiculo_id' => $v->id, 'placa' => $v->placa, 'cliente_nombre' => 'X', 'cliente_telefono' => '0990000001',
            'fecha_deseada' => now()->addDay()->toDateString(), 'hora_inicio' => '09:00', 'motivo' => 'Revisión', 'origen' => 'recepcion']);

        Livewire::actingAs($this->admin())->test(ClientesListado::class)
            ->call('confirmarEliminar', $c->id)->assertDispatched('toast', tipo: 'error', mensaje: trans_choice('clientes.eliminar.bloqueo_citas', 1));

        $this->assertModelExists($c);
        $this->assertModelExists($v);
    }

    public function test_el_listado_se_actualiza_y_los_conteos_de_empresas_tambien(): void
    {
        $c = $this->clienteNuevo();
        $c->update(['empresa_colaboradora_id' => \App\Models\EmpresaColaboradora::value('id')]);
        $this->vehiculoNuevo($c);
        $antes = Cliente::count();

        $lw = Livewire::actingAs($this->admin())->test(ClientesListado::class)->assertSee($antes.' registros');
        $lw->call('confirmarEliminar', $c->id)->call('eliminar')->assertSee(($antes - 1).' registros')->assertDontSee('AB12345');

        $empresa = \App\Models\EmpresaColaboradora::withCount('clientes')->firstOrFail();
        $this->assertSame(Cliente::where('empresa_colaboradora_id', $empresa->id)->count(), $empresa->clientes_count);
    }

    // ───────────── Vehículos ─────────────

    public function test_eliminar_vehiculo_sin_historial_borra_registro_y_archivos(): void
    {
        $v = $this->vehiculoNuevo($this->clienteNuevo());
        $archivos = [...$this->foto($v), ...$this->foto($v)];

        Livewire::actingAs($this->admin())->test(VehiculosListado::class)
            ->call('confirmarEliminar', $v->id)->assertSet('eliminandoId', $v->id)->assertSee('PZZ-1234')->assertSee('sus 2 fotos')
            ->call('eliminar')->assertSet('eliminandoId', null)->assertDispatched('toast', mensaje: __('vehiculos.eliminar.hecho', ['placa' => 'PZZ-1234']));

        $this->assertDatabaseMissing('vehiculos', ['id' => $v->id]);
        $this->assertSame(0, VehiculoFoto::where('vehiculo_id', $v->id)->count());
        Storage::disk('local')->assertMissing($archivos);
    }

    public function test_si_falla_el_disco_no_quedan_registros_y_se_anota_en_el_log(): void
    {
        $v = $this->vehiculoNuevo($this->clienteNuevo());
        $this->foto($v);
        $disco = Storage::disk('local');
        Storage::shouldReceive('disk')->andReturn(new class($disco)
        {
            public function __construct(private $real) {}

            public function delete($rutas): bool
            {
                return false;
            }

            public function __call($m, $a)
            {
                return $this->real->{$m}(...$a);
            }
        });
        Log::spy();

        Livewire::actingAs($this->admin())->test(VehiculosListado::class)->call('confirmarEliminar', $v->id)->call('eliminar');

        $this->assertDatabaseMissing('vehiculos', ['id' => $v->id]);
        $this->assertDatabaseMissing('vehiculo_fotos', ['vehiculo_id' => $v->id]);
        Log::shouldHaveReceived('error')->withArgs(fn ($msg) => str_contains($msg, 'fotos de vehículo'))->once();
    }

    public function test_eliminar_vehiculo_con_ot_queda_bloqueado(): void
    {
        $v = Vehiculo::has('ordenes')->withCount('ordenes')->firstOrFail();

        Livewire::actingAs($this->admin())->test(VehiculosListado::class)
            ->call('confirmarEliminar', $v->id)->assertSet('eliminandoId', null)
            ->assertDispatched('toast', tipo: 'error', mensaje: trans_choice('vehiculos.eliminar.bloqueo_ordenes', $v->ordenes_count, ['count' => $v->ordenes_count]))
            ->set('eliminandoId', $v->id)->call('eliminar')->assertDispatched('toast', tipo: 'error');

        $this->assertModelExists($v);
    }

    public function test_editar_vehiculo_con_su_misma_placa_y_otro_propietario(): void
    {
        $v = Vehiculo::where('placa', 'PBA4521')->firstOrFail();
        $otro = Cliente::whereKeyNot($v->cliente_id)->firstOrFail();

        Livewire::actingAs($this->admin())->test(VehiculoFormulario::class, ['vehiculo' => $v])
            ->set('placa', 'PBA-4521')->set('color', 'Plata')->call('seleccionarCliente', $otro->id)
            ->call('guardar')->assertHasNoErrors();

        $v->refresh();
        $this->assertSame(['PBA4521', 'Plata', $otro->id], [$v->placa, $v->color, $v->cliente_id]);

        // La placa de otro vehículo sí da error.
        Livewire::actingAs($this->admin())->test(VehiculoFormulario::class, ['vehiculo' => $v])
            ->set('placa', Vehiculo::whereKeyNot($v->id)->value('placa'))->call('guardar')->assertHasErrors('placa');
    }

    public function test_listado_de_vehiculos_muestra_las_cuatro_acciones(): void
    {
        $this->actingAs($this->admin())->get('/panel/vehiculos')->assertOk()
            ->assertSee(__('vehiculos.acciones.ver'))->assertSee(__('vehiculos.acciones.editar'))
            ->assertSee(__('vehiculos.etiqueta.boton'))->assertSee('confirmarEliminar');
    }
}
