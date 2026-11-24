<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El modelo del vehículo pasa a texto libre (vehiculos.modelo) y la marca queda enlazada directamente
 * (vehiculos.marca_id). La tabla `modelos` desaparece. Además:
 *  - tipo_combustible: solo gasolina, diesel, hibrido y electrico (App\Enums\TipoCombustible); el GLP pasa a gasolina.
 *  - intervalo_mantenimiento_km: nullable (null = config taller.intervalo_mantenimiento_km).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->foreignId('marca_id')->nullable()->after('cliente_id')->constrained('marcas');
            $table->string('modelo', 80)->nullable()->after('marca_id');
        });

        DB::table('modelos')->orderBy('id')->get(['id', 'marca_id', 'nombre'])->each(
            fn ($m) => DB::table('vehiculos')->where('modelo_id', $m->id)->update(['marca_id' => $m->marca_id, 'modelo' => $m->nombre])
        );
        DB::table('vehiculos')->where('tipo_combustible', 'glp')->update(['tipo_combustible' => 'gasolina']);

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropForeign(['modelo_id']);
        });
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropColumn('modelo_id');
        });
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->unsignedBigInteger('marca_id')->nullable(false)->change();
            $table->string('modelo', 80)->nullable(false)->change();
            $table->string('tipo_combustible', 20)->default('gasolina')->change();
            $table->unsignedInteger('intervalo_mantenimiento_km')->nullable()->default(null)->change();
        });

        Schema::dropIfExists('modelos');
    }

    public function down(): void
    {
        Schema::create('modelos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('marca_id')->constrained('marcas')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->timestamps();
            $table->unique(['marca_id', 'nombre']);
        });
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->foreignId('modelo_id')->nullable()->after('cliente_id')->constrained('modelos');
        });

        DB::table('vehiculos')->orderBy('id')->get(['id', 'marca_id', 'modelo'])->each(function ($v) {
            DB::table('modelos')->insertOrIgnore(['marca_id' => $v->marca_id, 'nombre' => $v->modelo, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('vehiculos')->where('id', $v->id)->update([
                'modelo_id' => DB::table('modelos')->where('marca_id', $v->marca_id)->where('nombre', $v->modelo)->value('id'),
            ]);
        });
        DB::table('vehiculos')->whereNull('intervalo_mantenimiento_km')->update(['intervalo_mantenimiento_km' => 5000]);

        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropForeign(['marca_id']);
        });
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->dropColumn(['marca_id', 'modelo']);
        });
        Schema::table('vehiculos', function (Blueprint $table) {
            $table->unsignedBigInteger('modelo_id')->nullable(false)->change();
            $table->unsignedInteger('intervalo_mantenimiento_km')->nullable(false)->default(5000)->change();
        });
    }
};
