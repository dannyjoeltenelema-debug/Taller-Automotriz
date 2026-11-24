<?php

use App\Support\Permisos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Cargos: Administrador (admin), Asesor y Técnico; los mecánicos pasan a técnicos.
 * - Rol "admin" → "administrador" (mismos usuarios) y roles/permisos finales (App\Support\Permisos).
 * - Cada usuario con rol queda con su registro en empleados (la pantalla unificada los muestra a todos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->string('cargo', 20)->change();
        });
        DB::table('empleados')->where('cargo', 'mecanico')->update(['cargo' => 'tecnico']);

        if (! DB::table('roles')->where('name', 'administrador')->exists()) {
            DB::table('roles')->where('name', 'admin')->where('guard_name', 'web')->update(['name' => 'administrador']);
        }
        Permisos::sincronizar();

        $this->crearEmpleadosFaltantes();
    }

    private function crearEmpleadosFaltantes(): void
    {
        $sede = DB::table('sedes')->where('es_principal', true)->value('id') ?? DB::table('sedes')->min('id');
        if (! $sede) {
            return; // BD recién creada: los crean los seeders
        }

        $usuarios = DB::table('users')->whereNotNull('cedula')
            ->whereNotIn('id', DB::table('empleados')->whereNotNull('user_id')->select('user_id'))
            ->get(['id', 'name', 'cedula', 'bloqueado_at']);
        foreach ($usuarios as $u) {
            $existente = DB::table('empleados')->where('cedula', $u->cedula)->first(['id', 'user_id']);
            if ($existente) {
                if ($existente->user_id === null) {
                    DB::table('empleados')->where('id', $existente->id)->update(['user_id' => $u->id]);
                }

                continue;
            }
            $rol = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_type', 'App\\Models\\User')->where('model_id', $u->id)->value('roles.name');
            if (! $rol || strlen($u->cedula) !== 10) {
                continue;
            }
            $nombre = trim(preg_replace(['/[^\p{L}\s]/u', '/\s+/'], ['', ' '], $u->name)) ?: 'Usuario'; // solo letras, como exige el formulario
            $partes = explode(' ', $nombre, 2);
            DB::table('empleados')->insert([
                'sede_id' => $sede, 'user_id' => $u->id, 'nombres' => $partes[0], 'apellidos' => $partes[1] ?? $partes[0],
                'cedula' => $u->cedula, 'cargo' => $rol === 'asesor' ? 'asesor' : 'admin', 'activo' => $u->bloqueado_at === null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Los empleados creados se quedan (pueden tener órdenes); solo se revierten el nombre del rol y el tipo de columna. */
    public function down(): void
    {
        DB::table('roles')->where('name', 'administrador')->update(['name' => 'admin']);
        Schema::table('empleados', function (Blueprint $table) {
            $table->enum('cargo', ['admin', 'asesor', 'tecnico', 'mecanico'])->change();
        });
    }
};
