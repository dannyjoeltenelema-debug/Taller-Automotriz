<?php

use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Migración de DATOS: limpia los datos fantasma de la BD local.
 *
 * 1. Sedes: queda solo "Matriz — Av. 10 de Agosto N45-120 y Río Palora, Quito" como principal. Lo que apuntaba a
 *    otra sede (empleados, OT, citas, facturas y, solo en datos, inventario) pasa a Matriz; si un producto ya tenía
 *    stock en Matriz, se suman las cantidades en esa fila y se borra la duplicada. Después se eliminan las otras sedes
 *    (auditoría y registro de errores conservan su historial: su sede_id queda en null por la clave foránea).
 * 2. Empleados: los reales son solo los de los dos superadmin (SUPERADMINS). De los demás (técnicos, administradores
 *    y asesores de prueba): las OT quedan sin técnico ("—"), el asesor ("quién recibe", obligatorio) pasa al empleado
 *    del Super Administrador 1, se eliminan sus usuarios (roles, permisos y sesiones) y luego los empleados.
 *
 * Cada reasignación y cada borrado deja una fila en `auditorias` (sin usuario). En una BD sin fila `empresa` o sin
 * los superadmin (instalación nueva, tests) no hace nada: los seeders ya siembran solo Matriz y los dos superadmin.
 * Idempotente: una segunda corrida no encuentra nada que mover.
 */
return new class extends Migration
{
    private const MATRIZ = 'Matriz';

    private const DIRECCION = 'Av. 10 de Agosto N45-120 y Río Palora, Quito';

    /** Cédulas de los superadmin; el primero recibe las OT de los asesores eliminados. */
    private const SUPERADMINS = ['1729057412', '1721708608'];

    /** @var array<string, int|string> */
    public array $resumen = [];

    public function up(): void
    {
        if (! DB::table('empresa')->exists()) {
            return;
        }

        DB::transaction(function () {
            $this->limpiarSedes();
            $this->limpiarEmpleados();
        });

        Catalogos::olvidar(); // el query builder no dispara los eventos que invalidan la caché
        Log::info('Limpieza de sedes y empleados de prueba: '.json_encode($this->resumen, JSON_UNESCAPED_UNICODE));
    }

    /** Sin vuelta atrás: los registros eliminados no se pueden reconstruir (ver el respaldo previo a la migración). */
    public function down(): void {}

    private function limpiarSedes(): void
    {
        $matriz = DB::table('sedes')->get(['id', 'nombre'])
            ->first(fn ($s) => NombreNormalizado::de($s->nombre) === NombreNormalizado::de(self::MATRIZ));
        if (! $matriz) {
            $this->resumen['sedes'] = 'sin Matriz: no se tocaron';

            return;
        }

        $ahora = now();
        DB::table('sedes')->where('id', $matriz->id)->update([
            'direccion' => self::DIRECCION, 'es_principal' => true, 'activa' => true, 'updated_at' => $ahora,
        ]);

        $otras = DB::table('sedes')->where('id', '!=', $matriz->id)->lockForUpdate()->get(['id', 'nombre']);
        $ids = $otras->pluck('id')->all();
        $this->resumen['sedes_eliminadas'] = $otras->pluck('nombre')->implode(', ') ?: '—';
        if ($ids === []) {
            return;
        }

        foreach (['empleados', 'ordenes_trabajo', 'citas', 'facturas', 'movimientos_inventario'] as $tabla) {
            $this->resumen["{$tabla}_a_matriz"] = DB::table($tabla)->whereIn('sede_id', $ids)->update(['sede_id' => $matriz->id]);
        }

        // Inventario por sede (solo datos, sin tocar el código de Inventario): una fila por producto y sede.
        [$movidas, $sumadas] = [0, 0];
        foreach (DB::table('inventarios')->whereIn('sede_id', $ids)->orderBy('id')->get(['id', 'producto_id', 'stock']) as $fila) {
            $enMatriz = DB::table('inventarios')->where('sede_id', $matriz->id)->where('producto_id', $fila->producto_id)->lockForUpdate()->first(['id']);
            if ($enMatriz) {
                DB::table('inventarios')->where('id', $enMatriz->id)->update(['stock' => DB::raw('stock + '.(0 + $fila->stock)), 'updated_at' => $ahora]);
                DB::table('inventarios')->where('id', $fila->id)->delete();
                $sumadas++;
            } else {
                DB::table('inventarios')->where('id', $fila->id)->update(['sede_id' => $matriz->id, 'updated_at' => $ahora]);
                $movidas++;
            }
        }
        $this->resumen['inventarios_movidas'] = $movidas;
        $this->resumen['inventarios_sumadas'] = $sumadas;

        foreach ($otras as $s) {
            $this->auditar('eliminado', 'App\Models\Sede', $s->id, ['nombre' => $s->nombre], ['reasignado_a' => self::MATRIZ]);
        }
        DB::table('sedes')->whereIn('id', $ids)->delete();
    }

    private function limpiarEmpleados(): void
    {
        $receptor = DB::table('empleados')->where('cedula', self::SUPERADMINS[0])->value('id');
        if (! $receptor) {
            $this->resumen['empleados'] = 'sin el empleado del Super Administrador 1: no se tocaron';

            return;
        }

        $prueba = DB::table('empleados')->whereNotIn('cedula', self::SUPERADMINS)->lockForUpdate()->get(['id', 'user_id', 'nombres', 'apellidos', 'cedula', 'cargo']);
        $ids = $prueba->pluck('id')->all();
        $usuarios = $prueba->pluck('user_id')->filter()->values()->all();
        $this->resumen['empleados_eliminados'] = count($ids);
        $this->resumen['usuarios_eliminados'] = count($usuarios);
        if ($ids === []) {
            return;
        }

        $ahora = now();
        $sinTecnico = DB::table('ordenes_trabajo')->whereIn('tecnico_id', $ids)->pluck('id');
        $asesor = DB::table('ordenes_trabajo')->whereIn('asesor_id', $ids)->get(['id', 'asesor_id', 'sede_id']);
        $this->resumen['ot_sin_tecnico'] = $sinTecnico->count();
        $this->resumen['ot_asesor_reasignado'] = $asesor->count();
        $this->resumen['ot_tocadas'] = $sinTecnico->merge($asesor->pluck('id'))->unique()->count();

        DB::table('ordenes_trabajo')->whereIn('tecnico_id', $ids)->update(['tecnico_id' => null, 'updated_at' => $ahora]);
        DB::table('ordenes_trabajo')->whereIn('asesor_id', $ids)->update(['asesor_id' => $receptor, 'updated_at' => $ahora]);
        foreach ($asesor as $o) {
            $this->auditar('reasignado', 'App\Models\OrdenTrabajo', $o->id, ['asesor_id' => $o->asesor_id], ['asesor_id' => $receptor], $o->sede_id);
        }
        foreach ($sinTecnico as $id) {
            $this->auditar('reasignado', 'App\Models\OrdenTrabajo', $id, ['tecnico_id' => 'empleado de prueba'], ['tecnico_id' => null]);
        }

        if ($usuarios !== []) {
            DB::table('sessions')->whereIn('user_id', $usuarios)->delete();
            DB::table('model_has_roles')->where('model_type', 'App\Models\User')->whereIn('model_id', $usuarios)->delete();
            DB::table('model_has_permissions')->where('model_type', 'App\Models\User')->whereIn('model_id', $usuarios)->delete();
        }
        // ot_estados.empleado_id y movimientos_inventario.empleado_id quedan en null por su clave foránea.
        DB::table('empleados')->whereIn('id', $ids)->delete();
        if ($usuarios !== []) {
            DB::table('users')->whereIn('id', $usuarios)->delete();
        }

        foreach ($prueba as $e) {
            $this->auditar('eliminado', 'App\Models\Empleado', $e->id, [
                'nombres' => $e->nombres, 'apellidos' => $e->apellidos, 'cedula' => $e->cedula, 'cargo' => $e->cargo, 'user_id' => $e->user_id,
            ], ['motivo' => 'empleado de prueba']);
        }
    }

    private function auditar(string $accion, string $tipo, int $id, array $antes, array $despues, ?int $sedeId = null): void
    {
        DB::table('auditorias')->insert([
            'user_id' => null, 'accion' => $accion, 'auditable_type' => $tipo, 'auditable_id' => $id,
            'valores_antes' => json_encode($antes, JSON_UNESCAPED_UNICODE), 'valores_despues' => json_encode($despues, JSON_UNESCAPED_UNICODE),
            'ip' => null, 'user_agent' => null, 'sede_id' => $sedeId, 'created_at' => now(),
        ]);
    }
};
