<?php

namespace App\Livewire\Clientes;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Services\BorradoDefinitivo;
use App\Support\Catalogos;
use App\Support\ReglasCliente;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Clientes: ver, crear, editar y eliminar (definitivo, solo sin historial: App\Services\BorradoDefinitivo).
 * Campos, normalización y reglas: App\Support\ReglasCliente (las mismas del registro rápido de la OT).
 */
#[Layout('components.layouts.panel')]
#[Title('Clientes')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $tipo_documento = 'cedula';

    public string $numero_documento = '';

    public string $nombres = '';

    public string $telefono = '';

    public string $email = '';

    public string $direccion = '';

    public $empresa_colaboradora_id = '';

    /** Cliente cuyo detalle se muestra (abre el modal "Ver"). */
    public ?int $verId = null;

    /** Cliente a eliminar (abre el modal de confirmación). */
    public ?int $eliminandoId = null;

    protected function permisoRequerido(): string
    {
        return 'clientes.ver';
    }

    /** ?editar=ID abre el modal de edición (enlace desde el registro rápido de la OT); ?ver=ID, el detalle (ficha del vehículo). */
    public function mount(): void
    {
        if ($id = request()->integer('editar')) {
            $this->editar($id);
        } elseif ($id = request()->integer('ver')) {
            $this->ver($id);
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function nuevo(): void
    {
        $this->resetValidation();
        $this->editandoId = null;
        $this->fill(ReglasCliente::vacio());
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $c = Cliente::find($id);
        if (! $c) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->editandoId = $c->id;
        $this->fill(ReglasCliente::desde($c));
        $this->modal = true;
    }

    public function guardar(): void
    {
        $this->authorize($this->editandoId ? 'clientes.editar' : 'clientes.crear');

        $datos = ReglasCliente::normalizar($this->only(ReglasCliente::CAMPOS));
        $this->fill($datos);
        $this->validate(ReglasCliente::reglas($datos, $this->editandoId), ReglasCliente::mensajes($datos), ReglasCliente::atributos());

        $cliente = $this->editandoId ? Cliente::find($this->editandoId) : new Cliente;
        if (! $cliente) {
            $this->avisarInexistente();

            return;
        }
        $cliente->fill(ReglasCliente::paraGuardar($datos))->save();
        if ($cliente->wasRecentlyCreated) {
            $this->dispatch('fila-nueva', id: 'cli-'.$cliente->id);
        }

        $this->modal = false;
        $this->dispatch('toast', mensaje: 'Cliente guardado.');
    }

    // ───────────── Ver ─────────────

    public function ver(int $id): void
    {
        if (! Cliente::whereKey($id)->exists()) {
            $this->avisarInexistente();

            return;
        }
        $this->verId = $id;
    }

    /** Detalle del modal "Ver": datos, vehículos y últimas OT (3 consultas, solo con el modal abierto). */
    #[Computed]
    public function detalle(): ?array
    {
        $cliente = $this->verId ? Cliente::with(['vehiculos' => fn ($q) => $q->select(['id', 'cliente_id', 'placa', 'marca_id', 'modelo', 'anio', 'color'])->orderBy('placa'), 'vehiculos.marca:id,nombre'])
            ->find($this->verId) : null;
        if (! $cliente) {
            return null;
        }
        Catalogos::asignarConvenios($cliente);

        return [
            'cliente' => $cliente,
            'ordenes' => OrdenTrabajo::where('cliente_id', $cliente->id)
                ->orderByDesc('fecha_ingreso')->orderByDesc('id')
                ->limit(config('taller.clientes.ultimas_ordenes'))
                ->get(['id', 'codigo', 'fecha_ingreso', 'estado', 'total']),
        ];
    }

    // ───────────── Eliminar (definitivo) ─────────────

    /** Con historial no se puede: avisa con la cantidad. Si está libre, abre el modal de confirmación. */
    public function confirmarEliminar(int $id, BorradoDefinitivo $borrado): void
    {
        $this->authorize('delete', Cliente::class);

        if (! Cliente::whereKey($id)->exists()) {
            $this->avisarInexistente();

            return;
        }
        if ($bloqueo = $borrado->bloqueoCliente($id)) {
            $this->dispatch('toast', tipo: 'error', mensaje: $bloqueo);

            return;
        }
        $this->eliminandoId = $id;
    }

    public function eliminar(BorradoDefinitivo $borrado): void
    {
        $this->authorize('delete', Cliente::class);

        $cliente = $this->eliminandoId ? Cliente::find($this->eliminandoId) : null;
        $this->eliminandoId = null;
        if (! $cliente) {
            $this->avisarInexistente();

            return;
        }
        try {
            $borrado->eliminarCliente($cliente);
        } catch (ValidationException $e) { // le registraron una OT o una cita mientras el modal estaba abierto
            $this->dispatch('toast', tipo: 'error', mensaje: $e->getMessage());

            return;
        }

        if ($this->verId === $cliente->id) {
            $this->verId = null;
        }
        $this->dispatch('toast', mensaje: __('clientes.eliminar.hecho', ['nombre' => $cliente->nombres]));
    }

    /** Datos del modal de confirmación: nombre, documento y cuántos vehículos se van con él. */
    #[Computed]
    public function porEliminar(): ?Cliente
    {
        return $this->eliminandoId
            ? Cliente::withCount('vehiculos')->find($this->eliminandoId, ['id', 'tipo_documento', 'numero_documento', 'nombres'])
            : null;
    }

    public function render()
    {
        $clientes = Cliente::buscar($this->buscar)
            ->select(['id', 'tipo_documento', 'numero_documento', 'nombres', 'telefono', 'email', 'empresa_colaboradora_id'])
            ->with('vehiculos:id,cliente_id,placa')
            ->withCount('ordenes')
            ->orderBy('nombres')
            ->paginate(config('taller.paginacion.clientes'));
        // Se eliminó el último de una página que no es la primera: vuelve a la anterior.
        if ($clientes->isEmpty() && $clientes->currentPage() > 1) {
            $this->previousPage();

            return $this->render();
        }
        Catalogos::asignarConvenios($clientes->getCollection()); // empresa desde la caché: sin consulta extra

        return view('livewire.clientes.listado', [
            'clientes' => $clientes,
            'convenios' => Catalogos::convenios(),
        ]);
    }
}
