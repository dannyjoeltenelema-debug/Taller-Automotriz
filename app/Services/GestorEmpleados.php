<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Empleado;
use App\Models\User;
use App\Support\Permisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Empleado + usuario + rol en una sola transacción. El usuario de acceso es la cédula del empleado.
 * Desactivar un empleado bloquea su usuario y cierra sus sesiones; reactivarlo lo desbloquea.
 */
class GestorEmpleados
{
    /**
     * @param  array  $datos  columnas de `empleados`
     * @param  array{rol: string, email: string|null, password: string|null}|null  $acceso  null = sin acceso al sistema
     */
    public function guardar(?Empleado $empleado, array $datos, ?array $acceso): Empleado
    {
        return DB::transaction(function () use ($empleado, $datos, $acceso) {
            $empleado = tap($empleado ?? new Empleado)->fill($datos);
            $user = $empleado->user;

            if ($acceso) {
                $user = $this->guardarUsuario($user ?? $this->usuarioSuelto($empleado->cedula), $empleado, $acceso);
                $empleado->user_id = $user->id;
            } elseif ($user) {
                // Pasó a un cargo sin acceso (técnico): su cuenta queda bloqueada, sin roles y desvinculada.
                $this->bloquear($user);
                $user->syncRoles([]);
                $empleado->user_id = null;
            }
            $empleado->save();

            if ($acceso) {
                $empleado->activo ? $this->desbloquear($user) : $this->bloquear($user);
            }

            return $empleado;
        });
    }

    public function cambiarActivo(Empleado $empleado, bool $activo): void
    {
        DB::transaction(function () use ($empleado, $activo) {
            $empleado->update(['activo' => $activo]);
            if ($empleado->user) {
                $activo ? $this->desbloquear($empleado->user) : $this->bloquear($empleado->user);
            }
        });
    }

    /** ¿Queda otro superadmin que pueda entrar, además de este usuario? */
    public function hayOtroSuperadminActivo(User $user): bool
    {
        return User::role(Permisos::SUPERADMIN)->whereNull('bloqueado_at')->whereKeyNot($user->id)->exists();
    }

    /** Cuenta que quedó sin empleado (p. ej. un asesor que pasó a técnico y vuelve): se reutiliza. */
    public function usuarioSuelto(string $cedula): ?User
    {
        return User::where('cedula', $cedula)->doesntHave('empleado')->first();
    }

    private function guardarUsuario(?User $user, Empleado $empleado, array $acceso): User
    {
        $campos = ['name' => $empleado->nombre_completo, 'cedula' => $empleado->cedula, 'email' => $acceso['email'] ?: null];
        if ($acceso['password']) {
            $campos['password'] = $acceso['password']; // cast "hashed"
        }
        $user = $user ? tap($user)->update($campos) : User::create($campos);
        if ($user->roles->pluck('name')->all() !== [$acceso['rol']]) {
            $user->syncRoles([$acceso['rol']]);
        }

        return $user;
    }

    private function bloquear(User $user): void
    {
        if (! $user->bloqueado_at) {
            // remember_token nuevo: invalida el "Recordarme" de sus navegadores.
            $user->forceFill(['bloqueado_at' => now(), 'remember_token' => Str::random(60)])->saveQuietly();
            Auditoria::registrar('bloqueado', $user);
        }
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    private function desbloquear(User $user): void
    {
        if ($user->bloqueado_at) {
            $user->forceFill(['bloqueado_at' => null])->saveQuietly();
            Auditoria::registrar('desbloqueado', $user);
        }
    }
}
