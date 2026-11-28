{{--
 | Selector de fecha y franja de una cita (panel › Nueva cita y portal › Agendar cita). Un solo componente.
 |
 |   <x-selector-cita fecha="form.fecha_deseada" franja="form.hora_inicio" />
 |
 | - Calendario mensual en Alpine (selectorCita en resources/js/app.js): solo los días de config/taller.php → citas
 |   (sábado y domingo) se eligen; los llenos se tachan. Al cambiar de mes pide la ocupación con
 |   $wire.disponibilidadCitas(mes) (trait DisponibilidadCitas: una consulta agregada, sin re-render).
 | - Elegir día y franja escribe en $wire de forma diferida: 0 peticiones por clic. El servidor valida al guardar
 |   (App\Services\AgendaCitas) y, si la franja se llenó, emite "citas-disponibilidad" para recargar el mes.
 | - wire:ignore: Livewire no toca el DOM del calendario; los errores se leen de $wire.$errors.
--}}
@props(['fecha', 'franja'])
@php($cal = \App\Services\AgendaCitas::configuracionCalendario())
<div {{ $attributes->merge(['class' => 'selector-cita']) }} wire:ignore
     x-data="selectorCita({ campoFecha: @js($fecha), campoFranja: @js($franja), ...@js($cal) })"
     x-on:citas-disponibilidad.window="recargar()" x-on:cita-sede-cambio.window="recargar()">
    <div>
        <div class="lbl" id="{{ $id = 'cal-'.str_replace('.', '-', $fecha) }}">{{ __('citas.fecha') }} <span class="req">*</span></div>
        <div class="cal" role="group" aria-labelledby="{{ $id }}">
            <div class="cal-cab">
                <button type="button" class="btn btn-icono" x-on:click="mover(-1)" x-bind:disabled="! puedeAnterior"
                        aria-label="{{ __('citas.mes_anterior') }}" title="{{ __('citas.mes_anterior') }}"><x-icono nombre="flecha-izq" :tamano="16" /></button>
                <div class="cal-titulo" x-text="tituloMes" aria-live="polite"></div>
                <button type="button" class="btn btn-icono" x-on:click="mover(1)" x-bind:disabled="! puedeSiguiente"
                        aria-label="{{ __('citas.mes_siguiente') }}" title="{{ __('citas.mes_siguiente') }}"><x-icono nombre="flecha-der" :tamano="16" /></button>
            </div>
            <div class="cal-semana" aria-hidden="true">
                <template x-for="(d, i) in textos.dias_cortos" :key="i"><span x-bind:class="{ 'cal-finde': dias.includes(i + 1) }" x-text="d"></span></template>
            </div>
            <div class="cal-dias" x-bind:aria-busy="cargando ? 'true' : 'false'">
                <template x-for="c in celdas" :key="c.clave">
                    <button type="button" class="cal-dia" x-bind:tabindex="c.vacia ? -1 : 0"
                            x-bind:class="{ 'cal-dia-vacio': c.vacia, 'cal-dia-ok': c.estado === 'ok', 'cal-dia-lleno': c.estado === 'lleno', 'cal-dia-sel': c.fecha === fechaSel, 'cal-hoy': c.fecha === hoy }"
                            x-bind:aria-disabled="c.estado === 'ok' ? 'false' : 'true'" x-bind:aria-pressed="c.fecha === fechaSel ? 'true' : 'false'"
                            x-bind:aria-label="c.etiqueta" x-bind:aria-hidden="c.vacia ? 'true' : null" x-on:click="elegirDia(c)">
                        <span x-text="c.numero"></span>
                        <span class="cal-dia-nota" x-show="c.estado === 'lleno'" x-text="textos.lleno"></span>
                    </button>
                </template>
            </div>
            <p class="cal-elegida" x-bind:class="{ vacia: ! fechaSel }" x-text="fechaSel ? fechaLarga(fechaSel) : textos.sin_fecha" aria-live="polite"></p>
        </div>
        <div class="err" x-show="error(campoFecha)" x-text="error(campoFecha)" x-cloak></div>
    </div>

    <div x-show="fechaSel" x-cloak>
        <div class="lbl">{{ __('citas.franja') }} <span class="req">*</span></div>
        <div class="franjas franjas-entra" role="radiogroup" aria-label="{{ __('citas.franja') }}">
            <template x-for="f in franjasDelDia" :key="fechaSel + f.hora">
                <button type="button" class="franja" role="radio" x-bind:aria-checked="f.hora === franjaSel ? 'true' : 'false'"
                        x-bind:disabled="f.estado !== 'ok'" x-on:click="elegirFranja(f)"
                        x-bind:class="{ 'franja-una': f.estado === 'ok' && f.libres === 1, 'franja-llena': f.estado !== 'ok', 'franja-sel': f.hora === franjaSel }">
                    <span class="franja-hora" x-text="f.etiqueta"></span>
                    <span class="franja-cupos" x-text="f.texto"></span>
                    <span class="franja-check" x-show="f.hora === franjaSel"><x-icono nombre="check" :tamano="14" /></span>
                </button>
            </template>
        </div>
        <div class="err" x-show="error(campoFranja)" x-text="error(campoFranja)" x-cloak></div>
    </div>
</div>
