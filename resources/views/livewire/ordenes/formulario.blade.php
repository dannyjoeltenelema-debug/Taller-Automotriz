@php
    use App\Enums\TipoDescuento;
    use App\Models\OrdenTrabajo;
    use App\Support\Dinero;
    $t = $this->totales;
    $cli = $this->cliente;
    $veh = $this->vehiculo;
    $sede = $sedes->firstWhere('id', $sede_id);
    // Numeración corrida: la sección Descuento solo existe con empresa colaboradora.
    $sig = $presupuesto['aplica'] ? 1 : 0;
@endphp
<div>
    <div class="pagina-cab">
        <div class="min-w-0">
            <div class="page-sub"><a href="{{ route('ordenes.index') }}" wire:navigate class="link">Órdenes de trabajo</a> /</div>
            <h1 class="page-title">
                @if ($orden)
                    Orden {{ $orden->codigo }} <x-estado :estado="$orden->estado" class="align-middle ml-1" />
                @else
                    Nueva orden de trabajo
                @endif
            </h1>
            @if ($cita_id)<div class="page-sub">Convirtiendo la cita #{{ $cita_id }} en orden de trabajo.</div>@endif
            {{-- Una sola sede: texto. Varias: selector con la del usuario preseleccionada. --}}
            @if ($sedes->count() > 1)
                <label class="page-sub flex flex-wrap items-center gap-2 mt-1">{{ __('ordenes.campos.sede') }}:
                    <select class="inp inp-sm w-auto" wire:model="sede_id" aria-label="{{ __('ordenes.campos.sede') }}">
                        @foreach ($sedes as $s) <option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}{{ $s->direccion ? ' — '.$s->direccion : '' }}</option> @endforeach
                    </select>
                </label>
            @elseif ($sede)
                <div class="page-sub" data-sede>{{ __('ordenes.campos.sede_texto', ['nombre' => $sede->nombre]) }}{{ $sede->direccion ? ' — '.$sede->direccion : '' }}</div>
            @endif
            @error('sede_id') <div class="err">{{ $message }}</div> @enderror
        </div>
        @if ($orden)
            <a href="{{ route('ordenes.pdf', $orden) }}" target="_blank" class="btn">{{ __('ordenes.acciones.imprimir') }}</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-err mb-3">Revise los campos marcados ({{ $errors->count() }}).</div>
    @endif

    <div class="space-y-3 min-w-0">

        {{-- ── Cliente y vehículo ── --}}
        <x-seccion-ot id="ot-seccion-cliente" :numero="1" :titulo="__('ordenes.secciones.cliente.titulo')" :ayuda="__('ordenes.secciones.cliente.ayuda')">
            @if (! $cli)
                {{-- Cierra la lista al hacer clic fuera; solo va al servidor si había texto. --}}
                <div class="relative" x-data @click.outside="$wire.buscarCliente !== '' && $wire.set('buscarCliente', '')">
                    <label class="lbl" for="ot-buscar-cliente">Buscar cliente registrado <span class="req">*</span></label>
                    <div class="flex flex-wrap sm:flex-nowrap gap-2">
                        <div class="inp-con-icono flex-1 min-w-0"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input type="search" id="ot-buscar-cliente" class="inp" wire:model.live.debounce.300ms="buscarCliente" placeholder="Cédula/RUC, nombre o placa" autofocus autocomplete="off"></div>
                        <button type="button" class="btn" @click="$dispatch('abrir-registro-rapido', { texto: $wire.buscarCliente })">+ Nuevo Cliente / Auto</button>
                    </div>
                    @if (mb_strlen(trim($buscarCliente)) >= 2)
                        <div class="dropdown">
                            @forelse ($this->resultadosCliente as $r)
                                <button type="button" wire:click="seleccionarCliente({{ $r->id }})" wire:key="rc-{{ $r->id }}">
                                    <strong>{{ $r->nombres }}</strong> <span class="muted">· {{ $r->numero_documento }}</span>
                                    <div class="muted text-[12px]">
                                        @foreach ($r->vehiculos as $v) <span wire:key="rcv-{{ $v->id }}"><span class="placa">{{ $v->placa_formateada }}</span> {{ $v->marca_modelo }}@if(! $loop->last), @endif</span> @endforeach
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
                <div class="space-y-3">
                    <div class="flex flex-wrap justify-between gap-2 border border-[var(--c-border)] rounded-[6px] p-2 bg-gris-50">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $cli->nombres }}</div>
                            <div class="muted text-[12.5px]">
                                {{ \App\Models\Cliente::TIPOS_DOCUMENTO[$cli->tipo_documento] }} {{ $cli->numero_documento }} · Tel. {{ $cli->telefono }}
                                @if ($cli->email) · {{ $cli->email }} @endif
                            </div>
                            <div class="text-[12.5px] mt-1">{{ __('convenios.etiqueta') }}:
                                @if ($cli->empresaColaboradora) <strong>{{ $cli->empresaColaboradora->nombre }}</strong>
                                @else <span class="muted">{{ __('convenios.no_aplica') }}</span> @endif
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
                                    <option value="{{ $v->id }}" wire:key="vo-{{ $v->id }}">{{ $v->placa_formateada }} · {{ $v->descripcion }} · {{ $v->color }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                        <button type="button" class="btn" x-data @click="$dispatch('abrir-registro-rapido', { clienteId: {{ $cli->id }} })">+ Otro vehículo</button>
                    </div>
                </div>
            @endif
        </x-seccion-ot>

        {{-- ── Recepción ── --}}
        <x-seccion-ot id="ot-seccion-recepcion" :numero="2" :titulo="__('ordenes.secciones.recepcion.titulo')" :ayuda="__('ordenes.secciones.recepcion.ayuda')">
            <x-slot:acciones>
                <x-boton-etiqueta :vehiculo="$veh" :texto="__('vehiculos.etiqueta.boton_ot')" wire:key="etiqueta-{{ $veh?->id ?? 'sin' }}" />
            </x-slot:acciones>
            <div class="grid sm:grid-cols-2 gap-3 mb-3">
                <x-campo :label="__('ordenes.campos.kilometraje')" :req="true" error="kilometraje_ingreso">
                    <input type="number" min="0" inputmode="numeric" class="inp" wire:model.live.debounce.500ms="kilometraje_ingreso" placeholder="{{ __('ordenes.campos.kilometraje_placeholder') }}">
                    @if ($veh?->kilometraje_actual)<div class="muted text-[11.5px]">{{ __('ordenes.campos.ultimo_km', ['km' => number_format($veh->kilometraje_actual, 0, ',', '.')]) }}</div>@endif
                </x-campo>
                <x-campo :label="__('ordenes.campos.proximo_km')" error="proximo_kilometraje">
                    <div class="flex gap-1">
                        <input type="number" min="0" inputmode="numeric" class="inp" wire:model.live.blur="proximo_kilometraje">
                        <button type="button" class="btn" title="{{ __('ordenes.campos.recalcular') }}" aria-label="{{ __('ordenes.campos.recalcular') }}" wire:click="recalcularProximo(true)">↺</button>
                    </div>
                    <div class="muted text-[11.5px]">{{ __('ordenes.campos.proximo_ayuda', ['intervalo' => number_format($veh?->intervaloKm() ?? config('taller.intervalo_mantenimiento_km'), 0, ',', '.')]) }}</div>
                </x-campo>
            </div>
            {{-- Estado en Alpine (entangle diferido): marcar y escribir no van al servidor. wire:ignore evita que el morph
                 de Livewire pise lo que el usuario está editando; los errores se pintan debajo, fuera de esta zona. --}}
            <div class="grid lg:grid-cols-2 gap-3 items-stretch" wire:ignore
                 x-data="checklistRecepcion({
                    items: $wire.entangle('checklist'),
                    obs: $wire.entangle('observaciones_recepcion'),
                    nombreMax: {{ (int) config('taller.ordenes.checklist.nombre_max') }},
                    itemsMax: {{ (int) config('taller.ordenes.checklist.items_max') }},
                    textos: @js([
                        'vacio' => __('ordenes.recepcion.error_vacio'),
                        'html' => __('ordenes.recepcion.error_html'),
                        'largo' => __('ordenes.recepcion.error_largo', ['max' => config('taller.ordenes.checklist.nombre_max')]),
                        'total' => __('ordenes.recepcion.error_total', ['max' => config('taller.ordenes.checklist.items_max')]),
                        'quitar' => __('ordenes.recepcion.quitar_item'),
                        'eliminado' => __('ordenes.recepcion.item_eliminado'),
                        'deshacer' => __('ordenes.deshacer'),
                    ]),
                    puedeBorrar: @js($puedeBorrarCatalogo),
                 })">
                <div class="flex flex-col">
                    <label class="lbl" for="ot-observaciones">{{ __('ordenes.recepcion.observaciones') }}</label>
                    <textarea id="ot-observaciones" class="inp chk-obs" x-model="obs" x-vinetas maxlength="2000" placeholder="{{ __('ordenes.recepcion.observaciones_placeholder') }}"></textarea>
                </div>
                <div class="flex flex-col min-w-0">
                    <span class="lbl" id="ot-checklist-titulo">{{ __('ordenes.recepcion.checklist') }}</span>
                    <div class="chk-lista" role="group" aria-labelledby="ot-checklist-titulo">
                        <template x-for="(it, i) in items" :key="i + '|' + it.nombre">
                            <div class="chk-fila con-al-pasar" role="checkbox" tabindex="0" :aria-checked="it.ok ? 'true' : 'false'" :class="saliendo(it) && 'saliendo'"
                                 @click="alternar(i)" @keydown.space.prevent="alternar(i)" @keydown.enter.prevent="alternar(i)">
                                <input type="checkbox" class="chk-caja" tabindex="-1" aria-hidden="true" :checked="it.ok">
                                <div class="min-w-0 flex-1">
                                    <span class="break-words" x-text="it.nombre"></span>
                                    {{-- Notas por ítem de OT antiguas: solo lectura. --}}
                                    <div x-show="it.nota" class="muted text-[11.5px]" x-text="@js(__('ordenes.recepcion.nota')) + ': ' + it.nota"></div>
                                </div>
                                {{-- Borrado rápido del catálogo (permiso de catálogos): sin modal, con "Deshacer" en el toast. --}}
                                <template x-if="puedeBorrar && ! it.manual">
                                    <button type="button" class="chk-quitar al-pasar" data-borrar-checklist @click.stop="borrar(it)" @keydown.stop
                                            :aria-label="textos.quitar.replace(':nombre', it.nombre)" :title="textos.quitar.replace(':nombre', it.nombre)">
                                        <x-icono nombre="cerrar" :tamano="14" />
                                    </button>
                                </template>
                            </div>
                        </template>
                        <div x-show="items.length === 0" class="chk-fila muted cursor-default">{{ __('ordenes.recepcion.sin_items') }}</div>
                    </div>
                    <div class="flex gap-2 mt-2">
                        <input type="text" class="inp" x-model="nuevo" maxlength="{{ (int) config('taller.ordenes.checklist.nombre_max') }}" autocomplete="off" data-checklist-nuevo
                               aria-label="{{ __('ordenes.recepcion.nuevo_etiqueta') }}" placeholder="{{ __('ordenes.recepcion.nuevo_placeholder') }}"
                               @keydown.enter.prevent="agregar()" @input="error = ''">
                        <button type="button" class="btn" @click="agregar()">{{ __('ordenes.recepcion.agregar') }}</button>
                    </div>
                    <div class="err" x-show="error" x-cloak x-text="error" role="alert"></div>
                    <div class="muted text-[11.5px] mt-1" x-show="items.length">{{ __('ordenes.recepcion.checklist_ayuda') }}</div>
                </div>
            </div>
            @error('observaciones_recepcion') <div class="err">{{ $message }}</div> @enderror
            @foreach (collect($errors->get('checklist'))->merge(collect($errors->get('checklist.*'))->flatten())->unique() as $msg)
                <div class="err" wire:key="chk-err-{{ $loop->index }}">{{ $msg }}</div>
            @endforeach
        </x-seccion-ot>

        {{-- ── Presupuesto ── --}}
        <x-seccion-ot id="ot-seccion-presupuesto" :numero="3" :titulo="__('ordenes.secciones.presupuesto.titulo')" :ayuda="__('ordenes.secciones.presupuesto.ayuda')">
            {{-- Botones + tabla en Alpine sobre $wire.items: agregar, editar, quitar y recalcular sin ir al servidor.
                 El catálogo (caché de Catalogos, invalidada al guardar un servicio) llega una vez con la página.
                 "+ Agregar ítem libre" se deshabilita (en el navegador) mientras haya un ítem libre incompleto. --}}
            <div class="space-y-3" wire:ignore
                 x-data="presupuestoOt({
                    servicios: @js($servicios->map(fn ($s) => ['id' => $s->id, 'nombre' => $s->nombre, 'destacado' => $s->destacado, 'precio' => Dinero::r($s->precio_referencial)])->values()),
                    componente: @js($this->getId()),
                    textos: @js([
                        'descripcion' => __('ordenes.presupuesto.descripcion_requerida'),
                        'descripcion_corta' => __('ordenes.presupuesto.descripcion_corta'),
                        'cantidad' => __('ordenes.presupuesto.cantidad_entera'),
                        'precio' => __('ordenes.presupuesto.precio_mayor_cero'),
                        'quitar_servicio' => __('ordenes.presupuesto.quitar_servicio'),
                        'servicio_eliminado' => __('ordenes.presupuesto.servicio_eliminado'),
                        'deshacer' => __('ordenes.deshacer'),
                    ]),
                    puedeBorrar: @js($puedeBorrarCatalogo),
                 })"
                 x-on:ot-intento-guardar.window="intento = true">
                {{-- Todos los servicios del catálogo, más usados primero (un servicio nuevo, con 0 usos, también se agrega). --}}
                <div x-show="servicios.length">
                    <span class="lbl">{{ __('ordenes.presupuesto.servicios') }} <span class="muted font-normal">· {{ __('ordenes.presupuesto.servicios_ayuda') }}</span></span>
                    <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-2">
                        <template x-for="s in servicios" :key="s.id">
                            <div class="relative con-al-pasar" :class="saliendo(s) && 'saliendo'">
                                <button type="button" class="btn-destacado w-full" :class="agregado(s) && 'btn-destacado-activo'" @click="agregar(s)" :aria-pressed="agregado(s) ? 'true' : 'false'">
                                    <span class="min-w-0 truncate" x-text="s.nombre" :title="s.nombre"></span>
                                    <span class="tag-destacado" x-show="s.destacado">{{ __('catalogos.destacado') }}</span>
                                    <span class="chip-precio" x-text="precio(s)"></span>
                                </button>
                                {{-- × del catálogo: hermano del botón (no lo agrega a la orden); "Deshacer" en el toast. --}}
                                <template x-if="puedeBorrar">
                                    <button type="button" class="chip-borrar al-pasar" data-borrar-servicio @click.stop.prevent="borrarServicio(s)"
                                            :aria-label="textos.quitar_servicio.replace(':nombre', s.nombre)" :title="textos.quitar_servicio.replace(':nombre', s.nombre)">
                                        <x-icono nombre="cerrar" :tamano="12" />
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
                <div>
                    {{-- El title va en el contenedor: un botón deshabilitado no muestra tooltip en todos los navegadores. --}}
                    <span class="inline-block" :title="libreIncompleta ? @js(__('ordenes.presupuesto.libre_incompleto')) : ''">
                        <button type="button" class="btn chip-libre" data-agregar-libre @click="agregarLibre()" :disabled="libreIncompleta" :aria-disabled="libreIncompleta ? 'true' : 'false'">{{ __('ordenes.presupuesto.agregar_libre') }}</button>
                    </span>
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
                                        <input type="text" class="inp h-[28px]" :class="falta(i, 'descripcion') && 'inp-error'" x-model="it.descripcion" @blur="tocar(i, 'descripcion')" maxlength="255" placeholder="{{ __('ordenes.presupuesto.descripcion_placeholder') }}" aria-label="{{ __('ordenes.presupuesto.descripcion') }}">
                                        <div class="err" x-show="mensaje(i, 'descripcion') || error(i, 'servicio_id')" x-text="mensaje(i, 'descripcion') || error(i, 'servicio_id')"></div>
                                    </td>
                                    <td><span class="tipo-linea" x-text="it.tipo === 'servicio_fijo' ? @js(__('ordenes.presupuesto.tipos.servicio_fijo')) : @js(__('ordenes.presupuesto.tipos.libre'))"></span></td>
                                    <td>
                                        <input type="text" inputmode="decimal" class="inp h-[28px] text-right" :class="falta(i, 'cantidad') && 'inp-error'" x-model="it.cantidad" @blur="tocar(i, 'cantidad')" @change="it.cantidad = String(it.cantidad).trim().replace(',', '.')" aria-label="{{ __('ordenes.presupuesto.cantidad') }}">
                                        <div class="err" x-show="mensaje(i, 'cantidad')" x-text="mensaje(i, 'cantidad')"></div>
                                    </td>
                                    <td>
                                        <input type="text" inputmode="decimal" class="inp h-[28px] text-right" :class="falta(i, 'precio_unitario') && 'inp-error'" x-filtro="'decimal'" maxlength="10" x-model="it.precio_unitario" @blur="tocar(i, 'precio_unitario')" placeholder="0.00" aria-label="{{ __('ordenes.presupuesto.precio_unitario') }}">
                                        <div class="err" x-show="mensaje(i, 'precio_unitario')" x-text="mensaje(i, 'precio_unitario')"></div>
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
        </x-seccion-ot>

        {{-- ── Descuento: solo si el cliente pertenece a una empresa colaboradora ── --}}
        @if ($presupuesto['aplica'])
            <x-seccion-ot id="ot-seccion-descuento" :numero="4" wire:key="ot-seccion-descuento"
                :titulo="$presupuesto['convenio'] ? __('ordenes.secciones.descuento.titulo_empresa', ['empresa' => $presupuesto['convenio']]) : __('ordenes.secciones.descuento.titulo')"
                :ayuda="__('ordenes.secciones.descuento.ayuda')">
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2" x-data="descuentoOt" role="radiogroup" aria-label="{{ __('ordenes.secciones.descuento.titulo') }}">
                    @foreach (TipoDescuento::cases() as $tipo)
                        <label class="opcion-casilla" wire:key="desc-{{ $tipo->value }}">
                            <input type="checkbox" role="radio" class="chk-casilla" @checked($descuento_tipo === $tipo->value) :checked="tipo === @js($tipo->value)" :aria-checked="tipo === @js($tipo->value) ? 'true' : 'false'"
                                   @change="elegir(@js($tipo->value)); $el.checked = true">
                            <span>{{ $tipo->etiqueta() }}</span>
                        </label>
                    @endforeach
                    <label class="flex items-center gap-2" x-show="tipo === 'porcentaje'" x-cloak>
                        <span class="sr-only">{{ __('ordenes.descuento.porcentaje') }}</span>
                        <input type="text" inputmode="decimal" class="inp w-24 text-right" x-ref="porcentaje" x-filtro="'decimal'" maxlength="6" wire:model="descuento_porcentaje">
                        <span>%</span> <span class="muted text-[12px]">{{ __('ordenes.descuento.porcentaje_ayuda') }}</span>
                    </label>
                    <span class="muted text-[12px]" x-show="tipo === 'rol'" x-cloak>{{ __('ordenes.descuento.rol_ayuda') }}</span>
                </div>
                @error('descuento_tipo') <div class="err">{{ $message }}</div> @enderror
                @error('descuento_porcentaje') <div class="err">{{ $message }}</div> @enderror
            </x-seccion-ot>
        @endif

        {{--
         | ── Resumen en dos columnas desde 1024 px: a la izquierda "Asignación y cobro" (técnico, estado y forma de cobro),
         | a la derecha "Totales" (IVA, subtotal, descuento, IVA y TOTAL). En móvil, primero los totales. El estado de la OT
         | no se edita aquí (nace "Recibido"; cambia desde el listado).
        --}}
        <x-seccion-ot id="ot-seccion-resumen" :numero="4 + $sig" :titulo="__('ordenes.secciones.resumen.titulo')" :ayuda="__('ordenes.secciones.resumen.ayuda')">
            <div class="resumen-ot">
                {{-- Asignación y cobro. Técnico: solo el nombre, sin especialidad. --}}
                <div class="resumen-caja resumen-asignacion" data-resumen-tecnico>
                    <div class="resumen-caja-titulo">{{ __('ordenes.resumen.asignacion') }}</div>
                    <x-campo :label="__('ordenes.campos.tecnico')" error="tecnico_id">
                        <select class="inp" wire:model="tecnico_id">
                            <option value="">{{ __('ordenes.campos.sin_asignar') }}</option>
                            @foreach ($tecnicos as $tec)
                                <option value="{{ $tec->id }}" wire:key="tec-{{ $tec->id }}">{{ $tec->nombre_completo }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                    @if ($this->requiereAsesor)
                        {{-- Solo un usuario sin empleado vinculado: asesor_id es obligatorio y él no es empleado. --}}
                        <x-campo :label="__('ordenes.campos.asesor')" :req="true" error="asesor_id">
                            <select class="inp" wire:model="asesor_id">
                                <option value="">{{ __('ordenes.campos.seleccione') }}</option>
                                @foreach ($this->asesores as $as)
                                    <option value="{{ $as->id }}" wire:key="as-{{ $as->id }}">{{ $as->nombre_completo }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                    @endif

                    {{-- Cobro: segmentado Pendiente | Pagado (diferido, 0 peticiones). Pendiente deja la forma de cobro
                         deshabilitada y en "—" (null en $wire); Pagado la exige y se enciende con una transición suave. --}}
                    <div class="resumen-cobro" data-resumen-cobro x-data x-on:segmentado-cambio="if ($event.detail.valor !== @js(OrdenTrabajo::COBRO_PAGADO)) $wire.forma_cobro = null">
                        <div>
                            <span class="lbl" id="ot-cobro-estado">{{ __('ordenes.cobro.estado') }}</span>
                            <x-segmentado modelo="estado_cobro" :valor="$estado_cobro" :opciones="__('ordenes.cobro.estados')" :etiqueta="__('ordenes.cobro.estado')" :bloque="true" />
                            @error('estado_cobro') <div class="err">{{ $message }}</div> @enderror
                        </div>
                        <div class="cobro-forma" :class="$wire.estado_cobro !== @js(OrdenTrabajo::COBRO_PAGADO) && 'cobro-forma-apagada'">
                            <x-campo :label="__('ordenes.cobro.forma')" error="forma_cobro">
                                <select class="inp" wire:model="forma_cobro" data-forma-cobro @disabled($estado_cobro !== OrdenTrabajo::COBRO_PAGADO) x-bind:disabled="$wire.estado_cobro !== @js(OrdenTrabajo::COBRO_PAGADO)">
                                    <option value="">—</option>
                                    @foreach ($formasCobro as $k)
                                        <option value="{{ $k }}" wire:key="fc-{{ $k }}">{{ in_array($k, OrdenTrabajo::FORMAS_COBRO, true) ? OrdenTrabajo::etiquetaFormaCobro($k) : __('ordenes.forma_anterior', ['forma' => OrdenTrabajo::etiquetaFormaCobro($k)]) }}</option>
                                    @endforeach
                                </select>
                            </x-campo>
                        </div>
                    </div>
                </div>

                {{-- Totales en vivo desde $wire (Alpine): solo para mostrar. El primer pintado viene del servidor. --}}
                <div class="resumen-caja resumen-totales">
                    <div class="resumen-caja-titulo">{{ __('ordenes.resumen.totales') }}</div>
                    <div wire:ignore x-data="resumenOt({
                            requiereAsesor: @js($this->requiereAsesor), nombresFaltantes: @js(__('ordenes.resumen.faltantes')),
                            textosDescuento: @js(['ninguno' => __('ordenes.resumen.descuento'), 'rol' => __('ordenes.descuento.linea_rol'), 'porcentaje' => __('ordenes.descuento.linea_porcentaje', ['porcentaje' => '__P__'])]),
                         })" data-resumen-totales>
                        {{-- Interruptor de IVA: local (x-model sobre $wire, diferido); el servidor lo respeta al guardar. --}}
                        <label class="switch-ot mb-2">
                            <input type="checkbox" role="switch" class="sr-only peer" x-model="$wire.incluye_iva" @checked($incluye_iva)>
                            <span class="switch-ot-pista" aria-hidden="true"><span class="switch-ot-perilla"></span></span>
                            <span x-text="@js(__('ordenes.resumen.incluir_iva', ['porcentaje' => '__P__'])).replace('__P__', porcentaje(p.iva))">{{ __('ordenes.resumen.incluir_iva', ['porcentaje' => Dinero::porcentajeLegible($t['porcentaje_iva'])]) }}</span>
                        </label>
                        <table class="tbl tbl-resumen">
                            <tbody>
                                <tr><td>{{ __('ordenes.resumen.subtotal') }}</td><td class="num" x-text="mostrar(t.subtotal)">{{ Dinero::mostrar($t['subtotal']) }}</td></tr>
                                <tr data-linea-descuento><td x-text="lineaDescuento">{{ $orden?->etiquetaDescuento() ?? __('ordenes.resumen.descuento') }}</td><td class="num" x-text="(t.descuento > 0 ? '− ' : '') + mostrar(t.descuento)">{{ Dinero::mostrar($t['descuento']) }}</td></tr>
                                <tr>
                                    <td x-text="t.conIva ? @js(__('ordenes.resumen.iva', ['porcentaje' => '__P__'])).replace('__P__', porcentaje(p.iva)) : @js(__('ordenes.resumen.sin_iva'))">{{ $incluye_iva ? __('ordenes.resumen.iva', ['porcentaje' => Dinero::porcentajeLegible($t['porcentaje_iva'])]) : __('ordenes.resumen.sin_iva') }}</td>
                                    <td class="num" x-text="mostrar(t.iva)">{{ Dinero::mostrar($t['iva']) }}</td>
                                </tr>
                                <tr class="fila-total"><td>{{ __('ordenes.resumen.total') }}</td><td class="num total-ot" x-text="mostrar(t.total)">{{ Dinero::mostrar($t['total']) }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- 4. Lo que falta para guardar: al final, sobre la barra de guardar. --}}
            <div wire:ignore x-data="resumenOt({ requiereAsesor: @js($this->requiereAsesor), nombresFaltantes: @js(__('ordenes.resumen.faltantes')) })">
                <div class="aviso-falta" x-show="faltan" x-cloak data-resumen-falta>
                    <x-icono nombre="alerta" :tamano="16" />
                    <span x-text="@js(__('ordenes.resumen.falta', ['campos' => '__C__'])).replace('__C__', faltan)"></span>
                </div>
            </div>
        </x-seccion-ot>

        @if ($historial->isNotEmpty())
            <x-seccion-ot id="ot-seccion-historial" :titulo="__('ordenes.secciones.historial.titulo')">
                <table class="tbl">
                    @foreach ($historial as $h)
                        <tr wire:key="hist-{{ $h->id }}">
                            <td class="whitespace-nowrap muted">{{ $h->created_at->format('d/m/Y H:i') }}</td>
                            <td><x-estado :estado="$h->estado_nuevo" /></td>
                            <td class="muted text-[12px]">{{ $h->empleado?->nombre_completo ?? 'Sistema' }}</td>
                        </tr>
                    @endforeach
                </table>
            </x-seccion-ot>
        @endif
    </div>

    {{-- ── Barra de acciones fija abajo: siempre a mano ── --}}
    <div class="barra-ot" x-data="barraOt">
        <span class="muted text-[12px] mr-auto" wire:dirty>{{ __('ordenes.acciones.sin_guardar') }}</span>
        <a href="{{ route('ordenes.index') }}" wire:navigate class="btn">{{ __('ordenes.acciones.cancelar') }}</a>
        <button type="button" @click="guardar()" wire:loading.attr="disabled" wire:target="guardar" class="btn btn-primary">
            <span wire:loading.remove wire:target="guardar">{{ __('ordenes.acciones.guardar') }}</span>
            <span wire:loading wire:target="guardar">{{ __('ordenes.acciones.guardando') }}</span>
        </button>
    </div>

    <livewire:ordenes.registro-rapido :inicial="$altaInicial" wire:key="registro-rapido" />
</div>
