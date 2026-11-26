<?php

use App\Support\Catalogos;
use App\Support\Permisos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Datos: quedan 3 cargos (Técnico, Administrador, Superadmin) y el rol sale del cargo. Desaparece el cargo/rol "asesor".
 * - empleados con cargo asesor → admin (Administrador);
 * - empleados cuyo usuario tiene el rol superadmin → cargo superadmin;
 * - usuarios con rol asesor → rol administrador; se borra el rol asesor y se re-sincronizan los permisos;
 * - empleados activos con cargo de acceso y sin usuario: se les crea (usuario = cédula, contraseña inicial = cédula)
 *   o se vincula el usuario suelto con esa cédula.
 * Idempotente. Sin down(): el rol asesor ya no existe en el código.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('empleados')->where('cargo', 'asesor')->update(['cargo' => 'admin', 'updated_at' => now()]);

            $rolId = fn (string $nombre) => DB::table('roles')->where('name', $nombre)->where('guard_name', 'web')->value('id');
            $usuariosCon = fn (?int $rol) => $rol
                ? DB::table('model_has_roles')->where('role_id', $rol)->where('model_type', 'App\\Models\\User')->pluck('model_id')
                : collect();

            if ($super = $rolId(Permisos::SUPERADMIN)) {
                DB::table('empleados')->whereIn('user_id', $usuariosCon($super))->update(['cargo' => 'superadmin']);
            }

            if ($asesor = $rolId('asesor')) {
                $admin = $rolId(Permisos::ADMINISTRADOR) ?? DB::table('roles')->insertGetId(['name' => Permisos::ADMINISTRADOR, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
                $yaAdmin = $usuariosCon($admin);
                foreach ($usuariosCon($asesor) as $userId) {
                    if (! $yaAdmin->contains($userId)) {
                        DB::table('model_has_roles')->insert(['role_id' => $admin, 'model_type' => 'App\\Models\\User', 'model_id' => $userId]);
                    }
                }
                DB::table('model_has_roles')->where('role_id', $asesor)->delete();
                DB::table('role_has_permissions')->where('role_id', $asesor)->delete();
                DB::table('roles')->where('id', $asesor)->delete();
            }

            $this->crearUsuariosFaltantes($rolId);
        });

        Permisos::sincronizar();
        Catalogos::olvidar();
    }

    private function crearUsuariosFaltantes(Closure $rolId): void
    {
        $roles = ['admin' => $rolId(Permisos::ADMINISTRADOR), 'superadmin' => $rolId(Permisos::SUPERADMIN)];
        $empleados = DB::table('empleados')->whereIn('cargo', array_keys($roles))->whereNull('user_id')->where('activo', true)
            ->get(['id', 'nombres', 'apellidos', 'cedula', 'cargo']);

        foreach ($empleados as $e) {
            $existente = DB::table('users')->where('cedula', $e->cedula)->first(['id']);
            if ($existente && DB::table('empleados')->where('user_id', $existente->id)->exists()) {
                Log::warning("Empleado {$e->id}: su cédula ya es usuario de otro empleado; queda sin acceso.");

                continue;
            }
            $userId = $existente?->id ?? DB::table('users')->insertGetId([
                'name' => trim($e->nombres.' '.$e->apellidos), 'cedula' => $e->cedula, 'email' => null,
                'password' => Hash::make($e->cedula), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('empleados')->where('id', $e->id)->update(['user_id' => $userId]);
            if ($roles[$e->cargo] && ! DB::table('model_has_roles')->where('model_type', 'App\\Models\\User')->where('model_id', $userId)->exists()) {
                DB::table('model_has_roles')->insert(['role_id' => $roles[$e->cargo], 'model_type' => 'App\\Models\\User', 'model_id' => $userId]);
            }
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: el rol asesor ya no existe en el código.
    }
};
