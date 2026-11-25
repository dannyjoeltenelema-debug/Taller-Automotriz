<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehiculo;

/** El superadmin pasa siempre (Gate::before). Eliminar es definitivo: solo con vehiculos.eliminar (administrador). */
class VehiculoPolicy
{
    public function delete(User $user, ?Vehiculo $vehiculo = null): bool
    {
        return $user->can('vehiculos.eliminar');
    }
}
