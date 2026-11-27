{{--
 | Botón único del sistema (estilos en panel.css, movimiento en movimiento.css).
 |
 |   <x-boton variante="acento" href="{{ route('ordenes.create') }}" icono="mas">Nueva Orden de Trabajo</x-boton>
 |   <x-boton variante="primario" tipo="submit" accion="guardar">Guardar</x-boton>
 |   <x-boton variante="icono" icono="cerrar" etiqueta="Quitar" />
 |
 | - variante: primario · acento (acción principal de la pantalla, texto grafito) · secundario · peligro · fantasma · icono
 | - tamano:   sm · md · lg
 | - href:     lo dibuja como enlace (con wire:navigate salvo navegar=false, p. ej. un PDF en otra pestaña)
 | - accion:   acción de Livewire: mientras corre, spinner + deshabilitado; el texto se conserva
 | - etiqueta: texto accesible y tooltip (obligatorio en variante icono)
--}}
@props(['variante' => 'secundario', 'tamano' => 'md', 'href' => null, 'icono' => null, 'accion' => null, 'tipo' => 'button', 'etiqueta' => null, 'navegar' => true, 'bloque' => false])
@php
    $clases = 'btn '.($variante === 'icono' ? 'btn-icono' : 'btn-'.$variante)
        .($tamano !== 'md' ? ' btn-'.$tamano : '')
        .($bloque ? ' btn-bloque' : '');
    $tamanoIcono = $tamano === 'sm' ? 14 : ($tamano === 'lg' ? 18 : 16);
@endphp
@if ($href)
    <a href="{{ $href }}" @if ($navegar) wire:navigate @endif {{ $attributes->merge(['class' => $clases]) }}
       @if ($etiqueta) aria-label="{{ $etiqueta }}" title="{{ $etiqueta }}" @endif>
        @if ($icono)<x-icono :nombre="$icono" :tamano="$tamanoIcono" />@endif{{ $slot }}
    </a>
@else
    <button type="{{ $tipo }}" {{ $attributes->merge(['class' => $clases]) }}
        @if ($etiqueta) aria-label="{{ $etiqueta }}" title="{{ $etiqueta }}" @endif
        @if ($accion) wire:loading.attr="disabled" wire:target="{{ $accion }}" @endif>
        @if ($accion)<span class="spinner" wire:loading wire:target="{{ $accion }}" aria-hidden="true"></span>@endif
        @if ($icono && $accion)<span class="inline-flex" wire:loading.remove wire:target="{{ $accion }}"><x-icono :nombre="$icono" :tamano="$tamanoIcono" /></span>@elseif ($icono)<x-icono :nombre="$icono" :tamano="$tamanoIcono" />@endif{{ $slot }}
    </button>
@endif
