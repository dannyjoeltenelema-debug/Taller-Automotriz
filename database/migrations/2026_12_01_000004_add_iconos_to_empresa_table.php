<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Logo del taller (Datos del taller): `empresa.logo` (ya existía) guarda el logo de la barra; se agregan el favicon
 * (32×32) y el apple-touch-icon (180×180). Rutas relativas al disco "public" (los genera App\Services\LogoEmpresa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresa', function (Blueprint $table) {
            if (! Schema::hasColumn('empresa', 'favicon')) {
                $table->string('favicon')->nullable()->after('logo');
            }
            if (! Schema::hasColumn('empresa', 'apple_touch_icon')) {
                $table->string('apple_touch_icon')->nullable()->after('favicon');
            }
        });
    }

    public function down(): void
    {
        Schema::table('empresa', function (Blueprint $table) {
            $table->dropColumn(['favicon', 'apple_touch_icon']);
        });
    }
};
