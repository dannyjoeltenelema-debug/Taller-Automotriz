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
        // MySQL quita el índice implícito de la FK de sede_id cuando otro índice empieza por esa columna: antes de borrar
        // este, la FK necesita uno propio (una sola vez, aunque el rollback se repita).
        $sinIndicePropio = ! Schema::hasIndex('citas', 'citas_sede_id_idx');
        Schema::table('citas', function (Blueprint $table) use ($sinIndicePropio) {
            if ($sinIndicePropio) {
                $table->index('sede_id', 'citas_sede_id_idx');
            }
            $table->dropIndex('citas_agenda_idx');
        });
    }
};
