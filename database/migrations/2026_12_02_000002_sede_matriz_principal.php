<?php

use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Migración de DATOS: "Matriz — Av. 10 de Agosto N45-120 y Río Palora, Quito" queda como la única sede principal.
 * Si ya existe una sede llamada "Matriz" (sin importar mayúsculas, tildes ni espacios), solo se marca; si no, se crea.
 * No borra ni desactiva ninguna otra sede: las que sobren las elimina el dueño desde Administración › Sedes.
 * En una BD sin fila `empresa` (instalación nueva, tests) no hace nada: la sede principal la crea el seeder.
 */
return new class extends Migration
{
    private const NOMBRE = 'Matriz';

    private const DIRECCION = 'Av. 10 de Agosto N45-120 y Río Palora, Quito';

    public function up(): void
    {
        $empresaId = DB::table('empresa')->value('id');
        if (! $empresaId) {
            return;
        }

        DB::transaction(function () use ($empresaId) {
            $matriz = DB::table('sedes')->get(['id', 'nombre'])
                ->first(fn ($s) => NombreNormalizado::de($s->nombre) === NombreNormalizado::de(self::NOMBRE));

            $id = $matriz?->id ?? DB::table('sedes')->insertGetId([
                'empresa_id' => $empresaId,
                'nombre' => self::NOMBRE,
                'codigo' => $this->codigoLibre(),
                'direccion' => self::DIRECCION,
                'telefono' => DB::table('empresa')->value('telefono'),
                'activa' => true,
                'es_principal' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('sedes')->where('id', '!=', $id)->where('es_principal', true)->update(['es_principal' => false, 'updated_at' => now()]);
            DB::table('sedes')->where('id', $id)->update(['es_principal' => true, 'activa' => true, 'updated_at' => now()]);
            Log::info('Sede principal: '.self::NOMBRE." (id {$id}).".($matriz ? ' Ya existía.' : ' Creada por la migración.'));
        });

        // El query builder no dispara eventos de modelo: se invalida la caché de catálogos a mano.
        Catalogos::olvidar();
    }

    /** Sin vuelta atrás: la sede creada puede tener registros asociados desde entonces. */
    public function down(): void {}

    private function codigoLibre(): string
    {
        $usados = DB::table('sedes')->pluck('codigo')->all();
        $codigo = 'MTZ';
        for ($i = 2; in_array($codigo, $usados, true); $i++) {
            $codigo = 'MTZ'.$i;
        }

        return $codigo;
    }
};
