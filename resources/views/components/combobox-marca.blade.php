{{--
 | Combobox de marca (Alpine comboMarca, resources/js/app.js): un solo campo con autocompletado en línea y lista filtrada
 | en el navegador. La primera opción agrega una marca nueva; se crea en el servidor al guardar (Marca::resolver).
--}}
@props(['model', 'marcas' => collect()])
@php($idLista = 'lista-'.str_replace('.', '-', $model))
<div class="combo" wire:ignore x-data="comboMarca({ marcas: @js(collect($marcas)->values()), modelo: @js($model), textos: @js(__('vehiculos.marca')) })" x-on:click.outside="cerrar()">
    <input type="text" class="inp combo-campo" x-ref="campo" role="combobox" aria-autocomplete="both" aria-controls="{{ $idLista }}" x-bind:aria-expanded="abierto ? 'true' : 'false'"
           autocomplete="off" spellcheck="false" maxlength="60" placeholder="{{ __('vehiculos.marca.placeholder') }}"
           x-on:focus="abrir()" x-on:click="abrir()" x-on:input="alEscribir($event)" x-on:keydown="alTecla($event)" x-on:blur="alSalir()">
    <svg class="combo-flecha" viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 4.5l4 4 4-4" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
    <ul class="combo-lista" id="{{ $idLista }}" role="listbox" tabindex="-1" x-show="abierto" x-cloak x-ref="lista">
        <template x-for="(op, i) in opciones" x-bind:key="op.clave">
            <li role="option" class="combo-op" x-bind:class="{ 'combo-op-activa': i === activo, 'combo-op-nueva': op.nueva }" x-bind:aria-selected="i === activo ? 'true' : 'false'"
                x-on:mousedown.prevent="elegir(op)" x-text="op.texto"></li>
        </template>
    </ul>
</div>
