<?php

namespace App\Livewire\Vehiculos;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Livewire\Concerns\ManejaFotos;
use App\Models\Cliente;
use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use App\Services\FotosVehiculo;
use App\Support\Catalogos;
use App\Support\Placa;
use App\Support\ReglasVehiculo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;

/** Alta/edición de un vehículo con sus fotos. Las reglas de los campos están en App\Support\ReglasVehiculo. */
#[Layout('components.layouts.panel')]
class Formulario extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, ManejaFotos;

    /** Vehículo en edición (null = nuevo). Id y no modelo: ver Ordenes\Formulario::$ordenId. */
    #[Locked]
    public ?int $vehiculoId = null;

    private ?Vehiculo $vehiculoMontado = null;

    public ?int $cliente_id = null;

    public string $buscarCliente = '';

    public string $placa = '';

    public string $marca = '';

    public string $modelo = '';

    public $anio = '';

    public string $color = '';

    public string $tipo_combustible = 'gasolina';

    protected function permisoRequerido(): string
    {
        return $this->vehiculoId ? 'vehiculos.editar' : 'vehiculos.crear';
    }

    public function mount(?Vehiculo $vehiculo = null): void
    {
        if ($vehiculo?->exists) {
            $vehiculo->load('marca:id,nombre');
            $this->vehiculoMontado = $vehiculo;
            $this->vehiculoId = $vehiculo->id;
            $this->cliente_id = $vehiculo->cliente_id;
            $this->fill(ReglasVehiculo::desde($vehiculo));
        } elseif ($clienteId = request()->integer('cliente')) {
            $this->cliente_id = Cliente::whereKey($clienteId)->value('id');
        }
    }

    #[Computed]
    public function vehiculo(): ?Vehiculo
    {
        if (! $this->vehiculoId) {
            return null;
        }
        if ($this->vehiculoMontado?->getKey() === $this->vehiculoId) {
            return $this->vehiculoMontado;
        }

        return app(PersistentMiddleware::class)->getResolvedRouteModel(Vehiculo::class, $this->vehiculoId)
            ?? Vehiculo::find($this->vehiculoId);
    }

    #[Computed]
    public function cliente(): ?Cliente
    {
        return $this->cliente_id ? Cliente::find($this->cliente_id, ['id', 'nombres', 'numero_documento']) : null;
    }

    #[Computed]
    public function resultadosCliente()
    {
        return mb_strlen(trim($this->buscarCliente)) >= 2
            ? Cliente::buscar($this->buscarCliente)->orderBy('nombres')->limit(8)->get(['id', 'nombres', 'numero_documento'])
            : collect();
    }

    /** Fotos ya guardadas del vehículo. */
    #[Computed]
    public function guardadas()
    {
        return $this->vehiculo ? $this->vehiculo->fotos()->get() : collect();
    }

    public function seleccionarCliente(int $id): void
    {
        $this->cliente_id = $id;
        $this->buscarCliente = '';
    }

    /** Placa: formato y unicidad al salir del campo. */
    public function updatedPlaca(): void
    {
        $this->placa = Placa::normalizar($this->placa);
        try {
            $this->validateOnly('placa', ReglasVehiculo::reglas($this->vehiculoId), ReglasVehiculo::mensajes(), ReglasVehiculo::atributos());
        } finally {
            $this->placa = Placa::formatear($this->placa);
        }
    }

    public function eliminarFoto(int $id): void
    {
        $foto = VehiculoFoto::where('vehiculo_id', $this->vehiculoId)->find($id);
        if (! $foto) {
            $this->avisarInexistente();

            return;
        }
        Gate::authorize('delete', $foto);
        $foto->delete(); // el modelo borra también los archivos
        unset($this->guardadas);
        $this->dispatch('fotos-existentes', total: $this->guardadas->count());
        $this->dispatch('toast', mensaje: __('vehiculos.fotos.eliminada'));
    }

    public function guardar(FotosVehiculo $servicioFotos)
    {
        if ($this->vehiculoId && ! $this->vehiculo) {
            $this->avisarInexistente('errores.vehiculo_inexistente');

            return null;
        }

        $this->fill(ReglasVehiculo::normalizar($this->only(ReglasVehiculo::CAMPOS)));
        try {
            $this->validate(
                ['cliente_id' => ['required', 'exists:clientes,id']] + ReglasVehiculo::reglas($this->vehiculoId) + $this->reglasFotos($this->guardadas->count()),
                ReglasVehiculo::mensajes() + $this->mensajesFotos(),
                ['cliente_id' => 'propietario'] + ReglasVehiculo::atributos(),
            );
        } finally {
            $this->placa = Placa::formatear($this->placa);
        }

        $vehiculo = DB::transaction(function () use ($servicioFotos) {
            $datos = ['cliente_id' => $this->cliente_id] + ReglasVehiculo::paraGuardar($this->only(ReglasVehiculo::CAMPOS));
            $vehiculo = $this->vehiculo ? tap($this->vehiculo)->update($datos) : Vehiculo::create($datos);
            $servicioFotos->guardar($vehiculo, $this->fotos, auth()->id());

            return $vehiculo;
        });

        session()->flash('ok', 'Vehículo '.$vehiculo->placa_formateada.' guardado.');

        return $this->redirectRoute('vehiculos.show', $vehiculo, navigate: true);
    }

    public function render()
    {
        return view('livewire.vehiculos.formulario', [
            'vehiculo' => $this->vehiculo,
            'guardadas' => $this->guardadas,
            'marcas' => Catalogos::marcas(),
        ])->title($this->vehiculo ? 'Editar '.$this->vehiculo->placa_formateada : 'Nuevo vehículo');
    }
}
