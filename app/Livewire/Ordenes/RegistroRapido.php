<?php

namespace App\Livewire\Ordenes;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Livewire\Concerns\ManejaFotos;
use App\Models\Cliente;
use App\Models\Vehiculo;
use App\Services\FotosVehiculo;
use App\Support\Catalogos;
use App\Support\Placa;
use App\Support\ReglasCliente;
use App\Support\ReglasVehiculo;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal "Registro rápido de cliente y vehículo" de la OT. Es un componente hijo aparte: escribir, validar y guardar
 * aquí no re-renderiza el formulario de la orden. Al guardar emite `cliente-registrado` con los ids.
 */
class RegistroRapido extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, ManejaFotos;

    public bool $modal = false;

    public array $cliente = [];

    public array $vehiculo = [];

    /** Cliente al que se le agrega otro vehículo (null = se registra también el cliente). */
    #[Locked]
    public ?int $soloVehiculoDe = null;

    /** Cliente ya registrado con el documento escrito: se le agrega el vehículo; sus datos no se tocan. */
    #[Locked]
    public ?int $clienteExistenteId = null;

    protected function permisoRequerido(): string
    {
        return 'vehiculos.crear';
    }

    /** @param  array  $inicial  ['nombres', 'telefono', 'placa'] precargados (cita de un vehículo no registrado): abre el modal. */
    public function mount(array $inicial = []): void
    {
        $this->limpiar();
        if ($inicial) {
            $this->cliente['nombres'] = (string) ($inicial['nombres'] ?? '');
            $this->cliente['telefono'] = (string) ($inicial['telefono'] ?? '');
            $this->vehiculo['placa'] = Placa::formatear($inicial['placa'] ?? '');
            $this->modal = true;
        }
    }

    /** @param  string  $texto  lo que se estaba buscando en la OT: precarga documento, placa o nombre */
    #[On('abrir-registro-rapido')]
    public function abrir(?int $clienteId = null, string $texto = ''): void
    {
        $this->limpiar();
        if ($clienteId) {
            if (! Cliente::whereKey($clienteId)->exists()) {
                $this->avisarInexistente('errores.cliente_inexistente');

                return;
            }
            $this->soloVehiculoDe = $clienteId;
        }

        $t = trim(mb_substr($texto, 0, 100));
        if (! $clienteId && $t !== '') {
            if (ctype_digit($t)) {
                $this->cliente['tipo_documento'] = strlen($t) === 13 ? 'ruc' : 'cedula';
                $this->cliente['numero_documento'] = $t;
                $this->buscarClienteExistente();
            } elseif (Placa::pareceValida($t)) {
                $this->vehiculo['placa'] = Placa::formatear($t);
            } else {
                $this->cliente['nombres'] = $t;
            }
        }
        $this->modal = true;
    }

    private function limpiar(): void
    {
        $this->resetValidation();
        $this->cliente = ReglasCliente::vacio();
        $this->vehiculo = ReglasVehiculo::vacio();
        $this->reset(['soloVehiculoDe', 'clienteExistenteId']);
        $this->limpiarFotos();
    }

    public function updated(string $propiedad): void
    {
        if ($propiedad === 'cliente.numero_documento') {
            $this->buscarClienteExistente();
        }
        // Placa: formato y unicidad al salir del campo.
        if ($propiedad === 'vehiculo.placa') {
            $this->vehiculo['placa'] = Placa::normalizar($this->vehiculo['placa'] ?? '');
            try {
                $this->validateOnly('vehiculo.placa', ReglasVehiculo::reglas(null, 'vehiculo.'), ReglasVehiculo::mensajes('vehiculo.'), ReglasVehiculo::atributos('vehiculo.'));
            } finally {
                $this->vehiculo['placa'] = Placa::formatear($this->vehiculo['placa']);
            }
        }
    }

    /** ¿Ya existe un cliente con ese documento? Usa el índice UNIQUE. */
    private function buscarClienteExistente(): void
    {
        $documento = ReglasCliente::normalizar($this->cliente)['numero_documento'];
        $this->clienteExistenteId = $documento !== '' ? Cliente::where('numero_documento', $documento)->value('id') : null;
        unset($this->titular);
    }

    /** Cliente ya registrado al que se le agregará el vehículo (elegido en la OT o encontrado por documento). */
    #[Computed]
    public function titular(): ?Cliente
    {
        $id = $this->soloVehiculoDe ?? $this->clienteExistenteId;
        $cliente = $id ? Cliente::find($id, ['id', 'nombres', 'numero_documento', 'empresa_colaboradora_id']) : null;
        if ($cliente) {
            Catalogos::asignarConvenios($cliente); // de la caché: sin consulta extra
        }

        return $cliente;
    }

    public function guardar(FotosVehiculo $servicioFotos): void
    {
        $this->cliente = ReglasCliente::normalizar($this->cliente);
        $this->vehiculo = ReglasVehiculo::normalizar($this->vehiculo);
        if (! $this->soloVehiculoDe) {
            $this->buscarClienteExistente(); // se re-verifica al guardar (el documento pudo cambiar)
        }
        $conClienteNuevo = ! $this->titular;
        if ($conClienteNuevo) {
            $this->authorize('clientes.crear');
        }

        try {
            $this->validate(
                ($conClienteNuevo ? ReglasCliente::reglas($this->cliente, null, 'cliente.') : [])
                    + ReglasVehiculo::reglas(null, 'vehiculo.') + $this->reglasFotos(),
                ReglasCliente::mensajes($this->cliente, 'cliente.') + ReglasVehiculo::mensajes('vehiculo.') + $this->mensajesFotos(),
                ReglasCliente::atributos('cliente.') + ReglasVehiculo::atributos('vehiculo.'),
            );
        } finally {
            $this->vehiculo['placa'] = Placa::formatear($this->vehiculo['placa']);
        }

        [$clienteId, $vehiculoId] = DB::transaction(function () use ($conClienteNuevo, $servicioFotos) {
            $clienteId = $conClienteNuevo ? Cliente::create(ReglasCliente::paraGuardar($this->cliente))->id : $this->titular->id;
            $vehiculo = Vehiculo::create(['cliente_id' => $clienteId] + ReglasVehiculo::paraGuardar($this->vehiculo));
            $servicioFotos->guardar($vehiculo, $this->fotos, auth()->id());

            return [$clienteId, $vehiculo->id];
        });

        $this->modal = false;
        $this->limpiar();
        $this->dispatch('cliente-registrado', clienteId: $clienteId, vehiculoId: $vehiculoId);
    }

    public function render()
    {
        return view('livewire.ordenes.registro-rapido', [
            'titular' => $this->titular,
            'convenios' => Catalogos::convenios(),
            'marcas' => Catalogos::marcas(),
        ]);
    }
}
