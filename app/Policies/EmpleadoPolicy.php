<?php

namespace App\Policies;

use App\Models\Empleado;
use App\Models\User;
use App\Support\Permisos;

/** El superadmin pasa siempre (Gate::before): aquí solo se decide para los demás roles. */
class EmpleadoPolicy
{
    public function create(User $user): bool
    {
        return $user->can('empleados.crear');
    }

    /** Solo un superadmin edita o desactiva a otro superadmin. */
    public function update(User $user, Empleado $empleado): bool
    {
        return $user->can('empleados.editar') && ! $empleado->user?->hasRole(Permisos::SUPERADMIN);
    }
}
