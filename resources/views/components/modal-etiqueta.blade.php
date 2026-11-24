{{--
 | Vista previa e impresión de la etiqueta QR (una sola vez por página, en el layout del panel). La vista previa es la
 | misma página que se imprime, dentro de un iframe: lo que se ve es exactamente lo que sale.
 | Se abre con:  $dispatch('etiqueta-qr', { url: route('vehiculos.etiqueta', …) })   (ver <x-boton-etiqueta>)
--}}
<x-modal evento="etiqueta-qr" tamano="sm" :fuera="true" :titulo="__('vehiculos.etiqueta.titulo')">
    <iframe x-ref="marco" class="etiqueta-marco" title="{{ __('vehiculos.etiqueta.titulo') }}" x-bind:src="abierto && datos.url ? datos.url + '?embebida=1' : 'about:blank'" x-on:load="datos.lista = abierto && !! datos.url; if (datos.lista) $el.style.height = $el.contentDocument.documentElement.scrollHeight + 'px'"></iframe>
    <x-slot:pie>
        <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cerrar') }}</button>
        <button type="button" class="btn btn-primary" x-on:click="$refs.marco.contentWindow.focus(); $refs.marco.contentWindow.print()" x-bind:disabled="! datos.lista">{{ __('vehiculos.etiqueta.imprimir') }}</button>
    </x-slot:pie>
</x-modal>
