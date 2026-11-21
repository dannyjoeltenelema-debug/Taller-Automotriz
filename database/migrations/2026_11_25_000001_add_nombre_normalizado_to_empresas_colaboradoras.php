<?php

use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nombre único de empresa colaboradora, sin importar mayúsculas, tildes ni espacios.
 *
 * - Columna `nombre_normalizado` (la llena la aplicación con App\Support\NombreNormalizado::de(),
 *   no es una columna generada: funciona igual en SQLite y MySQL) + índice UNIQUE.
 * - La unicidad INCLUYE las eliminadas (soft delete): un nombre eliminado se restaura, no se recrea.
 *
 * up(): 1) verifica que no haya duplicados (ANTES de cualquier ALTER: en MySQL el DDL no es
 *          transaccional y una migración a medias no se podría reintentar). Si los hay, se detiene
 *          con la lista; no fusiona ni borra nada.
 *       2) agrega la columna nullable, 3) la rellena para todas las filas (también eliminadas),
 *       4) la pone NOT NULL y crea el UNIQUE.
 * down(): elimina el índice y la columna (los nombres no se tocan).
 */
return new class extends Migration
{
    public function up(): void
    {
        $filas = DB::table('empresas_colaboradoras')->orderBy('id')->get(['id', 'nombre', 'deleted_at']);

        $duplicados = $filas->groupBy(fn ($f) => NombreNormalizado::de($f->nombre))->filter(fn ($g) => $g->count() > 1);
        if ($duplicados->isNotEmpty()) {
            $detalle = $duplicados->map(fn ($g, $clave) => "«{$clave}»: ".$g->map(
                fn ($f) => "id {$f->id} \"{$f->nombre}\"".($f->deleted_at ? ' (eliminada)' : '')
            )->implode(', '))->implode('; ');

            throw new RuntimeException(
                'No se puede crear el índice único de empresas colaboradoras: hay nombres duplicados '
                ."(sin importar mayúsculas, tildes ni espacios). {$detalle}. "
                .'Renombra o fusiona a mano esas filas (moviendo sus clientes) y vuelve a correr la migración.'
            );
        }

        if (! Schema::hasColumn('empresas_colaboradoras', 'nombre_normalizado')) {
            Schema::table('empresas_colaboradoras', function (Blueprint $table) {
                $table->string('nombre_normalizado', 150)->nullable()->after('nombre');
            });
        }

        DB::transaction(function () use ($filas) {
            foreach ($filas as $f) {
                DB::table('empresas_colaboradoras')->where('id', $f->id)
                    ->update(['nombre_normalizado' => NombreNormalizado::de($f->nombre)]);
            }
        });

        Schema::table('empresas_colaboradoras', function (Blueprint $table) {
            $table->string('nombre_normalizado', 150)->nullable(false)->change();
            $table->unique('nombre_normalizado');
        });
    }

    public function down(): void
    {
        Schema::table('empresas_colaboradoras', function (Blueprint $table) {
            $table->dropUnique(['nombre_normalizado']);
        });
        Schema::table('empresas_colaboradoras', function (Blueprint $table) {
            $table->dropColumn('nombre_normalizado');
        });
    }
};
