<?php

namespace App\Enums;

/** Descuento de una OT. Solo aplica si el cliente pertenece a una empresa colaboradora. */
enum TipoDescuento: string
{
    case Ninguno = 'ninguno';
    /** La persona trabaja en la empresa colaboradora: se deja constancia, no descuenta nada. */
    case Rol = 'rol';
    /** Porcentaje sobre el subtotal, antes de IVA. */
    case Porcentaje = 'porcentaje';

    public function etiqueta(): string
    {
        return __('ordenes.descuento.tipos.'.$this->value);
    }
}
