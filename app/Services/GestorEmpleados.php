<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Empleado + usuario + rol en una sola transacción. El cargo decide el acceso (Empleado::ROL_POR_CARGO):
 * - Administrador / Superadmin: usuario = cédula, contraseña inicial = la misma cédula (con hash), rol del cargo.
 * - Técnico: sin usuario. Si tenía uno (pasó de un cargo con acceso a técnico), se elimina y se cierran sus sesiones.
 * Eliminar: sin historial se borra; con historial (OT o cambios de estado) se quita el acceso y queda oculto (activo = false).
 */
class GestorEmpleados
{
    public const BORRADO = 'borrado';

    public const OCULTO = 'oculto';

    /** @param  array  $datos  columnas de `empleados` (nombres, apellidos, cedula, telefono, cargo, sede_id) */
    public function guardar(?Empleado $empleado, array $datos): Empleado
    {
        return DB::transaction(function () use ($empleado, $datos) {
            $empleado = tap($empleado ?? new Empleado(['activo' => true]))->fill($datos);
            $rol = Empleado::rolDeCargo($empleado->cargo);
            $user = $empleado->user;

            if ($rol) {
                $user = $this->guardarUsuario($user ?? $this->usuarioSuelto($empleado->cedula), $empleado, $rol);
                $empleado->user_id = $user->id;
                $empleado->save();
            } else {
                $empleado->user_id = null;
                $empleado->save();
                if ($user) {
                    $this->eliminarUsuario($user);
                    $empleado->setRelation('user', null);
                }
            }

            return $empleado;
        });
    }

    /** La contraseña vuelve a ser la cédula. Cierra sus sesiones e invalida el "Recordarme". */
    public function restablecerContrasena(Empleado $empleado): void
    {
        $user = $empleado->user;
        if (! $user) {
            return;
        }
        DB::transaction(function () use ($user) {
            $user->forceFill(['password' => $user->cedula, 'remember_token' => Str::random(60)])->saveQuietly(); // cast "hashed"
            Auditoria::registrar('password_restablecida', $user);
            $this->cerrarSesiones($user);
        });
    }

    /** ¿Figura en alguna OT (asesor o técnico) o en el historial de estados? Entonces no se puede borrar. */
    public function tieneHistorial(Empleado $empleado): bool
    {
        return $empleado->ordenesAsesor()->exists() || $empleado->ordenesTecnico()->exists() || $empleado->cambiosEstado()->exists();
    }

    /** @return self::BORRADO|self::OCULTO */
    public function eliminar(Empleado $empleado): string
    {
        return DB::transaction(function () use ($empleado) {
            $empleado = Empleado::whereKey($empleado->id)->lockForUpdate()->first() ?? $empleado;
            $user = $empleado->user;
            $conHistorial = $this->tieneHistorial($empleado);

            if ($conHistorial) {
                $empleado->forceFill(['activo' => false, 'user_id' => null])->save();
            } else {
                $empleado->delete();
            }
            if ($user) {
                $this->eliminarUsuario($user);
            }

            return $conHistorial ? self::OCULTO : self::BORRADO;
        });
    }

    /** Cuenta que quedó sin empleado (p. ej. un superadmin desvinculado): se reutiliza en vez de duplicar la cédula. */
    public function usuarioSuelto(string $cedula): ?User
    {
        return User::where('cedula', $cedula)->doesntHave('empleado')->first();
    }

    private function guardarUsuario(?User $user, Empleado $empleado, string $rol): User
    {
        $campos = ['name' => $empleado->nombre_completo, 'cedula' => $empleado->cedula];
        if (! $user) {
            // Contraseña inicial = cédula (cast "hashed"). Al editar, cambiar la cédula NO cambia la contraseña.
            $user = User::create([...$campos, 'password' => $empleado->cedula]);
        } else {
            $user->update($campos);
            if ($user->bloqueado_at) {
                $user->forceFill(['bloqueado_at' => null])->saveQuietly();
                Auditoria::registrar('desbloqueado', $user);
            }
        }
        if ($user->getRoleNames()->all() !== [$rol]) {
            $user->syncRoles([$rol]);
        }

        return $user;
    }

    /** Borra el usuario (sus roles se quitan con él) y sus sesiones. Las FK hacia users son nullOnDelete. */
    private function eliminarUsuario(User $user): void
    {
        $this->cerrarSesiones($user);
        $user->delete();
    }

    private function cerrarSesiones(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
