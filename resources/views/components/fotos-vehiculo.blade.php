{{--
 | Fotos por subir (Alpine fotosVehiculo): cámara/archivo, Ctrl+V y arrastrar. Se comprimen en el navegador y se suben
 | a la propiedad "fotos" del componente (trait ManejaFotos).
 | compacto: una fila de 40px (botón + miniaturas con scroll horizontal) y la ayuda en una línea, para una grilla
 |           alineada (registro rápido de la OT). Mismo comportamiento; solo cambia la disposición.
--}}
@props(['existentes' => 0, 'compacto' => false])
@php
    $max = (int) config('taller.fotos_max_por_vehiculo');
    // Misma configuración para las dos disposiciones (solo la usa la compacta; la normal la escribe abajo como siempre).
    $config = 'fotosVehiculo('.\Illuminate\Support\Js::from([
        'max' => $max, 'existentes' => (int) $existentes, 'lado' => (int) config('taller.fotos.lado_max_px'),
        'calidad' => (int) config('taller.fotos.calidad') / 100,
        'textos' => ['lleno' => __('vehiculos.fotos.lleno', ['max' => $max]), 'no_imagen' => __('vehiculos.fotos.no_imagen'), 'error' => __('vehiculos.fotos.error_subida')],
    ]).')';
@endphp
@if ($compacto)
<div class="min-w-0">
    <div wire:ignore x-data="{{ $config }}"
         x-on:fotos-limpiar.window="limpiar()" x-on:fotos-existentes.window="existentes = $event.detail.total ?? existentes">
        <div class="fotos-compacta" x-on:dragover.prevent="arrastrando = true" x-on:dragleave.self="arrastrando = false" x-on:drop.prevent="alSoltar($event)" x-bind:class="arrastrando && 'fotos-zona-activa'">
            <button type="button" class="btn" x-on:click="$refs.archivo.click()" x-bind:disabled="libres <= 0">{{ __('vehiculos.fotos.agregar') }}</button>
            <input type="file" class="hidden" accept="image/*" capture="environment" multiple x-ref="archivo" x-on:change="agregar($event.target.files); $event.target.value = ''" tabindex="-1" aria-hidden="true">
            <div class="fotos-compacta-tira">
                <template x-for="f in lista" x-bind:key="f.id">
                    <div class="foto-mini" x-bind:class="f.estado === 'error' && 'foto-mini-error'" x-bind:title="f.estado === 'error' ? textos.error : ''">
                        <img x-bind:src="f.url" alt="">
                        <div class="foto-progreso" x-show="f.estado === 'subiendo'"><span x-bind:style="`transform: scaleX(${f.progreso / 100})`"></span></div>
                        <button type="button" class="foto-quitar" x-on:click="quitar(f)" title="{{ __('vehiculos.fotos.quitar') }}" aria-label="{{ __('vehiculos.fotos.quitar') }}">
                            <svg viewBox="0 0 12 12" width="8" height="8" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
                        </button>
                    </div>
                </template>
            </div>
        </div>
        <div class="err truncate" x-show="aviso" x-cloak x-text="aviso" role="alert"></div>
        <div class="muted text-[11.5px] mt-[2px] truncate" x-show="! aviso" title="{{ __('vehiculos.fotos.ayuda', ['max' => $max]) }}">{{ __('vehiculos.fotos.ayuda', ['max' => $max]) }}</div>
    </div>
    @foreach (collect($errors->get('fotos'))->merge(collect($errors->get('fotos.*'))->flatten())->unique() as $mensaje)
        <div class="err" wire:key="foto-err-{{ $loop->index }}">{{ $mensaje }}</div>
    @endforeach
</div>
@else
<div>
    <div class="fotos-zona" wire:ignore
         x-data="fotosVehiculo({
            max: {{ $max }}, existentes: {{ (int) $existentes }}, lado: {{ (int) config('taller.fotos.lado_max_px') }}, calidad: {{ (int) config('taller.fotos.calidad') / 100 }},
            textos: @js(['lleno' => __('vehiculos.fotos.lleno', ['max' => $max]), 'no_imagen' => __('vehiculos.fotos.no_imagen'), 'error' => __('vehiculos.fotos.error_subida')]),
         })"
         x-on:fotos-limpiar.window="limpiar()" x-on:fotos-existentes.window="existentes = $event.detail.total ?? existentes"
         x-on:dragover.prevent="arrastrando = true" x-on:dragleave.self="arrastrando = false" x-on:drop.prevent="alSoltar($event)" x-bind:class="arrastrando && 'fotos-zona-activa'">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn" x-on:click="$refs.archivo.click()" x-bind:disabled="libres <= 0">{{ __('vehiculos.fotos.agregar') }}</button>
            <span class="muted text-[12px]">{{ __('vehiculos.fotos.ayuda', ['max' => $max]) }}</span>
            <input type="file" class="hidden" accept="image/*" capture="environment" multiple x-ref="archivo" x-on:change="agregar($event.target.files); $event.target.value = ''" tabindex="-1" aria-hidden="true">
        </div>
        <div class="fotos-rejilla" x-show="lista.length" x-cloak>
            <template x-for="f in lista" x-bind:key="f.id">
                <div class="foto-mini" x-bind:class="f.estado === 'error' && 'foto-mini-error'">
                    <img x-bind:src="f.url" alt="">
                    <div class="foto-progreso" x-show="f.estado === 'subiendo'"><span x-bind:style="`transform: scaleX(${f.progreso / 100})`"></span></div>
                    <div class="foto-aviso" x-show="f.estado === 'error'" x-text="textos.error"></div>
                    <button type="button" class="foto-quitar" x-on:click="quitar(f)" title="{{ __('vehiculos.fotos.quitar') }}" aria-label="{{ __('vehiculos.fotos.quitar') }}">
                        <svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
                    </button>
                </div>
            </template>
        </div>
        <div class="err" x-show="aviso" x-cloak x-text="aviso" role="alert"></div>
    </div>
    @foreach (collect($errors->get('fotos'))->merge(collect($errors->get('fotos.*'))->flatten())->unique() as $mensaje)
        <div class="err" wire:key="foto-err-{{ $loop->index }}">{{ $mensaje }}</div>
    @endforeach
</div>
@endif
