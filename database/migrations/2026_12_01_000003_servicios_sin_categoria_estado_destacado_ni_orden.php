<?php

use App\Services\ServiciosDestacados;
use App\Support\Catalogos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Servicios: una sola tabla sin categoría ni estado; "destacado" se calcula por uso (App\Services\ServiciosDestacados)
 * y "orden" es el número de fila. Antes de quitar `activo` se borran los servicios inactivos: sus líneas de OT quedan
 * con servicio_id = null (como hace la FK nullOnDelete) y conservan descripción, cantidad y precio.
 */
return new class extends Migration
{
    private const INDICE = 'servicios_activo_categoria_orden_idx';

    public function up(): void
    {
        if (Schema::hasColumn('servicios', 'activo')) {
            $inactivos = DB::table('servicios')->where('activo', false)->pluck('id');
            if ($inactivos->isNotEmpty()) {
                DB::table('ot_items')->whereIn('servicio_id', $inactivos)->update(['servicio_id' => null]);
                DB::table('servicios')->whereIn('id', $inactivos)->delete();
            }
        }

        if (Schema::hasIndex('servicios', self::INDICE)) {
            Schema::table('servicios', fn (Blueprint $t) => $t->dropIndex(self::INDICE));
        }
        $columnas = array_values(array_filter(['categoria', 'activo', 'destacado', 'orden'], fn ($c) => Schema::hasColumn('servicios', $c)));
        if ($columnas) {
            Schema::table('servicios', fn (Blueprint $t) => $t->dropColumn($columnas));
        }

        Catalogos::olvidar();
        ServiciosDestacados::olvidar();
    }

    /** Vuelve a poner las columnas (todos activos, sin destacar, sin categoría); los servicios borrados no vuelven. */
    public function down(): void
    {
        Schema::table('servicios', function (Blueprint $t) {
            $t->string('categoria', 60)->nullable()->after('descripcion');
            $t->boolean('activo')->default(true)->after('precio_referencial');
            $t->boolean('destacado')->default(false)->after('activo');
            $t->unsignedSmallInteger('orden')->default(0)->after('destacado');
            $t->index(['activo', 'categoria', 'orden'], self::INDICE);
        });
        Catalogos::olvidar();
    }
};
