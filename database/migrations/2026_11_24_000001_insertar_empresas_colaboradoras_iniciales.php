<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Migración de DATOS: crea las empresas colaboradoras reales del taller con 0 % de descuento.
 *
 * Por qué migración y no seeder: en cualquier máquina (y en producción) siempre se corre
 * `migrate`, no siempre `db:seed`; y la tabla `migrations` garantiza que esto se ejecuta UNA
 * sola vez por BD. Si luego el admin renombra o elimina una empresa, no vuelve a aparecer.
 *
 * Es una foto del momento: usa el query builder (no el modelo) y la lista va escrita aquí.
 *
 * up(): por cada nombre, si ya existe una fila con el mismo nombre (TRIM + sin distinguir
 *       mayúsculas), activa o eliminada (soft delete), no la toca. Si no existe, la inserta.
 * down(): borra solo las filas de esta lista que siguen intactas (0 %, sin RUC/contacto/teléfono,
 *       sin clientes, sin eliminar, nunca editadas ni auditadas). Las demás se quedan y se anota
 *       en el log.
 */
return new class extends Migration
{
    /** Lista exacta, tal como la entregó el taller (sin corregir ortografía ni mayúsculas). */
    private const EMPRESAS = [
        'Avianca',
        'Colegio Fernandez Madrid',
        'ALAMBREC',
        'Canada School LIEDNEL',
        'AGRIPAC',
        'Foot Print LIEDNEL',
        'DEPRATI',
        'QUIFATEX',
        'PICHINCHA',
        'LEVAPAN',
        'Amable Arauz',
        'Hauwei',
        'CFN',
    ];

    /** Clave de la caché de catálogos al momento de escribir esta migración (App\Support\Catalogos::CLAVE). */
    private const CLAVE_CACHE = 'taller:catalogos:v2';

    public function up(): void
    {
        DB::transaction(function () {
            // Incluye las eliminadas (deleted_at) a propósito: el query builder no aplica el scope de SoftDeletes.
            $existentes = DB::table('empresas_colaboradoras')->pluck('nombre')
                ->map(fn ($n) => self::clave($n))
                ->flip();

            $ahora = now();
            $filas = [];
            foreach (self::EMPRESAS as $nombre) {
                if ($existentes->has(self::clave($nombre))) {
                    continue;
                }
                $filas[] = [
                    'nombre' => $nombre, 'porcentaje_descuento' => 0,
                    'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => null,
                ];
                $existentes->put(self::clave($nombre), true);
            }

            if ($filas) {
                DB::table('empresas_colaboradoras')->insert($filas);
            }
        });

        $this->olvidarCache();
    }

    public function down(): void
    {
        DB::transaction(function () {
            $candidatas = DB::table('empresas_colaboradoras')
                ->whereIn('nombre', self::EMPRESAS)
                ->get(['id', 'nombre', 'porcentaje_descuento', 'ruc', 'contacto', 'telefono', 'deleted_at', 'created_at', 'updated_at']);

            $conClientes = DB::table('clientes')->whereIn('empresa_colaboradora_id', $candidatas->pluck('id'))
                ->distinct()->pluck('empresa_colaboradora_id')->flip();
            $auditadas = Schema::hasTable('auditorias')
                ? DB::table('auditorias')->where('auditable_type', 'App\\Models\\EmpresaColaboradora')
                    ->whereIn('auditable_id', $candidatas->pluck('id'))->distinct()->pluck('auditable_id')->flip()
                : collect();

            $borrar = [];
            foreach ($candidatas as $e) {
                $motivo = match (true) {
                    $conClientes->has($e->id) => 'tiene clientes vinculados',
                    (float) $e->porcentaje_descuento !== 0.0 => 'tiene porcentaje asignado',
                    $e->deleted_at !== null => 'está eliminada (soft delete)',
                    $e->ruc !== null || $e->contacto !== null || $e->telefono !== null => 'tiene datos cargados',
                    (string) $e->created_at !== (string) $e->updated_at || $auditadas->has($e->id) => 'fue editada',
                    default => null,
                };
                if ($motivo) {
                    Log::warning("Migración empresas colaboradoras (down): se conserva «{$e->nombre}» (id {$e->id}) porque {$motivo}.");
                } else {
                    $borrar[] = $e->id;
                }
            }

            if ($borrar) {
                DB::table('empresas_colaboradoras')->whereIn('id', $borrar)->delete();
            }
        });

        $this->olvidarCache();
    }

    private static function clave(?string $nombre): string
    {
        return mb_strtolower(trim((string) $nombre));
    }

    /** El insert por query builder no dispara observers: se invalida la caché de catálogos a mano. */
    private function olvidarCache(): void
    {
        try {
            Cache::forget(self::CLAVE_CACHE);
            if (class_exists(\App\Support\Catalogos::class)) {
                \App\Support\Catalogos::olvidar(); // clave vigente (si cambió de versión) + memo del request
            }
        } catch (\Throwable $e) {
            // Sin caché disponible (p. ej. tabla cache aún no creada): expira sola por el TTL de respaldo.
            Log::notice('Migración empresas colaboradoras: no se pudo limpiar la caché de catálogos: '.$e->getMessage());
        }
    }
};
