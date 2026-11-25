<?php

namespace App\Support;

/**
 * Texto en forma de lista con viñetas "- " (Observaciones de la OT). El navegador las pone mientras se escribe
 * (directiva Alpine x-vinetas); el servidor no confía en eso y normaliza al guardar: una línea por punto, sin líneas
 * vacías ni viñetas sueltas, y "- " al inicio de cada una.
 */
final class TextoVinetas
{
    public const VINETA = '- ';

    public static function normalizar(?string $texto): string
    {
        $lineas = preg_split('/\R/u', (string) $texto) ?: [];
        $limpias = [];
        foreach ($lineas as $linea) {
            // Quita la viñeta que tenga (o "•", "*") y los espacios de los extremos.
            $contenido = trim((string) preg_replace('/^\s*(?:[-•*]\s*)+/u', '', $linea));
            if ($contenido !== '') {
                $limpias[] = self::VINETA.$contenido;
            }
        }

        return implode("\n", $limpias);
    }
}
