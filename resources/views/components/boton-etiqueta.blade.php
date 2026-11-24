@props(['vehiculo' => null, 'texto' => null])
<button type="button" x-data x-on:click="$dispatch('etiqueta-qr', { url: $el.dataset.url })" data-url="{{ $vehiculo ? route('vehiculos.etiqueta', $vehiculo) : '' }}"
    @if (! $vehiculo) disabled title="{{ __('vehiculos.etiqueta.seleccione') }}" @endif {{ $attributes->merge(['class' => 'btn']) }}>{{ $texto ?? __('vehiculos.etiqueta.boton') }}</button>
