<?php

namespace Database\Seeders;

use App\Models\Marca;
use App\Models\Servicio;
use Illuminate\Database\Seeder;

/**
 * Marcas (para el autocompletado) y catálogo de servicios: solo 3, los tres destacados (botones fijos de la OT).
 * Los precios arrancan en 0.00: el administrador los completa en Catálogos. El checklist de recepción arranca vacío
 * (lo construyen los usuarios desde la OT). Sobre una BD existente, los mismos datos los deja la migración
 * 2026_11_29_000002_reduce_catalogo_servicios.
 */
class CatalogosSeeder extends Seeder
{
    private const MARCAS = ['Chevrolet', 'Kia', 'Toyota', 'Hyundai', 'Suzuki', 'Nissan', 'Mazda', 'Great Wall', 'Renault'];

    /** Nombre → categoría, en el orden de los botones destacados de la OT. */
    private const SERVICIOS = [
        'Cambio de aceite de motor' => 'Mantenimiento preventivo',
        'Lavado exterior' => 'Limpieza y estética',
        'Limpieza interior completa' => 'Limpieza y estética',
    ];

    public function run(): void
    {
        foreach (self::MARCAS as $marca) {
            Marca::firstOrCreate(['nombre' => $marca]);
        }

        $orden = 0;
        foreach (self::SERVICIOS as $nombre => $categoria) {
            Servicio::firstOrCreate(['nombre' => $nombre], [
                'categoria' => $categoria,
                'precio_referencial' => 0,
                'activo' => true,
                'destacado' => true,
                'orden' => ++$orden,
            ]);
        }
    }
}
