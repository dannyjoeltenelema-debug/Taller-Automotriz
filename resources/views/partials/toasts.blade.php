{{--
 | Toasts arriba a la derecha (componente Alpine "toasts" en resources/js/app.js). Se disparan con
 |   $this->dispatch('toast', mensaje: '…', tipo: 'ok'|'error');
 | o tras un redirect con session()->flash('ok'|'error', '…'). Se van solos.
 |
 | También muestran los fallos de las acciones de Livewire (en lugar del modal "404 Not Found"):
 | app.js intercepta la respuesta y usa los textos de data-textos (lang/es/errores.php).
 | data-modal-livewire="1" deja el modal de detalle de Livewire (solo en local y si se activa en config).
--}}
@php
    $textosErrores = [
        'accion_fallida' => __('errores.accion_fallida'), 'codigo' => __('errores.codigo'),
        'sesion_expirada' => __('errores.sesion_expirada'), 'iniciar_sesion' => __('errores.iniciar_sesion'),
        'sin_conexion' => __('errores.sin_conexion'), 'sin_permiso' => __('errores.sin_permiso'), 'url_login' => route('login'),
    ];
@endphp
<div class="toasts no-print" aria-live="polite" data-toasts
     data-modal-livewire="{{ app()->isLocal() && config('taller.errores.modal_livewire_en_local') ? '1' : '0' }}"
     data-textos="{{ json_encode($textosErrores, JSON_UNESCAPED_UNICODE) }}"
     x-data="toasts(@js(array_values(array_filter([session('ok') ? ['ok', session('ok')] : null, session('error') ? ['error', session('error')] : null]))))"
     x-on:toast.window="agregar($event.detail.mensaje, $event.detail.tipo ?? 'ok', $event.detail.enlace ?? null)">
    <template x-for="t in lista" :key="t.id">
        <div x-show="t.visible" x-transition:enter="anim-enter" x-transition:enter-start="anim-from-up" x-transition:leave="anim-leave" x-transition:leave-end="anim-from-up"
             class="toast" :class="t.tipo === 'error' ? 'toast-err' : 'toast-ok'" :role="t.tipo === 'error' ? 'alert' : 'status'" :data-toast-error="t.tipo === 'error' ? '' : null">
            <span><span x-text="t.mensaje"></span><template x-if="t.enlace"> <a :href="t.enlace.url" class="link ml-1" x-text="t.enlace.texto"></a></template></span>
            <button type="button" class="toast-x" @click="cerrar(t.id)" aria-label="Cerrar">✕</button>
        </div>
    </template>
</div>
