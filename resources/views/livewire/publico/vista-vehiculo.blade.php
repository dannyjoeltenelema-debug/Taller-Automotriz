@php
    use App\Models\Cita;
    use App\Models\OrdenTrabajo;
    use App\Support\Mascara;
    $km = fn ($n) => number_format((int) $n, 0, ',', '.');
    $actual = $enCurso ? array_search($enCurso->estado, $pasos, true) : false;
@endphp
{{-- Ficha del vehículo para el cliente (QR, placa o cédula). Sin precios, notas internas, fotos ni datos de terceros. --}}
<div>
    <div class="w-full max-w-3xl mx-auto px-4 py-5 sm:py-8 space-y-4 escalonado">
        <div>
            <a href="{{ route('home') }}" wire:navigate class="link text-[13px] inline-flex items-center gap-1"><x-icono nombre="flecha-izq" :tamano="15" /> {{ __('portal.nueva_consulta') }}</a>
        </div>

        {{-- ── Tarjeta del vehículo ── --}}
        <section class="tarjeta">
            <div class="tarjeta-cuerpo sm:p-6 space-y-4">
                <div class="vehiculo-tarjeta">
                    <span class="vehiculo-icono-caja"><x-icono-vehiculo :tamano="48" :lazy="false" /></span>
                    <div class="min-w-0">
                        <h1 class="placa-grande">{{ $v->placa_formateada }}</h1>
                        <div class="text-[15px] font-semibold text-grafito truncate">{{ $v->marca_modelo }}</div>
                    </div>
                </div>
                <dl class="dato-portal grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-3">
                    <div><dt>{{ __('portal.datos.anio') }}</dt><dd>{{ $v->anio ?: '—' }}</dd></div>
                    <div><dt>{{ __('portal.datos.color') }}</dt><dd>{{ $v->color ?: '—' }}</dd></div>
                    <div><dt>{{ __('portal.datos.combustible') }}</dt><dd>{{ $v->tipo_combustible?->etiqueta() ?? '—' }}</dd></div>
                    <div><dt>{{ __('portal.datos.vin') }}</dt><dd class="font-normal">{{ Mascara::vin($v->vin) }}</dd></div>
                    <div class="col-span-2"><dt>{{ __('portal.datos.propietario') }}</dt><dd class="font-normal">{{ Mascara::nombre($v->cliente->nombres) }} · {{ Mascara::documento($v->cliente->numero_documento) }}</dd></div>
                </dl>
                <div class="hidden sm:flex flex-wrap gap-2 pt-1">
                    <x-boton variante="acento" href="#agendar" :navegar="false" icono="citas">{{ __('portal.agendar') }}</x-boton>
                    @if ($whatsapp)
                        <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-whatsapp"><x-icono nombre="telefono" :tamano="16" /> {{ __('portal.whatsapp') }}</a>
                    @endif
                </div>
            </div>
        </section>

        {{-- ── Estado actual: stepper Recibido → En proceso → Listo para entrega → Entregado ── --}}
        <x-tarjeta :titulo="__('portal.estado_actual')" icono="herramienta">
            @if ($enCurso && $actual !== false)
                <p class="ayuda mb-4">{{ __('portal.en_taller', ['codigo' => $enCurso->codigo]) }}</p>
                <ol class="stepper" data-stepper>
                    @foreach ($pasos as $i => $paso)
                        <li wire:key="paso-{{ $paso }}" @class(['paso', 'paso-completo' => $i < $actual, 'paso-actual' => $i === $actual]) @if ($i === $actual) aria-current="step" @endif>
                            <span class="paso-punto">@if ($i < $actual)<x-icono nombre="check" :tamano="16" />@else{{ $i + 1 }}@endif</span>
                            <span class="paso-texto">{{ OrdenTrabajo::ESTADOS[$paso] }}</span>
                        </li>
                    @endforeach
                </ol>
                @if ($enCurso->etiquetaDescuento())<p class="ayuda mt-4">{{ $enCurso->etiquetaDescuento() }}</p>@endif
            @else
                <div class="estado-vacio !py-3"><x-icono nombre="check" :tamano="28" /><p>{{ __('portal.sin_orden') }}</p></div>
            @endif
        </x-tarjeta>

        {{-- ── Próximo mantenimiento ── --}}
        <x-tarjeta :titulo="__('portal.proximo')" icono="kilometraje">
            @if ($proximoKm)
                <div class="km-proximo">{{ __('portal.km', ['km' => $km($proximoKm)]) }}</div>
                <p class="ayuda mt-1">{{ __('portal.proximo_ayuda') }}</p>
            @else
                <p class="muted">{{ __('portal.sin_proximo') }}</p>
            @endif
            @if ($v->kilometraje_actual)<p class="ayuda mt-2">{{ __('portal.ultimo_km', ['km' => $km($v->kilometraje_actual)]) }}</p>@endif
        </x-tarjeta>

        {{-- ── Historial: línea de tiempo vertical, lo más reciente arriba ── --}}
        <x-tarjeta :titulo="__('portal.historial')" icono="historial">
            @if ($historial->isEmpty())
                <div class="estado-vacio !py-3"><x-icono nombre="historial" :tamano="28" /><p>{{ __('portal.sin_historial') }}</p></div>
            @else
                <div x-data="{ todos: false }">
                    <ol class="linea-tiempo" data-linea-tiempo>
                        @foreach ($historial as $o)
                            <li class="hito" wire:key="hist-{{ $o->id }}" @if ($loop->index >= $historialVisible) x-show="todos" x-cloak @endif>
                                <div class="hito-fecha">{{ $o->fecha_ingreso->format('d/m/Y') }} · {{ __('portal.km', ['km' => $km($o->kilometraje_ingreso)]) }}</div>
                                <div class="hito-titulo">{{ $o->codigo }}</div>
                                <div class="text-[13.5px]">{{ $o->items->pluck('descripcion')->join(', ') ?: '—' }}</div>
                                @if ($o->etiquetaDescuento())<div class="muted text-[12.5px]">{{ $o->etiquetaDescuento() }}</div>@endif
                            </li>
                        @endforeach
                    </ol>
                    @if ($historial->count() > $historialVisible)
                        <button type="button" class="btn btn-fantasma btn-sm mt-3" x-on:click="todos = ! todos"
                                x-text="todos ? @js(__('portal.ver_menos')) : @js(__('portal.ver_mas', ['n' => $historial->count() - $historialVisible]))">{{ __('portal.ver_mas', ['n' => $historial->count() - $historialVisible]) }}</button>
                    @endif
                </div>
            @endif
        </x-tarjeta>

        {{-- ── Agendar una cita ── --}}
        <x-tarjeta :titulo="__('portal.agendar')" icono="citas" id="agendar" class="scroll-mt-4">
            @if ($citaEnviada)
                <div class="alert alert-ok anim-aparece-subir">
                    Solicitud registrada para el {{ \Carbon\Carbon::parse($fecha_deseada)->format('d/m/Y') }}, franja {{ Cita::etiquetaFranja($hora_inicio) }}.
                    Le contactaremos para confirmar.
                </div>
            @else
                <form class="grid sm:grid-cols-2 gap-x-3 gap-y-2" wire:submit="agendar" novalidate>
                    <x-campo label="Fecha deseada" :req="true" error="fecha_deseada">
                        <input type="date" class="inp" wire:model="fecha_deseada" min="{{ now()->toDateString() }}" max="{{ now()->addDays($diasMax)->toDateString() }}">
                    </x-campo>
                    <x-campo label="Franja horaria" :req="true" error="hora_inicio">
                        <select class="inp" wire:model="hora_inicio">
                            @foreach (Cita::franjas() as $f)<option value="{{ $f }}" wire:key="opt-{{ $f }}">{{ Cita::etiquetaFranja($f) }}</option>@endforeach
                        </select>
                    </x-campo>
                    @if ($sedes->count() > 1)
                        <x-campo label="Sede" :req="true" error="sede_id" class="sm:col-span-2">
                            <select class="inp" wire:model="sede_id">@foreach ($sedes as $s)<option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }} — {{ $s->direccion }}</option>@endforeach</select>
                        </x-campo>
                    @endif
                    <x-campo label="Servicio / motivo" :req="true" error="motivo" class="sm:col-span-2">
                        <input class="inp" list="dl-servicios" wire:model="motivo" placeholder="Ej. Cambio de aceite">
                        <datalist id="dl-servicios">@foreach ($servicios as $s)<option value="{{ $s }}" wire:key="opt-{{ $s }}">@endforeach</datalist>
                    </x-campo>
                    <x-campo label="Su nombre" :req="true" error="cliente_nombre"><input class="inp" wire:model="cliente_nombre" autocomplete="name"></x-campo>
                    <x-campo label="Teléfono de contacto" :req="true" error="cliente_telefono"><input class="inp" wire:model="cliente_telefono" inputmode="tel" autocomplete="tel" placeholder="09XXXXXXXX"></x-campo>
                    <x-campo label="Observación" error="observacion" class="sm:col-span-2"><textarea class="inp" rows="2" wire:model="observacion"></textarea></x-campo>
                    <div class="sm:col-span-2 flex justify-end pt-1">
                        <x-boton variante="acento" tipo="submit" accion="agendar" class="w-full sm:w-auto">Solicitar cita</x-boton>
                    </div>
                </form>
            @endif
        </x-tarjeta>
    </div>

    {{-- Móvil: "Agendar cita" siempre a mano, fijo abajo. --}}
    @unless ($citaEnviada)
        <div class="barra-cta-movil sm:hidden flex gap-2">
            <x-boton variante="acento" href="#agendar" :navegar="false" icono="citas" class="flex-1">{{ __('portal.agendar') }}</x-boton>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="btn btn-whatsapp btn-icono !w-11 !h-11" aria-label="{{ __('portal.whatsapp') }}" title="{{ __('portal.whatsapp') }}"><x-icono nombre="telefono" :tamano="18" /></a>
            @endif
        </div>
    @endunless
</div>
