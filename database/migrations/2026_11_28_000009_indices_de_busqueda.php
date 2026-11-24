<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices que faltaban para búsquedas y orden: modelo del vehículo (LIKE 'x%') y el listado de empleados
 * (ORDER BY activo, apellidos, nombres). Placa, documento, nombre del cliente, estado y fecha de la OT ya los tenían.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehiculos', fn (Blueprint $table) => $table->index('modelo'));
        Schema::table('empleados', fn (Blueprint $table) => $table->index(['activo', 'apellidos', 'nombres'], 'empleados_activo_nombre_idx'));
    }

    public function down(): void
    {
        Schema::table('vehiculos', fn (Blueprint $table) => $table->dropIndex(['modelo']));
        Schema::table('empleados', fn (Blueprint $table) => $table->dropIndex('empleados_activo_nombre_idx'));
    }
};
