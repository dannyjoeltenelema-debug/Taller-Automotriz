<?php

namespace App\Livewire\Vehiculos;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Vehiculo;
use App\Services\BorradoDefinitivo;
use App\Support\Placa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Vehículos: ver (ficha), crear, editar, etiqueta QR y eliminar (definitivo, solo sin historial). */
#[Layout('components.layouts.panel')]
#[Title('Vehículos')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    /** Vehículo a eliminar (abre el modal de confirmación). */
    public ?int $eliminandoId = null;

    protected function permisoRequerido(): string
    {
        return 'vehiculos.ver';
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    // ───────────── Eliminar (definitivo) ─────────────

    /** Con historial no se puede: avisa con la cantidad. Si está libre, abre el modal de confirmación. */
    public function confirmarEliminar(int $id, BorradoDefinitivo $borrado): void
    {
        $this->authorize('delete', Vehiculo::class);

        if (! Vehiculo::whereKey($id)->exists()) {
            $this->avisarInexistente();

            return;
        }
        if ($bloqueo = $borrado->bloqueoVehiculo($id)) {
            $this->dispatch('toast', tipo: 'error', mensaje: $bloqueo);

            return;
        }
        $this->eliminandoId = $id;
    }

    public function eliminar(BorradoDefinitivo $borrado): void
    {
        $this->authorize('delete', Vehiculo::class);

        $vehiculo = $this->eliminandoId ? Vehiculo::find($this->eliminandoId) : null;
        $this->eliminandoId = null;
        if (! $vehiculo) {
            $this->avisarInexistente();

            return;
        }
        try {
            $borrado->eliminarVehiculo($vehiculo);
        } catch (ValidationException $e) { // le registraron una OT o una cita mientras el modal estaba abierto
            $this->dispatch('toast', tipo: 'error', mensaje: $e->getMessage());

            return;
        }

        $this->dispatch('toast', mensaje: __('vehiculos.eliminar.hecho', ['placa' => $vehiculo->placa_formateada]));
    }

    /** Datos del modal de confirmación: placa, descripción y cuántas fotos se borran. */
    #[Computed]
    public function porEliminar(): ?Vehiculo
    {
        return $this->eliminandoId
            ? Vehiculo::with('marca:id,nombre')->withCount('fotos')->find($this->eliminandoId, ['id', 'placa', 'marca_id', 'modelo', 'anio'])
            : null;
    }

    public function render()
    {
        $t = trim($this->buscar);

        $vehiculos = Vehiculo::query()
            ->select(['id', 'placa', 'marca_id', 'modelo', 'cliente_id', 'anio', 'color', 'tipo_combustible', 'kilometraje_actual'])
            ->with(['marca:id,nombre', 'cliente:id,nombres,numero_documento'])
            ->when($t !== '', function (Builder $q) use ($t) {
                if (ctype_digit($t)) {
                    $q->whereHas('cliente', fn ($c) => $c->where('numero_documento', 'like', $t.'%'));
                } else {
                    $q->where(fn ($w) => $w->where('placa', 'like', Placa::normalizar($t).'%')
                        ->orWhereHas('cliente', fn ($c) => $c->where('nombres', 'like', '%'.$t.'%'))
                        ->orWhere('modelo', 'like', $t.'%'));
                }
            })
            ->orderBy('placa')
            ->paginate(config('taller.paginacion.vehiculos'));
        // Se eliminó el último de una página que no es la primera: vuelve a la anterior.
        if ($vehiculos->isEmpty() && $vehiculos->currentPage() > 1) {
            $this->previousPage();

            return $this->render();
        }

        return view('livewire.vehiculos.listado', compact('vehiculos'));
    }
}
