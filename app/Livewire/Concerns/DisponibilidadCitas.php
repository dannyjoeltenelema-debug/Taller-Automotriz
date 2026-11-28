<?php

namespace App\Livewire\Concerns;

use App\Services\AgendaCitas;
use Livewire\Attributes\Renderless;

/**
 * Disponibilidad de la agenda para el selector <x-selector-cita>: el calendario la pide al cambiar de mes
 * ($wire.disponibilidadCitas('2026-11')), una consulta agregada por mes y sin volver a renderizar el componente.
 */
trait DisponibilidadCitas
{
    /** Sede cuya agenda se consulta. */
    abstract protected function sedeAgenda(): ?int;

    /** @return array{mes: string, ocupacion: array<string, array<string, int>>} */
    #[Renderless]
    public function disponibilidadCitas(string $mes): array
    {
        return ['mes' => $mes, 'ocupacion' => AgendaCitas::ocupacionMes($this->sedeAgenda(), $mes)];
    }
}
