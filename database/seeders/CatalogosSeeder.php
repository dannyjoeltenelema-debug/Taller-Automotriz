<?php

namespace Database\Seeders;

use App\Models\Marca;
use App\Models\Servicio;
use Illuminate\Database\Seeder;

/**
 * Marcas (para el autocompletado) y catálogo de servicios unificado por categorías.
 * Los precios arrancan en 0.00: el administrador los completa en Catálogos. El checklist de recepción arranca vacío
 * (lo construyen los usuarios desde la OT).
 */
class CatalogosSeeder extends Seeder
{
    private const MARCAS = ['Chevrolet', 'Kia', 'Toyota', 'Hyundai', 'Suzuki', 'Nissan', 'Mazda', 'Great Wall', 'Renault'];

    /** Botones fijos de la OT, en este orden. */
    private const DESTACADOS = [
        'Cambio de aceite de motor',
        'Lavado exterior',
        'Limpieza interior completa',
        'Inspección general de seguridad con informe',
    ];

    /** Categoría → [nombre, descripción]. */
    private const SERVICIOS = [
        'Limpieza y estética' => [
            ['Lavado exterior', null],
            ['Limpieza interior completa', 'Aspirado, tablero y paneles'],
            ['Limpieza de tapicería y alfombras', null],
            ['Desinfección de interiores', null],
            ['Pulido y encerado de carrocería', null],
            ['Limpieza de motor', 'Según procedimiento y tipo de vehículo'],
        ],
        'Mantenimiento preventivo' => [
            ['Cambio de aceite de motor', null],
            ['Cambio de filtro de aceite', null],
            ['Cambio de filtro de aire', null],
            ['Cambio de filtro de combustible', null],
            ['Revisión y reposición de fluidos', 'Incluye refrigerante'],
            ['Revisión y mantenimiento de batería', null],
            ['Inspección de correas y mangueras', null],
        ],
        'Seguridad vehicular' => [
            ['Inspección general de seguridad con informe', 'Inspección visual de componentes, elementos de seguridad, observaciones y recomendaciones'],
            ['Inspección del sistema de frenos', null],
            ['Revisión de neumáticos y presión', 'Incluye inflado'],
            ['Inspección de suspensión', null],
            ['Revisión de luces y sistema eléctrico básico', 'Incluye señalización'],
            ['Cambio de focos y elementos de iluminación', null],
            ['Revisión y cambio de plumillas limpiaparabrisas', null],
            ['Revisión de accesorios vehiculares', null],
        ],
        self::FUTURA => [
            ['Mecánica general', null],
            ['Reparación de motores', null],
            ['Sistema de frenos especializado', null],
            ['Suspensión y dirección', null],
            ['Electricidad automotriz', null],
            ['Diagnóstico electrónico', null],
            ['Alineación y balanceo', null],
            ['Reparación de sistemas de transmisión', null],
            ['Reparaciones especializadas', null],
        ],
    ];

    /** Se siembra inactiva: no aparece en la OT hasta que el administrador la active. */
    private const FUTURA = 'Futura implementación';

    public function run(): void
    {
        foreach (self::MARCAS as $marca) {
            Marca::firstOrCreate(['nombre' => $marca]);
        }

        $orden = 0;
        foreach (self::SERVICIOS as $categoria => $servicios) {
            foreach ($servicios as [$nombre, $descripcion]) {
                $destacado = array_search($nombre, self::DESTACADOS, true);
                Servicio::create([
                    'nombre' => $nombre,
                    'descripcion' => $descripcion,
                    'categoria' => $categoria,
                    'precio_referencial' => 0,
                    'activo' => $categoria !== self::FUTURA,
                    'destacado' => $destacado !== false,
                    // Los destacados van primero, en el orden pedido; el resto conserva el de la lista.
                    'orden' => $destacado !== false ? $destacado + 1 : 10 + ++$orden,
                ]);
            }
        }
    }
}
