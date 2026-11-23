@php
    use App\Models\OrdenTrabajo;
    use App\Models\Vehiculo;
    use App\Support\Dinero;
    $t = $this->totales;
    $cli = $this->cliente;
    $veh = $this->vehiculo;
@endphp
<div>
    <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
        <div>
            <div class="page-sub"><a href="{{ route('ordenes.index') }}" wire:navigate class="link">Órdenes de trabajo</a> /</div>
            <h1 class="page-title">
                @if ($orden)
                    Orden {{ $orden->codigo }} <x-estado :estado="$orden->estado" class="align-middle ml-1" />
                @else
                    Nueva orden de trabajo
                @endif
            </h1>
            @if ($cita_id)<div class="page-sub">Convirtiendo la cita #{{ $cita_id }} en orden de trabajo.</div>@endif
        </div>
        @if ($orden)
            <a href="{{ route('ordenes.pdf', $orden) }}" target="_blank" class="btn">{{ __('ordenes.acciones.imprimir') }}</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-err mb-3">Revise los campos marcados ({{ $errors->count() }}).</div>
    @endif

    {{-- Debajo de lg la columna derecha pasa después del formulario; arriba de lg acompaña el scroll (sticky). --}}
    <div class="grid lg:grid-cols-3 gap-3 items-start">
        <div class="lg:col-span-2 space-y-3 min-w-0">

            {{-- ── Cliente y vehículo ── --}}
            <x-seccion-ot id="ot-seccion-cliente" numero="1" :titulo="__('ordenes.secciones.cliente.titulo')" :ayuda="__('ordenes.secciones.cliente.ayuda')">
                <div class="space-y-3">
                    @if (! $cli)
                        {{-- Cierra la lista al hacer clic fuera; solo va al servidor si había texto (antes, cada clic de la página era una petición). --}}
                        <div class="relative" x-data @click.outside="$wire.buscarCliente !== '' && $wire.set('buscarCliente', '')">
                            <label class="lbl">Buscar cliente registrado <span class="req">*</span></label>
                            <div class="flex gap-2">
                                <input type="search" class="inp" wire:model.live.debounce.300ms="buscarCliente" placeholder="Cédula/RUC, nombre o placa" autofocus>
                                <button type="button" class="btn" wire:click="abrirAlta">+ Nuevo Cliente / Auto</button>
                            </div>
                            @if (mb_strlen(trim($buscarCliente)) >= 2)
                                <div class="dropdown">
                                    @forelse ($this->resultadosCliente as $r)
                                        <button type="button" wire:click="seleccionarCliente({{ $r->id }})" wire:key="rc-{{ $r->id }}">
                                            <strong>{{ $r->nombres }}</strong> <span class="muted">· {{ $r->numero_documento }}</span>
                                            <div class="muted text-[12px]">
                                                @foreach ($r->vehiculos as $v) <span wire:key="rcv-{{ $v->id }}"><span class="placa">{{ $v->placa_formateada }}</span> {{ $v->modelo->marca->nombre }} {{ $v->modelo->nombre }}@if(! $loop->last), @endif</span> @endforeach
                                                @if ($r->vehiculos->isEmpty()) Sin vehículos @endif
                                            </div>
                                        </button>
                                    @empty
                                        <div class="px-3 py-2 muted">Sin resultados. Use «+ Nuevo Cliente / Auto».</div>
                                    @endforelse
                                </div>
                            @endif
                            @error('cliente_id') <div class="err">{{ $message }}</div> @enderror
                        </div>
                    @else
                        <div class="flex flex-wrap justify-between gap-2 border border-[var(--c-border)] rounded-[3px] p-2 bg-erp-fondo-suave">
                            <div>
                                <div class="font-semibold">{{ $cli->nombres }}</div>
                                <div class="muted text-[12.5px]">
                                    {{ \App\Models\Cliente::TIPOS_DOCUMENTO[$cli->tipo_documento] }} {{ $cli->numero_documento }} · Tel. {{ $cli->telefono }}
                                    @if ($cli->email) · {{ $cli->email }} @endif
                                </div>
                                <div class="text-[12.5px] mt-1">Convenio:
                                    @if ($cli->empresaColaboradora)
                                        <strong>{{ $cli->empresaColaboradora->nombre }}</strong> ({{ rtrim(rtrim($cli->empresaColaboradora->porcentaje_descuento, '0'), '.') }}% desc.)
                                    @else <span class="muted">No aplica</span> @endif
                                </div>
                            </div>
                            @unless ($orden)
                                <button type="button" class="btn btn-sm" wire:click="quitarCliente">Cambiar cliente</button>
                            @endunless
                        </div>
                        <div class="grid sm:grid-cols-[1fr_auto] gap-2 items-end">
                            <x-campo label="Vehículo" :req="true" error="vehiculo_id">
                                <select class="inp" wire:model.live="vehiculo_id">
                                    <option value="">— Seleccione —</option>
                                    @foreach ($cli->vehiculos as $v)
                                        <option value="{{ $v->id }}" wire:key="vo-{{ $v->id }}">{{ $v->placa_formateada }} · {{ $v->modelo->marca->nombre }} {{ $v->modelo->nombre }} {{ $v->anio }} · {{ $v->color }}</option>
                                    @endforeach
                                </select>
                            </x-campo>
                            <button type="button" class="btn" wire:click="abrirAlta(true)">+ Otro vehículo</button>
                        </div>
                    @endif
                </div>
            </x-seccion-ot>

            {{-- ── Ingreso ── --}}
            <x-seccion-ot id="ot-seccion-ingreso" numero="2" :titulo="__('ordenes.secciones.ingreso.titulo')" :ayuda="__('ordenes.secciones.ingreso.ayuda')">
                <div class="grid sm:grid-cols-3 gap-3">
                    <x-campo label="Sede" :req="true" error="sede_id">
                        <select class="inp" wire:model="sede_id">
                            @foreach ($sedes as $s) <option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}</option> @endforeach
                        </select>
                    </x-campo>
                    <x-campo label="Fecha y hora de ingreso" :req="true" error="fecha_ingreso">
                        <input type="datetime-local" class="inp" wire:model="fecha_ingreso">
                    </x-campo>
                    <div class="flex items-end">
                        @if ($veh)
                            <a href="{{ route('vehiculos.etiqueta', $veh) }}" target="_blank" class="btn w-full justify-center">Vista previa / Imprimir Etiqueta QR</a>
                        @else
                            <button class="btn w-full justify-center" disabled>Vista previa / Imprimir Etiqueta QR</button>
                        @endif
                    </div>
                </div>
            </x-seccion-ot>

            {{-- ── Recepción ── --}}
            <x-seccion-ot id="ot-seccion-recepcion" numero="3" :titulo="__('ordenes.secciones.recepcion.titulo')" :ayuda="__('ordenes.secciones.recepcion.ayuda')">
                <div class="grid sm:grid-cols-3 gap-3 mb-3">
                    <x-campo :label="__('ordenes.campos.kilometraje')" :req="true" error="kilometraje_ingreso">
                        <input type="number" min="0" class="inp" wire:model.live.debounce.500ms="kilometraje_ingreso" placeholder="{{ __('ordenes.campos.kilometraje_placeholder') }}">
                        @if ($veh?->kilometraje_actual)<div class="muted text-[11.5px]">{{ __('ordenes.campos.ultimo_km', ['km' => number_format($veh->kilometraje_actual, 0, ',', '.')]) }}</div>@endif
                    </x-campo>
                    <x-campo :label="__('ordenes.campos.proximo_km')" error="proximo_kilometraje">
                        <div class="flex gap-1">
                            <input type="number" min="0" class="inp" wire:model.blur="proximo_kilometraje">
                            <button type="button" class="btn btn-sm h-[31px]" title="{{ __('ordenes.campos.recalcular') }}" aria-label="{{ __('ordenes.campos.recalcular') }}" wire:click="recalcularProximo(true)">↺</button>
                        </div>
                        <div class="muted text-[11.5px]">{{ __('ordenes.campos.proximo_ayuda', ['intervalo' => number_format($veh?->intervalo_mantenimiento_km ?? config('taller.mantenimiento.intervalo_km'), 0, ',', '.')]) }}</div>
                    </x-campo>
                    <x-campo :label="__('ordenes.campos.combustible')" error="nivel_combustible">
                        <select class="inp" wire:model="nivel_combustible">
                            @foreach (OrdenTrabajo::NIVELES_COMBUSTIBLE as $k => $v) <option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option> @endforeach
                        </select>
                    </x-campo>
                </div>
                <div>
                    {{-- Estado en Alpine (entangle diferido): marcar, agregar y quitar no van al servidor. wire:ignore evita que
                         el morph de Livewire pise lo que el usuario está editando; los errores se pintan debajo, fuera de esta zona. --}}
                    <div class="grid xl:grid-cols-2 gap-3 items-stretch" wire:ignore
                         x-data="checklistRecepcion({
                            items: $wire.entangle('checklist'),
                            obs: $wire.entangle('observaciones_recepcion'),
                            manualesMax: {{ (int) config('taller.ordenes.checklist.manuales_max') }},
                            nombreMax: {{ (int) config('taller.ordenes.checklist.nombre_max') }},
                            textos: @js([
                                'vacio' => __('ordenes.recepcion.error_vacio'),
                                'html' => __('ordenes.recepcion.error_html'),
                                'largo' => __('ordenes.recepcion.error_largo', ['max' => config('taller.ordenes.checklist.nombre_max')]),
                                'max' => __('ordenes.recepcion.error_max', ['max' => config('taller.ordenes.checklist.manuales_max')]),
                                'repetido' => __('ordenes.recepcion.error_repetido'),
                            ]),
                         })">
                        <div class="flex flex-col">
                            <label class="lbl" for="ot-observaciones">{{ __('ordenes.recepcion.observaciones') }}</label>
                            <textarea id="ot-observaciones" class="inp chk-obs" x-model="obs"
                                      maxlength="2000" placeholder="{{ __('ordenes.recepcion.observaciones_placeholder') }}"></textarea>
                        </div>
                        <div class="flex flex-col">
                            <div class="flex items-center justify-between gap-2 mb-[2px]">
                                <span class="lbl mb-0" id="ot-checklist-titulo">{{ __('ordenes.recepcion.checklist') }}</span>
                                <button type="button" class="link text-[12px]" x-ref="abrir" x-show="! agregando" @click="abrir()">{{ __('ordenes.recepcion.agregar_item') }}</button>
                            </div>
                            <div class="chk-lista" role="group" aria-labelledby="ot-checklist-titulo">
                                <template x-for="(it, i) in items" :key="i + '|' + it.nombre">
                                    <div class="chk-fila" role="checkbox" tabindex="0" :aria-checked="it.ok ? 'true' : 'false'"
                                         @click="alternar(i)" @keydown.space.prevent="alternar(i)" @keydown.enter.prevent="alternar(i)">
                                        <input type="checkbox" class="chk-caja" tabindex="-1" aria-hidden="true" :checked="it.ok">
                                        <div class="min-w-0 flex-1">
                                            <span x-text="it.nombre"></span>
                                            <span x-show="it.manual" class="chk-etiqueta">{{ __('ordenes.recepcion.propio') }}</span>
                                            {{-- Notas por ítem de OT antiguas: solo lectura. --}}
                                            <div x-show="it.nota" class="muted text-[11.5px]" x-text="@js(__('ordenes.recepcion.nota')) + ': ' + it.nota"></div>
                                        </div>
                                        <button type="button" x-show="it.manual" class="chk-quitar" @click.stop="quitar(i)" @keydown.enter.stop @keydown.space.stop
                                                title="{{ __('ordenes.recepcion.quitar_item') }}" aria-label="{{ __('ordenes.recepcion.quitar_item') }}">
                                            <svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
                                        </button>
                                    </div>
                                </template>
                                <div x-show="items.length === 0 && ! agregando" class="chk-fila muted cursor-default">{{ __('ordenes.recepcion.sin_items') }}</div>
                                <div x-show="agregando" x-cloak class="chk-fila cursor-default">
                                    <input type="text" class="inp h-[28px]" x-ref="nuevo" x-model="nuevo" maxlength="{{ (int) config('taller.ordenes.checklist.nombre_max') }}"
                                           placeholder="{{ __('ordenes.recepcion.nuevo_placeholder') }}"
                                           @keydown.enter.prevent="confirmar()" @keydown.escape.prevent="cancelar()" @input="error = ''">
                                    <button type="button" class="btn btn-sm" @click="confirmar()">{{ __('ordenes.recepcion.agregar') }}</button>
                                    <button type="button" class="btn btn-sm" @click="cancelar()">{{ __('ordenes.recepcion.cancelar') }}</button>
                                </div>
                            </div>
                            <div class="err" x-show="error" x-text="error" role="alert"></div>
                            <div class="muted text-[11.5px] mt-1" x-show="items.length">{{ __('ordenes.recepcion.checklist_ayuda') }}</div>
                        </div>
                    </div>
                    @error('observaciones_recepcion') <div class="err">{{ $message }}</div> @enderror
                    @foreach (collect($errors->get('checklist'))->merge(collect($errors->get('checklist.*'))->flatten())->unique() as $msg)
                        <div class="err" wire:key="chk-err-{{ $loop->index }}">{{ $msg }}</div>
                    @endforeach
                </div>
            </x-seccion-ot>

            {{-- ── Diagnóstico y presupuesto ── --}}
            <x-seccion-ot id="ot-seccion-diagnostico" numero="4" :titulo="__('ordenes.secciones.diagnostico.titulo')" :ayuda="__('ordenes.secciones.diagnostico.ayuda')">
                <div class="space-y-3">
                    <x-campo :label="__('ordenes.campos.diagnostico')" error="diagnostico">
                        <textarea class="inp" rows="3" wire:model="diagnostico" placeholder="{{ __('ordenes.campos.diagnostico_placeholder') }}"></textarea>
                    </x-campo>

                    {{-- Chips + tabla en Alpine sobre $wire.items: agregar, editar, quitar y recalcular sin ir al servidor.
                         El catálogo (caché de Catalogos, invalidada al guardar un servicio) llega una vez con la página. --}}
                    <div class="space-y-3" wire:ignore
                         x-data="presupuestoOt({
                            servicios: @js($servicios->map(fn ($s) => ['id' => $s->id, 'nombre' => $s->nombre, 'precio' => Dinero::r($s->precio_referencial)])->values()),
                            filtroDesde: {{ (int) config('taller.ordenes.filtro_servicios_desde') }},
                            componente: @js($this->getId()),
                         })">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                                <span class="lbl mb-0">{{ __('ordenes.presupuesto.servicios_fijos') }} <span class="muted font-normal">· {{ __('ordenes.presupuesto.servicios_ayuda') }}</span></span>
                                <input type="search" class="inp w-56" x-show="conFiltro" x-model="filtro" placeholder="{{ __('ordenes.presupuesto.filtrar') }}" aria-label="{{ __('ordenes.presupuesto.filtrar') }}">
                            </div>
                            <div class="flex flex-wrap gap-1">
                                <template x-for="s in servicios" :key="s.id">
                                    <button type="button" class="chip-srv" x-show="visible(s)" :class="agregado(s) && 'chip-srv-activo'" @click="agregar(s)" :aria-pressed="agregado(s) ? 'true' : 'false'">
                                        <svg x-show="agregado(s)" viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 6.5l2.5 2.5L10 3.5" stroke="currentColor" stroke-width="1.8" fill="none"/></svg>
                                        <span x-text="s.nombre"></span> <span class="chip-precio" x-text="precio(s)"></span>
                                    </button>
                                </template>
                                <span class="muted text-[12px] self-center" x-show="conFiltro && sinCoincidencias">{{ __('ordenes.presupuesto.sin_coincidencias') }}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mt-2">
                                <button type="button" class="btn btn-sm chip-libre" @click="agregarLibre()">{{ __('ordenes.presupuesto.agregar_libre') }}</button>
                                <span class="muted text-[11.5px]">{{ __('ordenes.presupuesto.edicion_ayuda') }}</span>
                            </div>
                        </div>

                        <div class="tbl-wrap border border-[var(--c-border)]">
                            <table class="tbl tbl-presupuesto">
                                <colgroup><col><col class="c-tipo"><col class="c-cant"><col class="c-precio"><col class="c-sub"><col class="c-x"></colgroup>
                                <thead><tr>
                                    <th>{{ __('ordenes.presupuesto.descripcion') }}</th><th>{{ __('ordenes.presupuesto.tipo') }}</th>
                                    <th class="num">{{ __('ordenes.presupuesto.cantidad') }}</th><th class="num">{{ __('ordenes.presupuesto.precio_unitario') }}</th>
                                    <th class="num">{{ __('ordenes.presupuesto.subtotal') }}</th><th><span class="sr-only">{{ __('ordenes.presupuesto.quitar') }}</span></th>
                                </tr></thead>
                                <tbody>
                                    <template x-for="(it, i) in items" :key="i">
                                        <tr :data-fila="`${componente}-item-${i}`">
                                            <td>
                                                <input type="text" class="inp h-[28px]" x-model="it.descripcion" maxlength="255" placeholder="{{ __('ordenes.presupuesto.descripcion_placeholder') }}">
                                                <div class="err" x-show="error(i, 'descripcion') || error(i, 'servicio_id')" x-text="error(i, 'descripcion') || error(i, 'servicio_id')"></div>
                                            </td>
                                            <td><span class="tipo-linea" x-text="it.tipo === 'servicio_fijo' ? @js(__('ordenes.presupuesto.tipos.servicio_fijo')) : @js(__('ordenes.presupuesto.tipos.libre'))"></span></td>
                                            <td>
                                                <input type="text" inputmode="decimal" class="inp h-[28px] text-right" x-model="it.cantidad" @change="it.cantidad = String(it.cantidad).trim().replace(',', '.')" aria-label="{{ __('ordenes.presupuesto.cantidad') }}">
                                                <div class="err" x-show="error(i, 'cantidad')" x-text="error(i, 'cantidad')"></div>
                                            </td>
                                            <td>
                                                <input type="text" inputmode="decimal" class="inp h-[28px] text-right" x-model="it.precio_unitario" @change="it.precio_unitario = String(it.precio_unitario).trim().replace(',', '.')" aria-label="{{ __('ordenes.presupuesto.precio_unitario') }}">
                                                <div class="err" x-show="error(i, 'precio_unitario')" x-text="error(i, 'precio_unitario')"></div>
                                            </td>
                                            <td class="num font-semibold" x-text="subtotal(i)"></td>
                                            <td class="text-center">
                                                <button type="button" class="chk-quitar" @click="quitar(i)" title="{{ __('ordenes.presupuesto.quitar') }}" aria-label="{{ __('ordenes.presupuesto.quitar') }}">
                                                    <svg viewBox="0 0 12 12" width="10" height="10" aria-hidden="true"><path d="M2 2l8 8M10 2l-8 8" stroke="currentColor" stroke-width="1.6" fill="none"/></svg>
                                                </button>
                                            </td>
                                        </tr>
                                    </template>
                                    <tr x-show="items.length === 0 && {{ $productos->isEmpty() ? 'true' : 'false' }}"><td colspan="6" class="muted text-center py-3">{{ __('ordenes.presupuesto.vacio') }}</td></tr>
                                </tbody>
                                {{-- Líneas tipo=producto: las gestiona el módulo Inventario (solo lectura aquí). --}}
                                @if ($productos->isNotEmpty())
                                    <tbody>
                                    @foreach ($productos as $p)
                                        <tr class="muted" wire:key="prod-{{ $loop->index }}">
                                            <td>{{ $p->descripcion }}</td><td><span class="tipo-linea">{{ __('ordenes.presupuesto.tipos.producto') }}</span></td>
                                            <td class="num">{{ $p->cantidad }}</td><td class="num">{{ Dinero::mostrar($p->precio_unitario) }}</td><td class="num">{{ Dinero::mostrar($p->subtotal) }}</td><td></td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                @endif
                            </table>
                        </div>
                    </div>
                    @error('items') <div class="err">{{ $message }}</div> @enderror
                </div>
            </x-seccion-ot>
        </div>

        {{-- ── Columna derecha: acompaña el scroll en pantallas anchas (debajo de la cabecera fija de 48 px) ── --}}
        <div class="space-y-3 min-w-0 lg:sticky lg:top-[60px] lg:max-h-[calc(100vh-130px)] lg:overflow-y-auto">
            {{-- max-h: cabecera (48 px + margen) y barra inferior (~66 px); si no cabe, la columna hace scroll propio. --}}
            @php
                $nombresPasos = __('ordenes.progreso.pasos');
                $textosEstado = __('ordenes.progreso.estados');
            @endphp
            <x-seccion-ot id="ot-seccion-progreso" :titulo="__('ordenes.progreso.titulo')">
                {{-- Pasos calculados en el navegador desde $wire (0 peticiones); los errores salen del último Guardar. --}}
                <ol class="progreso-ot" wire:ignore
                    x-data="progresoOt({
                        requiereAsesor: @js($this->requiereAsesor),
                        tecnicos: @js($tecnicos->mapWithKeys(fn ($tec) => [$tec->id => $tec->nombre_completo])),
                        estados: @js(OrdenTrabajo::ESTADOS),
                        estadosCobro: @js(__('ordenes.cobro.estados')),
                        formas: @js(__('ordenes.formas_cobro')),
                        textos: @js([
                            'sin_vehiculo' => __('ordenes.progreso.sin_vehiculo'), 'sin_km' => __('ordenes.progreso.sin_km'),
                            'revisados' => __('ordenes.progreso.revisados'), 'sin_tecnico' => __('ordenes.progreso.sin_tecnico'),
                            'sin_forma' => __('ordenes.progreso.sin_forma'),
                            'lineas' => [trans_choice('ordenes.progreso.lineas', 0), trans_choice('ordenes.progreso.lineas', 1), trans_choice('ordenes.progreso.lineas', 2, ['n' => ':n'])],
                        ]),
                    })">
                    <template x-for="(p, i) in pasos" :key="p.id">
                        <li>
                            <button type="button" class="progreso-paso" :class="'progreso-' + p.estado" @click="ir(p.seccion)"
                                    :title="@js(__('ordenes.progreso.ir'))">
                                <span class="progreso-marca" aria-hidden="true">
                                    <svg x-show="p.estado === 'pendiente'" viewBox="0 0 16 16" width="16" height="16"><circle cx="8" cy="8" r="6.5" fill="none" stroke="currentColor" stroke-width="1.5"/></svg>
                                    <svg x-show="p.estado === 'completo'" viewBox="0 0 16 16" width="16" height="16"><circle cx="8" cy="8" r="7.5" fill="currentColor"/><path d="M4.5 8.3l2.2 2.2 4.8-4.9" fill="none" stroke="#fff" stroke-width="1.7"/></svg>
                                    <svg x-show="p.estado === 'error'" viewBox="0 0 16 16" width="16" height="16"><circle cx="8" cy="8" r="6.5" fill="none" stroke="currentColor" stroke-width="1.5"/><path d="M8 4.6v4.3M8 10.6v1.1" stroke="currentColor" stroke-width="1.7"/></svg>
                                </span>
                                <span class="min-w-0 flex-1 text-left">
                                    <span class="progreso-nombre" x-text="(i + 1) + '. ' + @js($nombresPasos)[p.id]"></span>
                                    <span class="progreso-detalle" x-text="p.detalle"></span>
                                </span>
                                <span class="sr-only" x-text="@js($textosEstado)[p.estado]"></span>
                            </button>
                        </li>
                    </template>
                </ol>
            </x-seccion-ot>

            <x-seccion-ot id="ot-seccion-tecnico" :titulo="__('ordenes.secciones.tecnico.titulo')" :ayuda="__('ordenes.secciones.tecnico.ayuda')">
                <div class="space-y-3">
                    <x-campo :label="__('ordenes.campos.tecnico')" error="tecnico_id">
                        <select class="inp" wire:model="tecnico_id">
                            <option value="">{{ __('ordenes.campos.sin_asignar') }}</option>
                            @foreach ($tecnicos as $tec)
                                <option value="{{ $tec->id }}" wire:key="tec-{{ $tec->id }}">{{ $tec->nombre_completo }}{{ $tec->especialidad ? ' · '.$tec->especialidad : '' }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                    @if ($this->requiereAsesor)
                        {{-- Usuario sin empleado vinculado (p. ej. superadmin): elige quién figura como asesor. --}}
                        <x-campo :label="__('ordenes.campos.asesor')" :req="true" error="asesor_id">
                            <select class="inp" wire:model="asesor_id">
                                <option value="">{{ __('ordenes.campos.seleccione') }}</option>
                                @foreach ($this->asesores as $as)
                                    <option value="{{ $as->id }}" wire:key="as-{{ $as->id }}">{{ $as->nombre_completo }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                    @else
                        <x-campo :label="__('ordenes.campos.asesor')">
                            <input class="inp" readonly value="{{ $orden?->asesor?->nombre_completo ?? auth()->user()->empleado?->nombre_completo ?? auth()->user()->name }}">
                        </x-campo>
                    @endif
                    <x-campo :label="__('ordenes.campos.estado')" :req="true" error="estado">
                        <select class="inp" wire:model="estado">
                            @foreach ($estados as $k) <option value="{{ $k }}" wire:key="est-{{ $k }}">{{ OrdenTrabajo::ESTADOS[$k] }}</option> @endforeach
                        </select>
                    </x-campo>
                </div>
            </x-seccion-ot>

            <x-seccion-ot id="ot-seccion-resumen" :titulo="__('ordenes.secciones.resumen.titulo')">
                {{-- Totales en vivo desde $wire.items (Alpine): solo para mostrar. El primer pintado viene del servidor. --}}
                <div wire:ignore x-data="resumenOt({ requiereAsesor: @js($this->requiereAsesor), nombresFaltantes: @js(__('ordenes.progreso.faltantes')) })">
                    {{-- Interruptor de IVA: local (x-model sobre $wire, diferido); el servidor lo respeta al guardar. --}}
                    <label class="switch-ot mb-2">
                        <input type="checkbox" role="switch" class="sr-only peer" x-model="$wire.incluye_iva" @checked($incluye_iva)>
                        <span class="switch-ot-pista" aria-hidden="true"><span class="switch-ot-perilla"></span></span>
                        <span x-text="@js(__('ordenes.resumen.incluir_iva', ['porcentaje' => '__P__'])).replace('__P__', porcentaje(p.iva))">{{ __('ordenes.resumen.incluir_iva', ['porcentaje' => rtrim(rtrim(number_format($t['porcentaje_iva'], 2), '0'), '.')]) }}</span>
                    </label>
                    <table class="w-full text-[13.5px] tabular-nums">
                        <tr><td class="py-1">{{ __('ordenes.resumen.subtotal') }}</td><td class="text-right" x-text="mostrar(t.subtotal)">{{ Dinero::mostrar($t['subtotal']) }}</td></tr>
                        <tr><td class="py-1">{{ __('ordenes.resumen.descuento') }} <span class="muted" x-show="Number(p.descuento) > 0" x-text="'(' + (p.convenio ?? '') + ' ' + porcentaje(p.descuento) + '%)'"></span></td>
                            <td class="text-right" x-text="'− ' + mostrar(t.descuento)">− {{ Dinero::mostrar($t['descuento']) }}</td></tr>
                        <tr>
                            <td class="py-1" x-text="t.conIva ? @js(__('ordenes.resumen.iva', ['porcentaje' => '__P__'])).replace('__P__', porcentaje(p.iva)) : @js(__('ordenes.resumen.sin_iva'))">{{ $incluye_iva ? __('ordenes.resumen.iva', ['porcentaje' => rtrim(rtrim(number_format($t['porcentaje_iva'], 2), '0'), '.')]) : __('ordenes.resumen.sin_iva') }}</td>
                            <td class="text-right" x-text="mostrar(t.iva)">{{ Dinero::mostrar($t['iva']) }}</td>
                        </tr>
                        <tr class="border-t border-[var(--c-border)]">
                            <td class="pt-2 font-semibold text-[13px] uppercase tracking-wide">{{ __('ordenes.resumen.total') }}</td>
                            <td class="pt-2 text-right total-ot" x-text="mostrar(t.total)">{{ Dinero::mostrar($t['total']) }}</td>
                        </tr>
                    </table>
                    <div class="muted text-[12px] mt-1 text-right" x-show="faltan" x-text="@js(__('ordenes.resumen.falta', ['campos' => '__C__'])).replace('__C__', faltan)"></div>
                </div>
            </x-seccion-ot>

            <x-seccion-ot id="ot-seccion-cobro" :titulo="__('ordenes.secciones.cobro.titulo')">
                <div class="grid grid-cols-2 gap-2">
                    <x-campo :label="__('ordenes.cobro.estado')" error="estado_cobro">
                        <select class="inp" wire:model.live="estado_cobro">
                            @foreach (__('ordenes.cobro.estados') as $k => $v) <option value="{{ $k }}" wire:key="ec-{{ $k }}">{{ $v }}</option> @endforeach
                        </select>
                    </x-campo>
                    <x-campo :label="__('ordenes.cobro.forma')" :req="$estado_cobro === 'pagado'" error="forma_cobro">
                        <select class="inp" wire:model="forma_cobro" @disabled($estado_cobro !== 'pagado')>
                            <option value="">—</option>
                            @foreach ($formasCobro as $k)
                                <option value="{{ $k }}" wire:key="fc-{{ $k }}">{{ in_array($k, OrdenTrabajo::FORMAS_COBRO, true) ? OrdenTrabajo::etiquetaFormaCobro($k) : __('ordenes.forma_anterior', ['forma' => OrdenTrabajo::etiquetaFormaCobro($k)]) }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                </div>
            </x-seccion-ot>

            @if ($historial->isNotEmpty())
                <x-seccion-ot id="ot-seccion-historial" :titulo="__('ordenes.secciones.historial.titulo')">
                    <table class="tbl">
                        @foreach ($historial as $h)
                            <tr wire:key="hist-{{ $h->id }}">
                                <td class="whitespace-nowrap muted">{{ $h->created_at->format('d/m H:i') }}</td>
                                <td><x-estado :estado="$h->estado_nuevo" /></td>
                                <td class="muted text-[12px]">{{ $h->empleado?->nombre_completo ?? 'Sistema' }}</td>
                            </tr>
                        @endforeach
                    </table>
                </x-seccion-ot>
            @endif
        </div>
    </div>

    {{-- ── Barra de acciones fija abajo (como la referencia): siempre a mano sin volver arriba ── --}}
    <div class="barra-ot">
        <span class="muted text-[12px] mr-auto" wire:dirty>{{ __('ordenes.acciones.sin_guardar') }}</span>
        <a href="{{ route('ordenes.index') }}" wire:navigate class="btn">{{ __('ordenes.acciones.cancelar') }}</a>
        <button type="button" x-data="resumenOt" @click="guardar()" wire:loading.attr="disabled" wire:target="guardar" class="btn btn-primary">
            <span wire:loading.remove wire:target="guardar">{{ __('ordenes.acciones.guardar') }}</span>
            <span wire:loading wire:target="guardar">{{ __('ordenes.acciones.guardando') }}</span>
        </button>
    </div>

    {{-- ── Modal: Registro rápido de cliente y vehículo ── --}}
    @if ($modalAlta)
        <div class="modal-back" wire:transition wire:keydown.escape="$set('modalAlta', false)">
            <form class="modal" wire:submit="guardarAlta">
                <div class="modal-head">
                    <span>{{ $altaSoloVehiculo ? 'Agregar vehículo a '.$cli?->nombres : 'Registro Rápido de Cliente y Vehículo' }}</span>
                    <button type="button" wire:click="$set('modalAlta', false)" aria-label="Cerrar">✕</button>
                </div>
                <div class="p-4 space-y-4">
                    @if ($altaSoloVehiculo)
                        @if ($cli)
                            <div class="grid sm:grid-cols-2 gap-3">
                                <x-selector-convenio :cliente="$cli" class="sm:col-span-2" />
                            </div>
                        @endif
                    @else
                        @php $existente = $this->clienteExistente; @endphp
                        <fieldset>
                            <legend class="font-semibold mb-2">Cliente</legend>
                            <div class="grid sm:grid-cols-2 gap-3">
                                <x-campo label="Documento" :req="true" error="nuevo.numero_documento" class="sm:col-span-2">
                                    <div class="flex gap-1">
                                        <select class="inp w-28" wire:model.live="nuevo.tipo_documento">
                                            @foreach (\App\Models\Cliente::TIPOS_DOCUMENTO as $k => $v) <option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option> @endforeach
                                        </select>
                                        <input class="inp" wire:model.blur="nuevo.numero_documento" inputmode="numeric"
                                               placeholder="{{ $nuevo['tipo_documento'] === 'ruc' ? '13 dígitos' : ($nuevo['tipo_documento'] === 'cedula' ? '10 dígitos' : '') }}">
                                    </div>
                                </x-campo>
                                @if ($existente)
                                    <div class="sm:col-span-2 text-[12.5px] anim-aparece" wire:key="cliente-existente-{{ $existente->id }}">{{ __('convenios.cliente_existente', ['nombre' => $existente->nombres]) }}</div>
                                    <x-selector-convenio :cliente="$existente" class="sm:col-span-2" />
                                @else
                                    <x-campo label="Nombre / Razón social" :req="true" error="nuevo.nombres" class="sm:col-span-2">
                                        <input class="inp" wire:model="nuevo.nombres">
                                    </x-campo>
                                    <x-campo label="Teléfono WhatsApp" :req="true" error="nuevo.telefono">
                                        <input class="inp" wire:model="nuevo.telefono" inputmode="tel" placeholder="09XXXXXXXX">
                                    </x-campo>
                                    <x-campo label="Correo (opcional)" error="nuevo.email">
                                        <input type="email" class="inp" wire:model="nuevo.email">
                                    </x-campo>
                                    <x-campo label="Dirección (opcional)" error="nuevo.direccion" class="sm:col-span-2">
                                        <input class="inp" wire:model="nuevo.direccion">
                                    </x-campo>
                                    <x-selector-convenio model="nuevo.empresa_colaboradora_id" :convenios="$convenios" class="sm:col-span-2" />
                                @endif
                            </div>
                        </fieldset>
                    @endif
                    <fieldset>
                        <legend class="font-semibold mb-2">Vehículo</legend>
                        <div class="grid sm:grid-cols-3 gap-3">
                            <x-campo label="Placa" :req="true" error="nuevo.placa">
                                <input class="inp placa uppercase" wire:model="nuevo.placa" placeholder="PBA-4521">
                            </x-campo>
                            <x-campo label="Marca" :req="true" error="nuevo.marca">
                                <input class="inp" list="dl-marcas" wire:model.live.debounce.400ms="nuevo.marca" autocomplete="off">
                                <datalist id="dl-marcas">@foreach ($marcas as $m)<option value="{{ $m }}" wire:key="opt-{{ $m }}">@endforeach</datalist>
                            </x-campo>
                            <x-campo label="Modelo" :req="true" error="nuevo.modelo">
                                <input class="inp" list="dl-modelos" wire:model="nuevo.modelo" autocomplete="off">
                                <datalist id="dl-modelos">@foreach ($this->modelosSugeridos as $m)<option value="{{ $m }}" wire:key="opt-{{ $m }}">@endforeach</datalist>
                            </x-campo>
                            <x-campo label="Año" :req="true" error="nuevo.anio">
                                <input type="number" class="inp" wire:model="nuevo.anio" min="1950" max="{{ date('Y') + 1 }}">
                            </x-campo>
                            <x-campo label="Color" :req="true" error="nuevo.color">
                                <input class="inp" wire:model="nuevo.color">
                            </x-campo>
                            <x-campo label="Tipo de combustible" error="nuevo.tipo_combustible">
                                <select class="inp" wire:model="nuevo.tipo_combustible">
                                    @foreach (Vehiculo::COMBUSTIBLES as $k => $v) <option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option> @endforeach
                                </select>
                            </x-campo>
                        </div>
                        <p class="muted text-[12px] mt-2">VIN/chasis, motor y transmisión se completan luego en la ficha del vehículo.</p>
                    </fieldset>
                </div>
                <div class="modal-foot">
                    <span class="muted text-[12px] mr-auto" wire:dirty>Cambios sin guardar</span>
                    <button type="button" class="btn" wire:click="$set('modalAlta', false)">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="guardarAlta"><span wire:loading.remove wire:target="guardarAlta">Registrar y seleccionar</span><span wire:loading wire:target="guardarAlta">Guardando…</span></button>
                </div>
            </form>
        </div>
    @endif
</div>
