<?php

namespace Tests\Feature;

use App\Livewire;
use App\Models\ChecklistItem;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\RegistroError;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire as LW;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Concerns\PeticionLivewire;
use Tests\TestCase;
use Throwable;

/**
 * Test de humo PERMANENTE de ACCIONES de Livewire (HumoRutasTest solo hace GET: por eso no vio el 404
 * de Nueva OT). Todo componente nuevo del panel, de Sistema o del portal entra aquí.
 *
 *  A) Por componente y con su rol: monta, cambia propiedades públicas con valores válidos de los seeders
 *     y llama sus acciones principales, incluidos los casos borde que daban 404 (registro eliminado,
 *     id inexistente, otra sede, usuario sin empleado). Falla con cualquier 404, 419, 403 inesperado o 500.
 *  B) Por cada pantalla Livewire registrada en las rutas: POST real al endpoint de update (ruta, middleware
 *     web y persistente, RequireLivewireHeaders) con los cuatro perfiles.
 */
class HumoAccionesLivewireTest extends TestCase
{
    use PeticionLivewire, RefreshDatabase;

    private User $admin;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->admin = User::where('cedula', '1710000009')->firstOrFail();  // con empleado vinculado
        $this->super = User::where('cedula', '1729057412')->firstOrFail();
        $this->super->empleado->update(['user_id' => null]); // caso borde: superadmin sin empleado vinculado
    }

    /**
     * Pasos: ['set', propiedad, valor] | ['call', método, ...parámetros]. Los valores pueden ser closures
     * (se evalúan en el momento, con los datos ya creados por pasos anteriores).
     *
     * @return array<string, array{0: class-string, 1: array, 2: User|null, 3: list<array>}>
     */
    private function escenarios(): array
    {
        $ot = fn () => OrdenTrabajo::where('estado', 'recibido')->value('id');
        $cliente = fn () => Cliente::has('vehiculos')->value('id');
        $vehiculo = fn () => Vehiculo::value('id');
        $convenio = fn () => EmpresaColaboradora::value('id');
        $eliminado = function () {
            $e = EmpresaColaboradora::withTrashed()->firstOrCreate(['nombre' => 'CFN']);
            $e->trashed() || $e->delete();

            return $e->id;
        };
        $tecnicoOtraSede = fn () => Empleado::where('cargo', 'tecnico')->value('id');
        $asesor = fn () => Empleado::where('cedula', '1712345675')->value('id'); // administrador sin historial propio de demo
        $servicio = fn () => Servicio::value('id');
        $cita = fn () => Cita::value('id');
        $checklist = fn () => ChecklistItem::firstOrCreate(['nombre' => 'Luces'])->id;
        $X = 999999; // id inexistente
        // Cliente con un vehículo y sin historial: se puede eliminar definitivamente.
        $sinHistorial = function () {
            $c = Cliente::create(['tipo_documento' => 'pasaporte', 'numero_documento' => 'HUMO123', 'nombres' => 'Cliente Humo', 'telefono' => '0990000001']);
            Vehiculo::create(['cliente_id' => $c->id, 'placa' => 'HUM1234', 'marca_id' => Vehiculo::value('marca_id'), 'modelo' => 'Humo', 'anio' => 2020, 'color' => 'Gris', 'tipo_combustible' => 'gasolina']);

            return $c->id;
        };
        $vehiculoSinHistorial = fn () => Vehiculo::create(['cliente_id' => Cliente::value('id'), 'placa' => 'HUM5678', 'marca_id' => Vehiculo::value('marca_id'), 'modelo' => 'Humo', 'anio' => 2020, 'color' => 'Gris', 'tipo_combustible' => 'gasolina'])->id;

        return [
            'ordenes.listado' => [Livewire\Ordenes\Listado::class, [], $this->admin, [
                ['set', 'buscar', 'PBA'], ['set', 'estado', 'activas'], ['set', 'buscar', ''],
                ['call', 'cambiarEstado', $ot, 'en_proceso'], ['call', 'cambiarEstado', $X, 'en_proceso'],
                ['call', 'confirmarEntrega'], ['call', 'cancelarEntrega'], ['call', 'gotoPage', 2],
            ]],
            'ordenes.formulario (superadmin sin empleado)' => [Livewire\Ordenes\Formulario::class, [], $this->super, [
                ['set', 'buscarCliente', 'PBA'], ['call', 'seleccionarCliente', $cliente], ['call', 'seleccionarCliente', $X],
                ['set', 'kilometraje_ingreso', '45000'], ['call', 'recalcularProximo', true],
                ['set', 'tecnico_id', $tecnicoOtraSede], ['call', 'crearItemChecklist', 'Antena'], ['call', 'crearItemChecklist', '<b>'],
                ['call', 'agregarServicio', $servicio], ['call', 'agregarServicio', $X], ['call', 'agregarLibre'],
                ['set', 'items.1.descripcion', 'Lavado'], ['call', 'quitarItem', 1],
                ['set', 'observaciones_recepcion', "Ruido al frenar\n- Antena doblada"],
                ['set', 'checklist', [['nombre' => 'Luces', 'ok' => true, 'nota' => '', 'manual' => false], ['nombre' => 'Antena doblada', 'ok' => true, 'nota' => '', 'manual' => true]]],
                ['call', 'guardar'],                                   // sin asesor: error de validación, no 404
                ['set', 'asesor_id', $asesor], ['set', 'estado_cobro', 'pagado'], ['set', 'forma_cobro', 'cheque'],
                ['call', 'guardar', '0.00'],                           // forma de cobro inválida: error en el campo, no 500
                ['set', 'forma_cobro', 'efectivo'], ['set', 'incluye_iva', false],
                ['set', 'descuento_tipo', 'porcentaje'], ['set', 'descuento_porcentaje', 'abc'], ['call', 'guardar'], // error en el campo, no 500
                ['set', 'descuento_tipo', 'rol'], ['call', 'quitarCliente'], ['call', 'clienteRegistrado', $X, $X], ['call', 'seleccionarCliente', $cliente],
                ['call', 'guardar'],
            ]],
            'ordenes.registro-rapido' => [Livewire\Ordenes\RegistroRapido::class, [], $this->admin, [
                ['call', 'abrir', null, '1712345678'], ['call', 'guardar'], ['set', 'cliente.tipo_documento', 'inventado'], ['call', 'guardar'],
                ['set', 'cliente', []], ['set', 'vehiculo', ['placa' => ['x']]], ['call', 'guardar'],       // payload manipulado: error, no 500
                ['call', 'abrir', $X], ['call', 'abrir', $cliente], ['set', 'vehiculo.placa', 'pba4521'], ['set', 'vehiculo.marca', 'Kia'], ['call', 'guardar'], ['set', 'modal', false],
            ]],
            'ordenes.formulario (editar)' => [Livewire\Ordenes\Formulario::class, ['orden' => fn () => OrdenTrabajo::first()], $this->admin, [
                ['set', 'observaciones_recepcion', 'Revisión'], ['call', 'agregarLibre'], ['set', 'items.0.descripcion', 'Mano de obra'], ['call', 'guardar'],
                // Borrado rápido del catálogo (× con "Deshacer"): inexistente o repetido no da 404 ni 500.
                ['call', 'eliminarItemChecklist', 'No existe'], ['call', 'crearItemChecklist', 'Tapacubos'], ['call', 'eliminarItemChecklist', 'Tapacubos'],
                ['call', 'eliminarItemChecklist', 'Tapacubos'], ['call', 'eliminarServicioCatalogo', $X], ['call', 'eliminarServicioCatalogo', $servicio],
                ['call', 'eliminarServicioCatalogo', $servicio],
            ]],
            'sedes.listado' => [Livewire\Sedes\Listado::class, [], $this->admin, [
                ['call', 'nueva'], ['call', 'guardar'], ['set', 'form', ['nombre' => ['x']]], ['call', 'guardar'],   // vacío y payload manipulado: error, no 500
                ['set', 'form.nombre', 'Cumbayá'], ['set', 'form.direccion', 'Av. Interoceánica'], ['call', 'guardar'],
                ['call', 'editar', $X], ['call', 'marcarPrincipal', $X], ['call', 'confirmarEliminar', $X],
                ['set', 'eliminandoId', $X], ['call', 'eliminar'], ['call', 'eliminar'],
                ['call', 'editar', fn () => \App\Models\Sede::value('id')], ['set', 'form.es_principal', false], ['call', 'guardar'],
            ]],
            'vehiculos.listado' => [Livewire\Vehiculos\Listado::class, [], $this->admin, [
                ['set', 'buscar', 'PBA'], ['set', 'buscar', ''],
                ['call', 'confirmarEliminar', $vehiculo], ['call', 'confirmarEliminar', $X], ['call', 'eliminar'],  // con historial / inexistente
                ['call', 'confirmarEliminar', $vehiculoSinHistorial], ['call', 'eliminar'], ['call', 'eliminar'],  // definitivo; repetir no da 404
            ]],
            'vehiculos.formulario' => [Livewire\Vehiculos\Formulario::class, [], $this->admin, [
                ['set', 'buscarCliente', 'Juan'], ['call', 'seleccionarCliente', $cliente], ['set', 'placa', 'PZZ-1234'],
                ['set', 'marca', 'Toyota'], ['set', 'modelo', 'Yaris'], ['set', 'anio', '2021'], ['set', 'color', 'Rojo'], ['call', 'guardar'],
            ]],
            'vehiculos.formulario (editar)' => [Livewire\Vehiculos\Formulario::class, ['vehiculo' => fn () => Vehiculo::first()], $this->admin, [
                ['set', 'color', 'Plata'], ['set', 'placa', 'PBA-4521'], ['call', 'eliminarFoto', $X], ['call', 'guardar'],
            ]],
            'vehiculos.ficha' => [Livewire\Vehiculos\Ficha::class, ['vehiculo' => fn () => Vehiculo::first()], $this->admin, [['call', '$refresh']]],
            'clientes.listado' => [Livewire\Clientes\Listado::class, [], $this->admin, [
                ['set', 'buscar', 'Ana'], ['call', 'nuevo'], ['set', 'modal', false], ['call', 'editar', $cliente],
                ['set', 'empresa_colaboradora_id', $convenio], ['call', 'guardar'], ['call', 'editar', $X],
                ['call', 'ver', $cliente], ['set', 'verId', null], ['call', 'ver', $X],
                ['call', 'confirmarEliminar', $cliente], ['call', 'confirmarEliminar', $X], ['call', 'eliminar'],  // con historial / inexistente
                ['call', 'confirmarEliminar', $sinHistorial], ['call', 'eliminar'], ['call', 'eliminar'],          // definitivo; repetir no da 404
            ]],
            'convenios.listado (eliminado y desconocido)' => [Livewire\Convenios\Listado::class, [], $this->admin, [
                ['call', 'nuevo'], ['set', 'nombre', 'Convenio humo'], ['set', 'contacto', 'Ana'], ['call', 'guardar'],
                ['call', 'editar', $convenio], ['call', 'guardar'], ['call', 'editar', $X], ['call', 'editar', $eliminado],
                ['call', 'confirmarEliminar', $X], ['call', 'eliminar'],
                ['call', 'abrirAgregar', $convenio], ['set', 'buscarCliente', 'Ana'], ['set', 'buscarCliente', 'PBA'], ['set', 'buscarCliente', '17'],
                ['call', 'agregarCliente', $cliente], ['call', 'quitarCliente', $cliente], ['call', 'agregarCliente', $X], ['call', 'quitarCliente', $X],
                ['call', 'abrirAgregar', $X], ['call', 'abrirAgregar', $eliminado], ['set', 'agregandoId', null],
            ]],
            'citas.listado' => [Livewire\Citas\Listado::class, [], $this->admin, [
                ['set', 'estado', 'pendiente'], ['set', 'fecha', now()->toDateString()], ['call', 'nueva'],
                ['call', 'disponibilidadCitas', now()->format('Y-m')], ['call', 'disponibilidadCitas', '2026-13'], ['call', 'disponibilidadCitas', 'x'],
                ['set', 'form.fecha_deseada', '2026-02-30'], ['set', 'form.hora_inicio', '25:00'], ['call', 'guardar'], ['set', 'modal', false],
                ['call', 'confirmar', $cita], ['call', 'cancelar', $X], ['call', 'confirmar', $X], ['call', 'convertir', $X],
            ]],
            'empleados.listado' => [Livewire\Empleados\Listado::class, [], $this->admin, [
                ['set', 'filtroCargo', 'tecnico'], ['set', 'filtroCargo', 'inventado'], ['set', 'filtroCargo', ''], ['set', 'buscar', '17'],
                ['call', 'nuevo'], ['call', 'guardar'], ['set', 'modal', false], ['call', 'editar', $asesor], ['call', 'guardar'], ['call', 'editar', $X],
                ['call', 'confirmarRestablecer', $asesor], ['call', 'restablecer'], ['call', 'restablecer'], ['call', 'confirmarRestablecer', $X],
                ['call', 'confirmarRestablecer', $tecnicoOtraSede], ['call', 'confirmarRestablecer', fn () => $this->admin->empleado->id],
                ['call', 'confirmarEliminar', $X], ['call', 'confirmarEliminar', fn () => $this->admin->empleado->id], ['call', 'eliminar'],
                ['call', 'confirmarEliminar', $asesor], ['call', 'eliminar'], ['call', 'eliminar'], ['call', 'editar', $asesor], // oculto: aviso, no 404
            ]],
            'catalogos' => [Livewire\Configuracion\Catalogos::class, [], $this->admin, [
                ['call', 'editarServicio', $servicio], ['call', 'editarServicio', $X], ['call', 'guardarServicio'],
                ['set', 'tab', 'checklist'], ['call', 'toggleChecklist', $checklist], ['call', 'toggleChecklist', $X], ['call', 'moverChecklist', $checklist, 1],
                ['call', 'renombrarChecklist', $checklist], ['set', 'c_renombrar', 'Luces altas'], ['call', 'guardarNombreChecklist'], ['call', 'renombrarChecklist', $X],
                ['call', 'eliminarChecklist', $checklist], ['call', 'eliminarChecklist', $X], ['set', 'tab', 'otra'],
                ['call', 'nuevoServicio'], ['call', 'guardarServicio'], ['call', 'eliminarServicio', $servicio], ['call', 'eliminarServicio', $X],
            ]],
            'datos-empresa' => [Livewire\Configuracion\DatosEmpresa::class, [], $this->super, [['set', 'form.telefono', '022111222'], ['call', 'guardar'], ['call', 'quitarLogo'], ['set', 'form', []], ['call', 'guardar']]],
            'cuenta.mi-cuenta' => [Livewire\Cuenta\MiCuenta::class, [], $this->admin, [
                ['set', 'name', 'María López'], ['set', 'email', 'MARIA@TALLER.EC'], ['call', 'guardarPerfil'], ['set', 'name', '<b>'], ['call', 'guardarPerfil'],
                ['call', 'actualizarContrasena'], ['set', 'current_password', 'mala'], ['set', 'password', 'clave-nueva-1'], ['set', 'password_confirmation', 'clave-nueva-1'], ['call', 'actualizarContrasena'],
            ]],
            'cuenta.mi-cuenta (contraseña, sección inventada)' => [Livewire\Cuenta\MiCuenta::class, ['seccion' => 'inventada'], $this->admin, [['call', '$refresh']]],
            'sistema.auditoria' => [Livewire\Sistema\Auditoria::class, [], $this->super, [
                ['set', 'accion', 'login'], ['set', 'buscar', 'x'], ['call', 'verDetalle', $X], ['call', 'limpiarFiltros'],
            ]],
            'sistema.sesiones' => [Livewire\Sistema\Sesiones::class, [], $this->super, [['call', 'confirmarCierre', 'no-existe'], ['call', 'cerrar']]],
            'sistema.eliminados' => [Livewire\Sistema\Eliminados::class, [], $this->super, [['call', 'confirmarRestaurar', $X], ['call', 'restaurar']]],
            'sistema.estado' => [Livewire\Sistema\Estado::class, [], $this->super, [['call', 'limpiarCaches']]],
            'sistema.logs' => [Livewire\Sistema\Logs::class, [], $this->super, [['call', 'irA', 2], ['set', 'nivel', 'error']]],
            'sistema.errores' => [Livewire\Sistema\Errores::class, [], $this->super, [
                ['set', 'estado', 'todos'], ['set', 'tipo', 'http_404'], ['set', 'buscar', 'ERR-ABC123'], ['call', 'limpiarFiltros'],
                ['call', 'verDetalle', $X], ['call', 'resolver', $X], ['call', 'reabrir', $X],
            ]],
            'publico.inicio' => [Livewire\Publico\Inicio::class, [], null, [
                ['set', 'tipo', 'placa'], ['set', 'valor', 'PBA-4521'], ['call', 'consultar'],
                ['set', 'tipo', 'documento'], ['set', 'valor', '0000000000'], ['call', 'consultar'],
            ]],
            'publico.vista-vehiculo' => [Livewire\Publico\VistaVehiculo::class, ['token' => fn () => Vehiculo::value('qr_token')], null, [
                ['call', 'disponibilidadCitas', now()->format('Y-m')], ['call', 'disponibilidadCitas', '1999-01'],
                ['set', 'motivo', 'Revisión'], ['set', 'cliente_nombre', 'Juan'], ['set', 'cliente_telefono', '0991112233'], ['call', 'agendar'],
                ['set', 'fecha_deseada', 'no-es-fecha'], ['call', 'agendar'],
            ]],
        ];
    }

    public function test_a_cada_componente_con_su_rol_cambia_propiedades_y_llama_acciones_sin_404_419_403_ni_500(): void
    {
        $fallos = [];
        $pasos = 0;
        foreach ($this->escenarios() as $nombre => [$clase, $params, $user, $acciones]) {
            try {
                $lw = ($user ? LW::actingAs($user) : LW::withoutLazyLoading())->withoutLazyLoading()
                    ->test($clase, array_map(fn ($v) => $v instanceof Closure ? $v() : $v, $params));
            } catch (Throwable $e) {
                $fallos[] = "{$nombre} · montar → ".$this->describir($e);

                continue;
            }
            foreach ($acciones as $i => $paso) {
                $args = array_map(fn ($v) => $v instanceof Closure ? $v() : $v, array_slice($paso, 1));
                $pasos++;
                $antes = (int) RegistroError::sum('ocurrencias');
                try {
                    $paso[0] === 'set' ? $lw->set(...$args) : $lw->call(...$args);
                } catch (Throwable $e) {
                    $fallos[] = "{$nombre} · paso {$i} {$paso[0]} {$paso[1]} → ".$this->describir($e);

                    continue;
                }
                // Livewire::test pasa por el endpoint real: un 404/403/419/500 no lanza, responde. Lo delata el registro de errores.
                if ((int) RegistroError::sum('ocurrencias') > $antes) {
                    $r = RegistroError::latest('ultima_vez')->latest('id')->first();
                    $fallos[] = "{$nombre} · paso {$i} {$paso[0]} {$paso[1]} → {$r->tipo} {$r->codigo_http}: ".mb_strimwidth($r->mensaje, 0, 160, '…')." ({$r->archivo}:{$r->linea})";
                }
            }
        }

        $this->assertGreaterThan(100, $pasos);
        $this->assertSame([], $fallos, "Acciones que fallaron:\n".implode("\n", $fallos));
        $this->assertSame(0, RegistroError::count(), 'El humo no debe dejar errores registrados.');
    }

    public function test_b_post_real_al_endpoint_de_update_por_pantalla_con_los_cuatro_perfiles(): void
    {
        $perfiles = ['invitado' => null, 'sin_rol' => User::factory()->create(), 'admin' => $this->admin, 'superadmin' => $this->super];
        $params = ['orden' => OrdenTrabajo::value('id'), 'vehiculo' => Vehiculo::value('id'), 'token' => Vehiculo::value('qr_token')];

        $fallos = [];
        $revisadas = 0;
        foreach (Route::getRoutes() as $ruta) {
            /** @var Ruta $ruta */
            $accion = $ruta->getActionName();
            if (! in_array('GET', $ruta->methods(), true) || ! str_starts_with($accion, 'App\\Livewire\\') || str_contains($accion, 'Inventario')) {
                continue;
            }
            $url = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]], $ruta->uri()), '/');
            $mw = $ruta->gatherMiddleware();
            $publica = ! in_array('auth', $mw, true);
            $soloSuper = in_array('role:superadmin', $mw, true);

            // Snapshot con el perfil dueño de la pantalla.
            $this->app['auth']->forgetGuards();
            if (! $publica) {
                $this->actingAs($soloSuper ? $this->super : $this->admin);
            }
            $snapshots = $this->snapshotsDe($this->get($url)->assertOk()->getContent());
            $this->assertNotEmpty($snapshots, "{$url} sin componentes");

            foreach ($perfiles as $perfil => $user) {
                $esperado = match (true) {
                    $publica => 200,
                    $user === null => 401,
                    $perfil === 'sin_rol' => 403,
                    $perfil === 'admin' && $soloSuper => 403,
                    default => 200,
                };
                foreach ($snapshots as $s) {
                    $this->app['auth']->forgetGuards();
                    if ($user) {
                        $this->actingAs($user);
                    }
                    $status = $this->postLivewire($s['snapshot'], [], [['$refresh']])->getStatusCode();
                    $revisadas++;
                    if ($status !== $esperado) {
                        $fallos[] = sprintf('%-32s %-22s %-10s → %d (esperado %d)', $url, $s['nombre'], $perfil, $status, $esperado);
                    }
                }
            }
        }

        $this->assertGreaterThan(60, $revisadas);
        $this->assertSame([], $fallos, "Respuestas inesperadas del endpoint de update:\n".implode("\n", $fallos));
    }

    private function describir(Throwable $e): string
    {
        $donde = str_replace(base_path().DIRECTORY_SEPARATOR, '', $e->getFile()).':'.$e->getLine();

        return $e instanceof HttpExceptionInterface
            ? 'HTTP '.$e->getStatusCode()." en {$donde}"
            : $e::class.': '.mb_strimwidth($e->getMessage(), 0, 200, '…')." en {$donde}";
    }
}
