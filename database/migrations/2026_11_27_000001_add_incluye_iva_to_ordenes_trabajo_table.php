<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Interruptor "Incluir IVA" por OT. Default true: las OT existentes siguen con IVA (su iva e iva_porcentaje no cambian).
 * iva_porcentaje sigue guardando la tasa vigente al crear la OT aunque no se aplique, para que un cambio futuro en
 * empresa no altere la OT si luego se vuelve a encender el IVA.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->boolean('incluye_iva')->default(true)->after('iva_porcentaje');
        });
    }

    public function down(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->dropColumn('incluye_iva');
        });
    }
};
