<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Índice de la agenda de citas: ocupación del mes y cupo de una franja por sede (App\Services\AgendaCitas). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            $table->index(['sede_id', 'fecha_deseada', 'hora_inicio'], 'citas_agenda_idx');
        });
    }

    public function down(): void
    {
        Schema::table('citas', function (Blueprint $table) {
            // La FK de sede_id conserva su propio índice (creado con la tabla): este se puede quitar.
            $table->dropIndex('citas_agenda_idx');
        });
    }
};
