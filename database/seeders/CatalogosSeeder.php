<?php

namespace Database\Seeders;

use App\Models\Marca;
use App\Models\Servicio;
use Illuminate\Database\Seeder;

/**
 * Marcas (para el autocompletado) y catálogo de servicios: solo 3 (todos son botones en la OT; destacado = por uso).
 * Los precios arrancan en 0.00: el administrador los completa en Catálogos. El checklist de recepción arranca vacío
 * (lo construyen los usuarios desde la OT). Sobre una BD existente, los mismos datos los deja la migración
 * 2026_11_29_000002_reduce_catalogo_servicios.
 */
class CatalogosSeeder extends Seeder
{
    private const MARCAS = ['Chevrolet', 'Kia', 'Toyota', 'Hyundai', 'Suzuki', 'Nissan', 'Mazda', 'Great Wall', 'Renault'];

    /** Servicios de fábrica (precio en 0.00: lo completa el administrador). Destacado se calcula por uso. */
    private const SERVICIOS = ['Cambio de aceite de motor', 'Lavado exterior', 'Limpieza interior completa'];

    public function run(): void
    {
        foreach (self::MARCAS as $marca) {
            Marca::firstOrCreate(['nombre' => $marca]);
        }

        foreach (self::SERVICIOS as $nombre) {
            Servicio::firstOrCreate(['nombre' => $nombre], ['precio_referencial' => 0]);
        }
    }
}
