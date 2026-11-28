<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Migración de DATOS: la OT queda con tres estados (Recibido, En proceso, Entregado).
 *  - "listo_entrega" → "en_proceso": todavía no se entregó.
 *  - "cancelado" → "entregado": se agrega "- Orden cancelada (estado migrado)" a las observaciones de recepción, para no
 *    perder el dato.
 * Cada OT movida deja una fila en `auditorias` (acción "estado_migrado") y su traza en `ot_estados`.
 * La columna `estado` no se altera (el enum de la BD admite los valores viejos; la aplicación ya no los usa).
 * Idempotente: una segunda corrida no encuentra OT en esos estados.
 */
return new class extends Migration
{
    public const NOTA_CANCELADA = '- Orden cancelada (estado migrado)';

    /** @var array<string, string> */
    private const MAPA = ['listo_entrega' => 'en_proceso', 'cancelado' => 'entregado'];

    public function up(): void
    {
        $movidas = [];

        DB::transaction(function () use (&$movidas) {
            foreach (self::MAPA as $viejo => $nuevo) {
                $ordenes = DB::table('ordenes_trabajo')->where('estado', $viejo)->lockForUpdate()
                    ->get(['id', 'sede_id', 'observaciones_recepcion']);
                $movidas[$viejo] = $ordenes->count();
                $ahora = now();

                foreach ($ordenes as $o) {
                    $cambios = ['estado' => $nuevo, 'updated_at' => $ahora];
                    if ($viejo === 'cancelado') {
                        $obs = rtrim((string) $o->observaciones_recepcion);
                        $cambios['observaciones_recepcion'] = ($obs === '' ? '' : $obs."\n").self::NOTA_CANCELADA;
                    }
                    DB::table('ordenes_trabajo')->where('id', $o->id)->update($cambios);

                    DB::table('ot_estados')->insert([
                        'orden_id' => $o->id, 'estado_anterior' => $viejo, 'estado_nuevo' => $nuevo,
                        'empleado_id' => null, 'nota' => 'Estado migrado (la OT quedó con tres estados)', 'created_at' => $ahora,
                    ]);
                    DB::table('auditorias')->insert([
                        'user_id' => null, 'accion' => 'estado_migrado',
                        'auditable_type' => 'App\Models\OrdenTrabajo', 'auditable_id' => $o->id,
                        'valores_antes' => json_encode(['estado' => $viejo]),
                        'valores_despues' => json_encode(['estado' => $nuevo]),
                        'ip' => null, 'user_agent' => null, 'sede_id' => $o->sede_id, 'created_at' => $ahora,
                    ]);
                }
            }
        });

        Log::info('OT con tres estados: '.json_encode($movidas));
    }

    /** Sin vuelta atrás: no se sabe qué OT "en proceso" estaban listas para entrega. */
    public function down(): void {}
};
