<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fotos de vehículos. Los archivos viven en el disco privado (ver App\Services\FotosVehiculo). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehiculo_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->cascadeOnDelete();
            $table->string('ruta');
            $table->string('ruta_miniatura');
            $table->unsignedSmallInteger('ancho');
            $table->unsignedSmallInteger('alto');
            $table->unsignedInteger('bytes');
            $table->foreignId('subido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('vehiculo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehiculo_fotos');
    }
};
