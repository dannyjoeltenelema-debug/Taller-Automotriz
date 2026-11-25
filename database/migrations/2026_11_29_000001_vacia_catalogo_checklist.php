<?php

use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migración de datos: el checklist de recepción arranca vacío y lo construyen los usuarios desde la OT.
 * Borra los 8 ítems que sembraba la versión anterior (por nombre normalizado: los que agregaron los usuarios se
 * conservan). Las OT guardan su checklist en JSON por nombre, sin FK, así que las observaciones y el checklist de las
 * órdenes existentes no cambian.
 */
return new class extends Migration
{
    public const PRECARGADOS = [
        'Luces delanteras y posteriores',
        'Plumas limpiaparabrisas',
        'Llanta de emergencia',
        'Gata y llave de ruedas',
        'Radio / pantalla',
        'Golpes o rayones visibles',
        'Documentos (matrícula)',
        'Tapacubos completos',
    ];

    public function up(): void
    {
        DB::table('checklist_items')
            ->whereIn('nombre_normalizado', array_map(NombreNormalizado::de(...), self::PRECARGADOS))
            ->delete();

        Catalogos::olvidar();
    }

    /** Sin vuelta atrás: los ítems borrados no se recrean (el catálogo es de los usuarios). */
    public function down(): void {}
};
