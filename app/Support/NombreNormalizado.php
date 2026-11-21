<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Normalización de nombres para comparar sin importar mayúsculas, tildes ni espacios.
 * Único lugar con esta lógica (empresas colaboradoras: columna nombre_normalizado + UNIQUE).
 * Funciones puras: las usan el modelo, la validación y las migraciones.
 */
final class NombreNormalizado
{
    /** Lo que se guarda en `nombre`: trim y espacios internos colapsados a uno. "  Colegio   Fernández " → "Colegio Fernández" */
    public static function limpio(?string $nombre): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $nombre));
    }

    /** Clave de comparación: limpio → sin tildes → mayúsculas. "  Colegio   Fernández Madrid " → "COLEGIO FERNANDEZ MADRID" */
    public static function de(?string $nombre): string
    {
        return mb_strtoupper(self::limpio(Str::ascii(self::limpio($nombre))));
    }
}
