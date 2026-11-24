<?php

namespace App\Enums;

enum TipoCombustible: string
{
    case Gasolina = 'gasolina';
    case Diesel = 'diesel';
    case Hibrido = 'hibrido';
    case Electrico = 'electrico';

    public function etiqueta(): string
    {
        return __('vehiculos.combustibles.'.$this->value);
    }

    /** @return array<string, string> valor => etiqueta (opciones de un selector) */
    public static function opciones(): array
    {
        return array_combine(
            array_column(self::cases(), 'value'),
            array_map(fn (self $c) => $c->etiqueta(), self::cases()),
        );
    }
}
