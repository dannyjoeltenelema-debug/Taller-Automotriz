<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VehiculoFoto;

class VehiculoFotoPolicy
{
    public function view(User $user, VehiculoFoto $foto): bool
    {
        return $user->can('vehiculos.ver');
    }

    public function delete(User $user, VehiculoFoto $foto): bool
    {
        return $user->can('vehiculos.editar');
    }
}
