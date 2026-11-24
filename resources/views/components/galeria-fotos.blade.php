{{--
 | Galería de fotos guardadas: miniaturas con carga diferida y visor (anterior/siguiente). Los archivos son privados:
 | se sirven por la ruta vehiculos.fotos.show. $eliminar = acción de Livewire que recibe el id (opcional).
--}}
@props(['vehiculo', 'fotos', 'eliminar' => null])
@php($urls = $fotos->map(fn ($f) => route('vehiculos.fotos.show', [$vehiculo, $f]))->values())
@if ($fotos->isEmpty())
    <div class="muted text-[12.5px]">{{ __('vehiculos.fotos.sin_fotos') }}</div>
@else
    <div class="fotos-rejilla">
        @foreach ($fotos as $f)
            <div class="foto-mini" wire:key="foto-{{ $f->id }}">
                <button type="button" class="foto-abrir" x-data x-on:click="$dispatch('visor-fotos', { urls: @js($urls), i: {{ $loop->index }} })" aria-label="{{ __('vehiculos.fotos.ver') }} {{ $loop->iteration }}">
                    <img src="{{ route('vehiculos.fotos.show', [$vehiculo, $f, 'miniatura']) }}" alt="" loading="lazy" width="120" height="90">
                </button>
                @if ($eliminar)
                    <button type="button" class="foto-quitar" wire:click="{{ $eliminar }}({{ $f->id }})" wire:confirm="{{ __('vehiculos.fotos.confirmar_eliminar') }}" title="{{ __('vehiculos.fotos.eliminar') }}" aria-label="{{ __('vehiculos.fotos.eliminar') }}">
                        <svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
                    </button>
                @endif
            </div>
        @endforeach
    </div>
@endif
@once
    <x-modal evento="visor-fotos" tamano="xl" :fuera="true" :titulo="__('vehiculos.fotos.titulo')">
        <div class="visor-fotos" x-on:keydown.arrow-left.window="abierto && datos.i > 0 && datos.i--" x-on:keydown.arrow-right.window="abierto && datos.i < datos.urls.length - 1 && datos.i++">
            <img x-bind:src="abierto && datos.urls ? datos.urls[datos.i] : ''" alt="" x-show="datos.urls">
        </div>
        <x-slot:pie>
            <span class="muted text-[12px] mr-auto" x-text="datos.urls ? `${datos.i + 1} / ${datos.urls.length}` : ''"></span>
            <button type="button" class="btn" x-on:click="datos.i--" x-bind:disabled="! datos.urls || datos.i <= 0">{{ __('vehiculos.fotos.anterior') }}</button>
            <button type="button" class="btn" x-on:click="datos.i++" x-bind:disabled="! datos.urls || datos.i >= datos.urls.length - 1">{{ __('vehiculos.fotos.siguiente') }}</button>
        </x-slot:pie>
    </x-modal>
@endonce
