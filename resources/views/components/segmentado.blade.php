{{--
 | Segmentado: grupo de botones tipo pestaña (radio) con un indicador que se desliza (transform). Alpine.data('segmentado').
 |
 |   <x-segmentado modelo="estado_cobro" :opciones="['pendiente' => 'Pendiente', 'pagado' => 'Pagado']" :valor="$estado_cobro" etiqueta="Estado de cobro" />
 |   <x-segmentado modelo="tipo" :live="true" … />   ← va al servidor al cambiar ($wire.set)
 |
 | - modelo: propiedad de Livewire. Por defecto se asigna DIFERIDA ($wire.prop = v, 0 peticiones); con live, $wire.set.
 | - valor:  el valor actual (para el primer pintado del servidor).
 | - Emite "segmentado-cambio" (detail = valor) para que el contenedor reaccione (p. ej. limpiar la forma de cobro).
--}}
@props(['modelo' => null, 'opciones' => [], 'valor' => null, 'etiqueta' => null, 'live' => false, 'tamano' => 'md', 'bloque' => false])
@php
    $claves = array_map('strval', array_keys($opciones));
    $indice = max(0, (int) array_search((string) $valor, $claves, true));
    $n = max(1, count($claves));
@endphp
<div {{ $attributes->merge(['class' => 'segmentado'.($tamano === 'lg' ? ' segmentado-lg' : '').($bloque ? ' segmentado-bloque' : '')]) }}
     role="radiogroup" @if ($etiqueta) aria-label="{{ $etiqueta }}" @endif
     x-data="segmentado({ modelo: @js($modelo), valor: @js((string) $valor), opciones: @js($claves), live: @js((bool) $live) })"
     @if ($modelo) data-segmentado="{{ $modelo }}" @endif>
    <span class="segmentado-indicador" aria-hidden="true" style="width: calc((100% - 6px) / {{ $n }}); transform: translateX({{ $indice * 100 }}%)" :style="estilo"></span>
    @foreach ($opciones as $clave => $texto)
        <button type="button" role="radio" class="segmentado-opcion" wire:key="seg-{{ $modelo }}-{{ $clave }}"
                aria-checked="{{ (string) $clave === (string) $valor ? 'true' : 'false' }}" :aria-checked="actual === @js((string) $clave) ? 'true' : 'false'"
                tabindex="{{ (string) $clave === (string) $valor ? '0' : '-1' }}" :tabindex="actual === @js((string) $clave) ? 0 : -1"
                data-valor="{{ $clave }}" x-on:click="elegir(@js((string) $clave))"
                x-on:keydown.arrow-right.prevent="mover(1)" x-on:keydown.arrow-left.prevent="mover(-1)">{{ $texto }}</button>
    @endforeach
</div>
