{{--
 | Modal único del panel (comportamiento en Alpine.data('modal'), resources/js/app.js; estilos en panel.css).
 |
 |   <x-modal model="modal" titulo="Nuevo cliente" tamano="lg" submit="guardar"> … <x-slot:pie>…</x-slot:pie> </x-modal>
 |
 | - model:  propiedad de Livewire que lo abre (bool o id: cualquier valor "verdadero"). Cerrar la pone en false/null
 |           en el navegador (diferido, 0 peticiones).
 | - evento: alternativa sin Livewire: evento de ventana que lo abre (el detalle queda en "datos").
 | - cerrar: acción de Livewire que se llama al cerrar, cuando el servidor tiene algo que hacer.
 | - submit: el cuerpo es un <form> con esa acción. Un clic fuera no lo cierra (no se pierden datos).
 | - fuera:  permite cerrar con un clic fuera (solo para modales sin datos que perder).
 |
 | Se teletransporta a <body>: así cubre toda la ventana aunque algún contenedor tenga transform/opacity/z-index.
 | Se muestra con x-show: el DOM no se destruye ni se recrea en cada respuesta de Livewire.
--}}
@props(['model' => null, 'evento' => null, 'titulo' => null, 'tamano' => 'md', 'submit' => null, 'cerrar' => null, 'fuera' => false, 'cabecera' => null, 'pie' => null])
@php($id = 'modal-'.($model ?? $evento))
<div x-data="modal({ modelo: @js($model), evento: @js($evento), accionCerrar: @js($cerrar), envio: @js($submit), fuera: @js((bool) $fuera) })" {{ $attributes->only(['wire:key', 'x-on:cerrar-modal.window']) }}>
    <template x-teleport="body">
        <div class="modal-fondo no-print" x-show="abierto" x-cloak
             x-transition:enter="anim-modal" x-transition:enter-start="anim-oculto" x-transition:enter-end="anim-visible"
             x-transition:leave="anim-modal" x-transition:leave-start="anim-visible" x-transition:leave-end="anim-oculto"
             x-on:keydown.escape.window="alEscape($event)" x-on:mousedown.self="alFondo()">
            <{{ $submit ? 'form' : 'div' }} class="modal-caja modal-{{ $tamano }}" x-ref="caja" role="dialog" aria-modal="true" aria-label="{{ $titulo }}" tabindex="-1"
                @if ($submit) wire:submit="{{ $submit }}" novalidate @endif x-on:keydown.tab="atraparFoco($event)"
                {{ $attributes->except(['wire:key', 'x-on:cerrar-modal.window']) }}>
                <header class="modal-cab">
                    <span class="min-w-0">{{ $cabecera ?? $titulo }}</span>
                    <button type="button" class="modal-x" x-on:click="cerrar()" aria-label="Cerrar">
                        <svg viewBox="0 0 12 12" width="12" height="12" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
                    </button>
                </header>
                <div class="modal-cuerpo" x-ref="cuerpo">{{ $slot }}</div>
                @if ($pie)
                    <footer class="modal-pie">{{ $pie }}</footer>
                @endif
            </{{ $submit ? 'form' : 'div' }}>
        </div>
    </template>
</div>
