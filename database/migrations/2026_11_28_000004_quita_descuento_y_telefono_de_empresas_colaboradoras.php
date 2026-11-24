<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Empresas colaboradoras: sin % de descuento (ahora es por orden) y sin teléfono. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas_colaboradoras', function (Blueprint $table) {
            $table->dropColumn(['porcentaje_descuento', 'telefono']);
        });
    }

    public function down(): void
    {
        Schema::table('empresas_colaboradoras', function (Blueprint $table) {
            $table->decimal('porcentaje_descuento', 5, 2)->default(0)->after('ruc');
            $table->string('telefono', 20)->nullable()->after('contacto');
        });
    }
};
