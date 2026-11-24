<?php

namespace App\Livewire\Vehiculos;

use App\Livewire\Concerns\ExigePermiso;
use App\Models\Vehiculo;
use App\Support\Placa;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.panel')]
#[Title('Vehículos')]
class Listado extends Component
{
    use ExigePermiso, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    protected function permisoRequerido(): string
    {
        return 'vehiculos.ver';
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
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

        return view('livewire.vehiculos.listado', compact('vehiculos'));
    }
}
