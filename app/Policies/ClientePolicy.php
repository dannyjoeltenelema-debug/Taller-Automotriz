<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

/** El superadmin pasa siempre (Gate::before). Eliminar es definitivo: solo con clientes.eliminar (administrador). */
class ClientePolicy
{
    public function delete(User $user, ?Cliente $cliente = null): bool
    {
        return $user->can('clientes.eliminar');
    }
}
