<?php

use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migración de datos: el catálogo de servicios queda solo con 3 (decisión del dueño: los demás se BORRAN, no se
 * desactivan). Las OT existentes no se rompen: cada línea guarda su copia de descripción, cantidad y precio, y
 * ot_items.servicio_id ya es nullOnDelete (2026_11_20_100017). Igual se pone en null aquí antes de borrar, para no
 * depender de la FK (SQLite sin claves foráneas).
 *
 * Si alguno de los 3 ya existe (sin distinguir mayúsculas ni tildes) se conserva con su precio; si no, se crea con 0.00.
 */
return new class extends Migration
{
    /** nombre → categoría, en el orden de los botones destacados de la OT. */
    public const SERVICIOS = [
        'Cambio de aceite de motor' => 'Mantenimiento preventivo',
        'Lavado exterior' => 'Limpieza y estética',
        'Limpieza interior completa' => 'Limpieza y estética',
    ];

    public function up(): void
    {
        DB::transaction(function () {
            $existentes = DB::table('servicios')->orderBy('id')->get(['id', 'nombre']);
            $conservar = [];
            $orden = 0;
            $ahora = now();

            foreach (self::SERVICIOS as $nombre => $categoria) {
                $orden++;
                $actual = $existentes->first(fn ($s) => NombreNormalizado::de($s->nombre) === NombreNormalizado::de($nombre)
                    && ! in_array($s->id, $conservar, true));
                $datos = ['nombre' => $nombre, 'categoria' => $categoria, 'activo' => true, 'destacado' => true, 'orden' => $orden, 'updated_at' => $ahora];

                if ($actual) {
                    DB::table('servicios')->where('id', $actual->id)->update($datos); // el precio no se toca
                    $conservar[] = $actual->id;
                } else {
                    $conservar[] = DB::table('servicios')->insertGetId($datos + ['precio_referencial' => 0, 'created_at' => $ahora]);
                }
            }

            $borrar = $existentes->pluck('id')->diff($conservar)->values()->all();
            if ($borrar !== []) {
                DB::table('ot_items')->whereIn('servicio_id', $borrar)->update(['servicio_id' => null]);
                DB::table('servicios')->whereIn('id', $borrar)->delete();
            }
        });

        Catalogos::olvidar();
    }

    /** Sin vuelta atrás: los servicios borrados no se recrean. */
    public function down(): void {}
};
