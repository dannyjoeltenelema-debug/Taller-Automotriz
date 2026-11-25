<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Borrado DEFINITIVO de clientes y vehículos (no soft delete, no "Registros eliminados").
 *
 * Solo se borra lo que no tiene historial: con órdenes de trabajo o citas se bloquea y se conserva. Las fotos se
 * borran en dos tiempos: los registros dentro de la transacción y los archivos después del commit; si el disco falla
 * no quedan registros huérfanos, solo un aviso en el log (FotosVehiculo::borrarRutas).
 */
class BorradoDefinitivo
{
    public function __construct(private FotosVehiculo $fotos) {}

    /** Mensaje de bloqueo del cliente, o null si se puede eliminar. Cuenta lo del cliente y lo de sus vehículos. */
    public function bloqueoCliente(int $clienteId): ?string
    {
        $vehiculos = Vehiculo::where('cliente_id', $clienteId)->select('id');
        $ordenes = OrdenTrabajo::where(fn ($q) => $q->where('cliente_id', $clienteId)->orWhereIn('vehiculo_id', $vehiculos))->count();
        if ($ordenes > 0) {
            return trans_choice('clientes.eliminar.bloqueo_ordenes', $ordenes, ['count' => $ordenes]);
        }
        $citas = Cita::whereIn('vehiculo_id', $vehiculos)->count();

        return $citas > 0 ? trans_choice('clientes.eliminar.bloqueo_citas', $citas, ['count' => $citas]) : null;
    }

    /** Mensaje de bloqueo del vehículo, o null si se puede eliminar. */
    public function bloqueoVehiculo(int $vehiculoId): ?string
    {
        $ordenes = OrdenTrabajo::where('vehiculo_id', $vehiculoId)->count();
        if ($ordenes > 0) {
            return trans_choice('vehiculos.eliminar.bloqueo_ordenes', $ordenes, ['count' => $ordenes]);
        }
        $citas = Cita::where('vehiculo_id', $vehiculoId)->count();

        return $citas > 0 ? trans_choice('vehiculos.eliminar.bloqueo_citas', $citas, ['count' => $citas]) : null;
    }

    /**
     * Elimina el cliente y sus vehículos (con sus fotos).
     *
     * @throws ValidationException si tiene historial (se revisa otra vez dentro de la transacción, con la fila bloqueada)
     */
    public function eliminarCliente(Cliente $cliente): void
    {
        $rutas = DB::transaction(function () use ($cliente) {
            Cliente::whereKey($cliente->id)->lockForUpdate()->value('id');
            $this->exigirSinHistorial($this->bloqueoCliente($cliente->id));

            $rutas = [];
            foreach ($cliente->vehiculos()->get() as $vehiculo) {
                $rutas = [...$rutas, ...$this->borrarVehiculo($vehiculo)];
            }
            $cliente->delete();

            return $rutas;
        });

        $this->fotos->borrarRutas($rutas);
    }

    /**
     * Elimina el vehículo y sus fotos.
     *
     * @throws ValidationException si tiene historial
     */
    public function eliminarVehiculo(Vehiculo $vehiculo): void
    {
        $rutas = DB::transaction(function () use ($vehiculo) {
            Vehiculo::whereKey($vehiculo->id)->lockForUpdate()->value('id');
            $this->exigirSinHistorial($this->bloqueoVehiculo($vehiculo->id));

            return $this->borrarVehiculo($vehiculo);
        });

        $this->fotos->borrarRutas($rutas);
    }

    /**
     * Borra las filas de fotos y el vehículo; devuelve las rutas de los archivos para borrarlos tras el commit.
     * Las fotos se borran con una sola consulta (sin eventos: el evento "deleted" de VehiculoFoto borraría los
     * archivos antes del commit). La auditoría queda en el borrado del vehículo.
     *
     * @return list<string|null>
     */
    private function borrarVehiculo(Vehiculo $vehiculo): array
    {
        $fotos = VehiculoFoto::where('vehiculo_id', $vehiculo->id)->get(['id', 'ruta', 'ruta_miniatura']);
        VehiculoFoto::where('vehiculo_id', $vehiculo->id)->delete();
        $vehiculo->delete();

        return $fotos->flatMap(fn ($f) => [$f->ruta, $f->ruta_miniatura])->all();
    }

    private function exigirSinHistorial(?string $bloqueo): void
    {
        if ($bloqueo !== null) {
            throw ValidationException::withMessages(['eliminar' => $bloqueo]);
        }
    }
}
