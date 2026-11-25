<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles y permisos del panel (Spatie). Única definición: la usan la migración, el seeder, las rutas y las pruebas.
 *
 * Permiso = "{modulo}.{accion}" (p. ej. vehiculos.ver). El superadmin pasa siempre (Gate::before en AppServiceProvider),
 * pero se le asignan todos para que la tabla sea fiel. El técnico no tiene cuenta.
 */
final class Permisos
{
    public const SUPERADMIN = 'superadmin';

    public const ADMINISTRADOR = 'administrador';

    public const ASESOR = 'asesor';

    public const ROLES = [self::SUPERADMIN, self::ADMINISTRADOR, self::ASESOR];

    public const ACCIONES = ['ver', 'crear', 'editar', 'eliminar'];

    /** Módulo → roles (además del superadmin) que lo usan completo. */
    public const MODULOS = [
        'ordenes' => [self::ADMINISTRADOR, self::ASESOR],
        'citas' => [self::ADMINISTRADOR, self::ASESOR],
        'clientes' => [self::ADMINISTRADOR, self::ASESOR],
        'vehiculos' => [self::ADMINISTRADOR, self::ASESOR],
        'empleados' => [self::ADMINISTRADOR],
        'empresas' => [self::ADMINISTRADOR],
        'catalogos' => [self::ADMINISTRADOR],
        'taller' => [self::ADMINISTRADOR],
        'sistema' => [],
    ];

    /**
     * Acciones de un módulo reservadas a algunos de sus roles (además del superadmin): borrar un cliente o un vehículo
     * es definitivo, así que el asesor ve, crea y edita, pero no elimina.
     */
    public const RESTRINGIDOS = [
        'clientes.eliminar' => [self::ADMINISTRADOR],
        'vehiculos.eliminar' => [self::ADMINISTRADOR],
    ];

    /** @return list<string> */
    public static function todos(): array
    {
        return self::deModulos(array_keys(self::MODULOS));
    }

    /** @return list<string> */
    public static function deRol(string $rol): array
    {
        if ($rol === self::SUPERADMIN) {
            return self::todos();
        }

        $permisos = self::deModulos(array_keys(array_filter(self::MODULOS, fn (array $roles) => in_array($rol, $roles, true))));

        return array_values(array_filter($permisos, fn (string $p) => in_array($rol, self::RESTRINGIDOS[$p] ?? [$rol], true)));
    }

    /** Middleware de las rutas que solo exigen tener un rol del panel (ajustes de cuenta). */
    public static function middlewareRolDelPanel(): string
    {
        return 'role:'.implode('|', self::ROLES);
    }

    /** Crea lo que falte y deja cada rol con exactamente sus permisos. Idempotente. */
    public static function sincronizar(): void
    {
        $registro = app(PermissionRegistrar::class);
        $registro->forgetCachedPermissions();

        $existentes = Permission::where('guard_name', 'web')->pluck('name')->all();
        $ahora = now();
        Permission::insert(array_map(
            fn (string $p) => ['name' => $p, 'guard_name' => 'web', 'created_at' => $ahora, 'updated_at' => $ahora],
            array_values(array_diff(self::todos(), $existentes)),
        ));
        $registro->forgetCachedPermissions();

        foreach (self::ROLES as $rol) {
            Role::findOrCreate($rol, 'web')->permissions()->sync(
                Permission::where('guard_name', 'web')->whereIn('name', self::deRol($rol))->pluck('id')
            );
        }
        $registro->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $modulos
     * @return list<string>
     */
    private static function deModulos(array $modulos): array
    {
        $permisos = [];
        foreach ($modulos as $modulo) {
            foreach (self::ACCIONES as $accion) {
                $permisos[] = "{$modulo}.{$accion}";
            }
        }

        return $permisos;
    }
}
