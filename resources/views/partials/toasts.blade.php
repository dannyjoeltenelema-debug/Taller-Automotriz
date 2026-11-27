{{--
 | Toasts abajo a la derecha (componente Alpine "toasts" en resources/js/app.js): éxito, error e info. Entran
 | deslizando desde abajo y se van solos (4 s; los de error, que traen un código ERR, 8 s). Se disparan con
 |   $this->dispatch('toast', mensaje: '…', tipo: 'ok'|'error'|'info');
 | o tras un redirect con session()->flash('ok'|'error'|'info', '…'). Desde JS pueden llevar una acción
 | ("Deshacer"): window.Taller.toast({ mensaje, tipo, accion: { texto, alPulsar }, duracion, clave }).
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
    $iniciales = array_values(array_filter(array_map(fn ($tipo) => session($tipo) ? [$tipo, session($tipo)] : null, ['ok', 'info', 'error'])));
@endphp
<div class="toasts no-print" aria-live="polite" data-toasts
     data-modal-livewire="{{ app()->isLocal() && config('taller.errores.modal_livewire_en_local') ? '1' : '0' }}"
     data-textos="{{ json_encode($textosErrores, JSON_UNESCAPED_UNICODE) }}"
     x-data="toasts(@js($iniciales))"
     x-on:toast.window="agregar($event.detail ?? {})" x-on:toast-cerrar.window="cerrarClave($event.detail?.clave)">
    <template x-for="t in lista" :key="t.id">
        <div x-show="t.visible" x-transition:enter="anim-enter" x-transition:enter-start="anim-from-down" x-transition:leave="anim-leave" x-transition:leave-end="anim-from-down"
             class="toast" :class="{ 'toast-err': t.tipo === 'error', 'toast-info': t.tipo === 'info', 'toast-ok': t.tipo === 'ok' }"
             :role="t.tipo === 'error' ? 'alert' : 'status'" :data-toast-error="t.tipo === 'error' ? '' : null">
            <span class="toast-icono" x-show="t.tipo === 'ok'"><x-icono nombre="check" :tamano="18" /></span>
            <span class="toast-icono" x-show="t.tipo === 'error'"><x-icono nombre="alerta" :tamano="18" /></span>
            <span class="toast-icono" x-show="t.tipo === 'info'"><x-icono nombre="info" :tamano="18" /></span>
            <span class="toast-texto"><span x-text="t.mensaje"></span><template x-if="t.enlace"> <a :href="t.enlace.url" class="link ml-1" x-text="t.enlace.texto"></a></template></span>
            <template x-if="t.accion"><button type="button" class="toast-accion" x-on:click="pulsar(t)" x-text="t.accion.texto"></button></template>
            <button type="button" class="toast-x" x-on:click="cerrar(t.id)" aria-label="{{ __('panel.cerrar') }}"><x-icono nombre="cerrar" :tamano="14" /></button>
        </div>
    </template>
</div>
