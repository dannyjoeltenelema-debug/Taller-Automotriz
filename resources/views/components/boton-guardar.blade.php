{{-- Botón de envío con su propio estado de carga (deshabilitado + texto). Único indicador de carga de un formulario. --}}
@props(['accion' => 'guardar', 'texto' => null, 'cargando' => null, 'tipo' => 'submit'])
<button type="{{ $tipo }}" {{ $attributes->merge(['class' => 'btn btn-primary']) }} wire:loading.attr="disabled" wire:target="{{ $accion }}">
    <span wire:loading.remove wire:target="{{ $accion }}">{{ $texto ?? __('panel.guardar') }}</span>
    <span wire:loading wire:target="{{ $accion }}">{{ $cargando ?? __('panel.guardando') }}</span>
</button>
