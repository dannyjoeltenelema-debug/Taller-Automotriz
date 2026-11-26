<?php

use App\Support\Catalogos;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Datos: el taller trabaja solo con Avianca. Borra DEFINITIVAMENTE (también las eliminadas con soft delete) las demás
 * empresas colaboradoras que no tienen clientes. Las que tienen clientes se conservan y quedan anotadas en el log.
 * Avianca no se crea aquí (la crea 2026_11_24_000001 o el seeder). Idempotente y sin down(): lo borrado no se recrea.
 */
return new class extends Migration
{
    private const CONSERVAR = 'AVIANCA'; // nombre_normalizado

    public function up(): void
    {
        $otras = DB::table('empresas_colaboradoras')->where('nombre_normalizado', '!=', self::CONSERVAR);

        $conClientes = (clone $otras)->whereExists(fn ($q) => $q->from('clientes')->whereColumn('clientes.empresa_colaboradora_id', 'empresas_colaboradoras.id'))
            ->pluck('nombre');
        if ($conClientes->isNotEmpty()) {
            Log::info('Empresas colaboradoras conservadas porque tienen clientes: '.$conClientes->implode(', '));
        }

        (clone $otras)->whereNotExists(fn ($q) => $q->from('clientes')->whereColumn('clientes.empresa_colaboradora_id', 'empresas_colaboradoras.id'))
            ->delete();

        Catalogos::olvidar(); // el borrado por query builder no dispara eventos
    }

    public function down(): void
    {
        // Sin vuelta atrás: las empresas borradas eran datos iniciales sin clientes.
    }
};
