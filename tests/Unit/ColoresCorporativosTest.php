<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Colores corporativos: el @theme de app.css es la única fuente de los hex. config/taller.php → colores (para dompdf
 * y la etiqueta imprimible) debe repetirlos tal cual, y en resources/ no queda la paleta anterior.
 */
class ColoresCorporativosTest extends TestCase
{
    private const PALETA_ANTERIOR = ['#1E40AF', '#1E3A8A', '#1F2937', '#D1D5DB', '#F4F5F7', '#EEF2FB', '#FAFAFB', '#E5E7EB', '#F3F4F6', '#991B1B', '#92400E'];

    private function theme(): array
    {
        $css = file_get_contents(__DIR__.'/../../resources/css/app.css');
        preg_match_all('/--color-([\w-]+):\s*(#[0-9A-Fa-f]{6})\s*;/', $css, $m);

        return array_change_key_case(array_combine($m[1], array_map('strtoupper', $m[2])));
    }

    public function test_los_tokens_pedidos_existen_con_su_valor(): void
    {
        $t = $this->theme();
        $esperado = [
            'azul-900' => '#071E3D', 'azul-800' => '#0B2D5B', 'azul-700' => '#123E7A', 'azul-600' => '#1A4F96', 'azul-100' => '#E3EAF4', 'azul-50' => '#F1F5FA',
            'amarillo-600' => '#D99F00', 'amarillo-500' => '#F4B400', 'amarillo-100' => '#FDF1CC', 'amarillo-50' => '#FFF9E6',
            'gris-700' => '#4B5259', 'gris-500' => '#6B7280', 'gris-400' => '#9FA6AD', 'gris-200' => '#D9DDE1', 'gris-100' => '#EEF0F2', 'gris-50' => '#F6F7F8',
            'grafito' => '#17191D', 'blanco' => '#FFFFFF',
            'exito' => '#15803D', 'exito-suave' => '#DCFCE7', 'peligro' => '#B91C1C', 'peligro-suave' => '#FEE2E2', 'advertencia' => '#B45309', 'advertencia-suave' => '#FEF3C7',
        ];
        foreach ($esperado as $token => $hex) {
            $this->assertSame($hex, $t[$token] ?? null, "token --color-{$token}");
        }
    }

    public function test_config_repite_los_hex_del_theme(): void
    {
        $config = require __DIR__.'/../../config/taller.php';
        $t = $this->theme();
        $equivalencias = ['azul' => 'azul-800', 'azul_100' => 'azul-100', 'amarillo' => 'amarillo-500', 'grafito' => 'grafito',
            'gris_700' => 'gris-700', 'gris_200' => 'gris-200', 'gris_50' => 'gris-50', 'blanco' => 'blanco', 'peligro' => 'peligro', 'advertencia' => 'advertencia'];
        foreach ($config['colores'] as $clave => $hex) {
            $this->assertArrayHasKey($clave, $equivalencias, "color de config sin token: {$clave}");
            $this->assertSame($t[$equivalencias[$clave]], strtoupper($hex), "config taller.colores.{$clave}");
        }
    }

    public function test_no_quedan_colores_de_la_paleta_anterior_ni_hex_sueltos_en_las_vistas(): void
    {
        $raiz = __DIR__.'/../../resources';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz)) as $archivo) {
            if (! $archivo->isFile() || ! preg_match('/\.(php|css|js)$/', $archivo->getFilename())) {
                continue;
            }
            $contenido = file_get_contents($archivo->getPathname());
            foreach (self::PALETA_ANTERIOR as $hex) {
                $this->assertStringNotContainsStringIgnoringCase($hex, $contenido, $archivo->getFilename().": color de la paleta anterior {$hex}");
            }
            if (str_ends_with($archivo->getFilename(), '.blade.php') || $archivo->getFilename() === 'panel.css') {
                $this->assertDoesNotMatchRegularExpression('/#[0-9A-Fa-f]{6}\b/', $contenido, $archivo->getFilename().': hex suelto (usar los tokens)');
            }
        }
    }
}
