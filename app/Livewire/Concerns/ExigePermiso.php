<?php

namespace App\Livewire\Concerns;

/**
 * Defensa en profundidad: además del middleware de la ruta, cada petición del componente (montaje, acciones,
 * carga diferida) exige el permiso. El superadmin pasa siempre (Gate::before).
 */
trait ExigePermiso
{
    abstract protected function permisoRequerido(): string;

    public function bootExigePermiso(): void
    {
        abort_unless(auth()->user()?->can($this->permisoRequerido()), 403);
    }
}
