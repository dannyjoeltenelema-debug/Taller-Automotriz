{{-- Botón de envío con su propio estado de carga (spinner + deshabilitado + "Guardando…"). Único indicador de carga de un formulario. --}}
@props(['accion' => 'guardar', 'texto' => null, 'cargando' => null, 'tipo' => 'submit', 'variante' => 'primario'])
<button type="{{ $tipo }}" {{ $attributes->merge(['class' => 'btn btn-'.$variante]) }} wire:loading.attr="disabled" wire:target="{{ $accion }}">
    <span class="spinner" wire:loading wire:target="{{ $accion }}" aria-hidden="true"></span>
    <span wire:loading.remove wire:target="{{ $accion }}">{{ $texto ?? __('panel.guardar') }}</span>
    <span wire:loading wire:target="{{ $accion }}">{{ $cargando ?? __('panel.guardando') }}</span>
</button>
