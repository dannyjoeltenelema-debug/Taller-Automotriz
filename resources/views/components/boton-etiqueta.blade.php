{{-- Abre la vista previa de la etiqueta QR del vehículo (modal global). Con icono=true es un botón de ícono de 32 px con tooltip. --}}
@props(['vehiculo' => null, 'texto' => null, 'icono' => false])
@php($texto ??= __('vehiculos.etiqueta.boton'))
@if ($icono)
    <button type="button" x-data x-on:click="$dispatch('etiqueta-qr', { url: $el.dataset.url })" data-url="{{ $vehiculo ? route('vehiculos.etiqueta', $vehiculo) : '' }}"
        aria-label="{{ $vehiculo ? $texto : __('vehiculos.etiqueta.seleccione') }}" title="{{ $vehiculo ? $texto : __('vehiculos.etiqueta.seleccione') }}"
        @disabled(! $vehiculo) {{ $attributes->merge(['class' => 'btn btn-icono']) }}><x-icono nombre="qr" :tamano="16" /></button>
@else
    <button type="button" x-data x-on:click="$dispatch('etiqueta-qr', { url: $el.dataset.url })" data-url="{{ $vehiculo ? route('vehiculos.etiqueta', $vehiculo) : '' }}"
        @if (! $vehiculo) disabled title="{{ __('vehiculos.etiqueta.seleccione') }}" @endif {{ $attributes->merge(['class' => 'btn']) }}>{{ $texto }}</button>
@endif
