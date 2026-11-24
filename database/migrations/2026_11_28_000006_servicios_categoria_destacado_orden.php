<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Catálogo de servicios por categorías, con destacados (botones fijos de la OT) y orden. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('servicios', function (Blueprint $table) {
            $table->string('categoria', 60)->nullable()->after('descripcion');
            $table->boolean('destacado')->default(false)->after('activo');
            $table->unsignedSmallInteger('orden')->default(0)->after('destacado');
            $table->index(['activo', 'categoria', 'orden'], 'servicios_activo_categoria_orden_idx');
        });
    }

    public function down(): void
    {
        Schema::table('servicios', function (Blueprint $table) {
            $table->dropIndex('servicios_activo_categoria_orden_idx');
        });
        Schema::table('servicios', function (Blueprint $table) {
            $table->dropColumn(['categoria', 'destacado', 'orden']);
        });
    }
};
