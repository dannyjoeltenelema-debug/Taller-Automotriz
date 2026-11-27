{{--
 | Insignia de estado con colores consistentes en todo el sistema (clases .st-* en panel.css):
 | OT (recibido gris · en proceso azul · listo para entrega éxito · entregado azul 900 · cancelado peligro),
 | cobro (pendiente advertencia · pagado éxito) y citas.
 |   <x-estado :estado="$orden->estado" />  ·  <x-estado :estado="$orden->estado_cobro" tipo="cobro" />
--}}
@props(['estado', 'tipo' => 'ot', 'labels' => null])
@php
    $labels ??= match ($tipo) {
        'cobro' => __('ordenes.cobro.estados'),
        default => \App\Models\OrdenTrabajo::ESTADOS,
    };
@endphp
<span {{ $attributes->merge(['class' => 'badge st-'.$estado]) }}>{{ $labels[$estado] ?? ucfirst(str_replace('_', ' ', $estado)) }}</span>
