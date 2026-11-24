<?php

namespace App\Services;

use App\Enums\TipoDescuento;
use App\Models\Empresa;
use App\Support\Dinero;

/**
 * Totales de una OT, con aritmética exacta (App\Support\Dinero: BCMath o centavos; nunca float).
 *  subtotal  = Σ round(cantidad × precio_unitario, 2)
 *  descuento = round(subtotal × % de la orden, 2)        (solo tipo "porcentaje"; "ninguno" y "rol" = 0)
 *  iva       = round((subtotal − descuento) × IVA, 2)    (IVA guardado en la OT o el vigente de empresa)
 *  total     = (subtotal − descuento) + iva
 * Cada monto se redondea a 2 decimales ANTES de sumar.
 */
class CalculadorDescuento
{
    /**
     * @param  iterable<array{cantidad: mixed, precio_unitario: mixed}>  $items
     * @return array{subtotal: string, descuento: string, iva: string, total: string, porcentaje_descuento: string, porcentaje_iva: float}
     */
    public function calcular(
        iterable $items,
        TipoDescuento $tipo = TipoDescuento::Ninguno,
        float|string|null $porcentaje = 0,
        float|string|null $ivaPorcentaje = null,
        bool $incluyeIva = true,
    ): array {
        $porcDesc = self::porcentajeAplicado($tipo, $porcentaje);
        $porcIva = $ivaPorcentaje ?? Empresa::ivaPorcentaje();
        // Sin IVA (interruptor de la OT): iva = 0; porcentaje_iva sigue siendo la tasa guardada, para mostrarla.
        $tasaAplicada = $incluyeIva ? $porcIva : 0;

        $lineas = [];
        foreach ($items as $item) {
            $lineas[] = self::subtotalLinea($item['cantidad'] ?? 0, $item['precio_unitario'] ?? 0);
        }
        $subtotal = Dinero::sumar(...$lineas);

        $descuento = Dinero::porcentaje($subtotal, $porcDesc);
        $base = Dinero::restar($subtotal, $descuento);
        $iva = Dinero::porcentaje($base, $tasaAplicada);
        $total = Dinero::sumar($base, $iva);

        return [
            'subtotal' => $subtotal,
            'descuento' => $descuento,
            'iva' => $iva,
            'total' => $total,
            'porcentaje_descuento' => $porcDesc,
            'porcentaje_iva' => (float) $porcIva,
        ];
    }

    /** % que de verdad se descuenta: el de la orden si es de tipo porcentaje (0–100); si no, 0. */
    public static function porcentajeAplicado(TipoDescuento $tipo, float|string|null $porcentaje): string
    {
        if ($tipo !== TipoDescuento::Porcentaje || ! is_numeric($porcentaje)) {
            return '0.00';
        }

        return Dinero::r(max(0, min(100, (float) $porcentaje)));
    }

    public static function subtotalLinea(mixed $cantidad, mixed $precio): string
    {
        return Dinero::multiplicar(is_numeric($cantidad) ? $cantidad : 0, is_numeric($precio) ? $precio : 0);
    }
}
