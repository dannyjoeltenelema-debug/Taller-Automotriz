<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migración de datos: una OT con cobro pendiente no lleva forma de cobro. Antes el formulario podía dejar "Efectivo" o
 * "Transferencia" en una OT pendiente; aquí se limpian a null. Es idempotente (una segunda corrida no cambia nada).
 * No hay down(): no se puede saber qué forma tenía cada una, y ese dato era incorrecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ordenes_trabajo')
            ->where('estado_cobro', 'pendiente')
            ->whereNotNull('forma_cobro')
            ->update(['forma_cobro' => null]);
    }

    public function down(): void
    {
        // Sin vuelta atrás (ver arriba).
    }
};
