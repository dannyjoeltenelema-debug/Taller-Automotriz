<?php

namespace App\Livewire\Vehiculos;

use App\Livewire\Concerns\ExigePermiso;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;

#[Layout('components.layouts.panel')]
class Ficha extends Component
{
    use ExigePermiso;

    /** Id y no modelo: el modelo con sus relaciones viajaba entero en el snapshot (ver Ordenes\Formulario::$ordenId). */
    #[Locked]
    public int $vehiculoId;

    /** Vehículo resuelto por la ruta con sus relaciones; solo vive en la petición del montaje. */
    private ?Vehiculo $vehiculo = null;

    protected function permisoRequerido(): string
    {
        return 'vehiculos.ver';
    }

    public function mount(Vehiculo $vehiculo): void
    {
        $this->vehiculoId = $vehiculo->id;
        $this->vehiculo = $vehiculo->load(['marca', 'cliente']);
        Catalogos::asignarConvenios($this->vehiculo->cliente); // convenio desde la caché: sin consulta extra
    }

    /** La ficha no tiene acciones; si algún día las tiene, el vehículo se vuelve a cargar aquí (find, no findOrFail). */
    private function vehiculo(): ?Vehiculo
    {
        if (! $this->vehiculo) {
            // En una petición de Livewire la ruta ya resolvió el vehículo (PersistentMiddleware): se reutiliza.
            $this->vehiculo = (app(PersistentMiddleware::class)->getResolvedRouteModel(Vehiculo::class, $this->vehiculoId)
                ?? Vehiculo::find($this->vehiculoId))?->loadMissing(['marca', 'cliente']);
            $this->vehiculo && Catalogos::asignarConvenios($this->vehiculo->cliente);
        }

        return $this->vehiculo;
    }

    public function render()
    {
        abort_unless($this->vehiculo(), 404); // solo en el montaje (la ruta ya lo resolvió); la ficha no tiene acciones

        // Una sola consulta de OTs no canceladas; de ahí salen historial, en curso y la última OT.
        $ordenes = $this->vehiculo->ordenes()
            ->where('estado', '!=', 'cancelado')
            ->orderByDesc('fecha_ingreso')
            ->get(['id', 'vehiculo_id', 'codigo', 'fecha_ingreso', 'estado', 'total', 'kilometraje_ingreso', 'proximo_kilometraje', 'tecnico_id']);

        // Historial de mantenimientos = OTs entregadas
        $historial = $ordenes->where('estado', 'entregado')->values()
            ->load(['items:id,orden_id,descripcion', 'tecnico:id,nombres,apellidos']);

        return view('livewire.vehiculos.ficha', [
            'vehiculo' => $this->vehiculo,
            'historial' => $historial,
            'fotos' => $this->vehiculo->fotos()->get(['id', 'vehiculo_id']),
            'activas' => $ordenes->whereIn('estado', OrdenTrabajo::ESTADOS_ACTIVOS)->values(),
            'proximoKm' => $this->vehiculo->proximoKilometrajeDesde($ordenes->first()),
        ])->title('Vehículo '.$this->vehiculo->placa_formateada);
    }
}
