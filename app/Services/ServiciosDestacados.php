<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Destacado" automático por uso: un servicio es destacado si está entre los N más usados en las OT de los últimos
 * D días (config/taller.php → servicios_destacados_cantidad / servicios_destacados_dias).
 *
 * - Uso = número de OT distintas con una línea servicio_fijo de ese servicio. Con 0 usos nunca es destacado.
 * - Empates: por nombre.
 * - Una sola consulta agregada, en caché. Se invalida al guardar o eliminar una OT o un servicio (y expira con el TTL de
 *   respaldo, así la ventana de días avanza aunque nadie guarde nada).
 */
class ServiciosDestacados
{
    public const CLAVE = 'taller:servicios:usos:v1';

    /** @return array<int, int> servicio_id => usos */
    public function usos(): array
    {
        return Cache::remember(self::CLAVE, config('taller.cache.ttl_seg'), fn () => DB::table('ot_items')
            ->join('ordenes_trabajo', 'ordenes_trabajo.id', '=', 'ot_items.orden_id')
            ->where('ot_items.tipo', 'servicio_fijo')
            ->whereNotNull('ot_items.servicio_id')
            ->where('ordenes_trabajo.fecha_ingreso', '>=', now()->subDays(config('taller.servicios_destacados_dias'))->startOfDay())
            ->groupBy('ot_items.servicio_id')
            ->selectRaw('ot_items.servicio_id, COUNT(DISTINCT ot_items.orden_id) as usos')
            ->pluck('usos', 'servicio_id')
            ->map(fn ($n) => (int) $n)
            ->all());
    }

    /**
     * Los servicios recibidos, ordenados por uso (más usados primero) y luego por nombre, con `usos` y `destacado`.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Collection<int, T>  $servicios
     * @return Collection<int, T>
     */
    public function ordenar(Collection $servicios): Collection
    {
        $usos = $this->usos();
        $ordenados = $servicios
            ->each(fn ($s) => $s->setAttribute('usos', $usos[$s->id] ?? 0))
            ->sort(fn ($a, $b) => [$b->usos, mb_strtolower($a->nombre)] <=> [$a->usos, mb_strtolower($b->nombre)])
            ->values();

        $cantidad = (int) config('taller.servicios_destacados_cantidad');

        return $ordenados->each(fn ($s, $i) => $s->setAttribute('destacado', $s->usos > 0 && $i < $cantidad));
    }

    public static function olvidar(): void
    {
        Cache::forget(self::CLAVE);
        DB::afterCommit(fn () => Cache::forget(self::CLAVE)); // nadie re-cachea datos previos al commit
    }
}
