<?php

namespace App\Policies;

use App\Models\Empleado;
use App\Models\User;

/**
 * El superadmin pasa siempre (Gate::before): aquí solo se decide para los demás roles.
 * Un administrador gestiona técnicos y administradores; los superadmins solo los gestiona otro superadmin
 * (ve sus filas, pero sin acciones, y recibe 403 si fuerza la acción).
 */
class EmpleadoPolicy
{
    public function create(User $user): bool
    {
        return $user->can('empleados.crear');
    }

    public function update(User $user, Empleado $empleado): bool
    {
        return $user->can('empleados.editar') && ! $empleado->esSuperadmin();
    }

    public function delete(User $user, Empleado $empleado): bool
    {
        return $user->can('empleados.eliminar') && ! $empleado->esSuperadmin();
    }

    /** Restablecer la contraseña (vuelve a ser la cédula). */
    public function restablecerContrasena(User $user, Empleado $empleado): bool
    {
        return $this->update($user, $empleado);
    }

    /** ¿Puede dar este cargo? El cargo Superadmin solo lo asigna un superadmin (que ya pasó por Gate::before). */
    public function asignarCargo(User $user, string $cargo): bool
    {
        return $cargo !== Empleado::SUPERADMIN && $user->can('empleados.editar'); // un cargo inventado lo rechaza la validación
    }
}
