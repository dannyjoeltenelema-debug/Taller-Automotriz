<?php

use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist de recepción alimentado por los usuarios: el nombre es único sin distinguir mayúsculas, tildes ni espacios
 * (columna nombre_normalizado + UNIQUE, igual que empresas_colaboradoras). Si había repetidos se queda el más antiguo:
 * las OT guardan su checklist por nombre, no por id, así que no se pierde nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->string('nombre_normalizado', 100)->nullable()->after('nombre');
        });

        $vistos = [];
        foreach (DB::table('checklist_items')->orderBy('id')->get(['id', 'nombre']) as $item) {
            $clave = NombreNormalizado::de($item->nombre);
            if (isset($vistos[$clave])) {
                DB::table('checklist_items')->where('id', $item->id)->delete();

                continue;
            }
            $vistos[$clave] = true;
            DB::table('checklist_items')->where('id', $item->id)->update(['nombre_normalizado' => $clave]);
        }

        Schema::table('checklist_items', function (Blueprint $table) {
            $table->string('nombre_normalizado', 100)->nullable(false)->change();
            $table->unique('nombre_normalizado');
        });
    }

    public function down(): void
    {
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->dropUnique(['nombre_normalizado']);
        });
        Schema::table('checklist_items', function (Blueprint $table) {
            $table->dropColumn('nombre_normalizado');
        });
    }
};
