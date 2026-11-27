<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Órdenes de trabajo</h1>
            <div class="page-sub">Recepción, seguimiento y entrega de vehículos</div>
        </div>
        <x-boton variante="acento" icono="mas" :href="route('ordenes.create')">Nueva Orden de Trabajo</x-boton>
    </div>

    {{-- Tarjetas de resumen: número en azul con conteo ascendente (x-contador, 400 ms) y escalonado al cargar. --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4 escalonado">
        <div class="kpi"><div class="kpi-label">OT activas</div><div class="kpi-value" x-data x-contador="{{ $kpi['activas'] }}">{{ $kpi['activas'] }}</div></div>
        <div class="kpi"><div class="kpi-label">En proceso</div><div class="kpi-value" x-data x-contador="{{ $kpi['en_proceso'] }}">{{ $kpi['en_proceso'] }}</div></div>
        <div class="kpi"><div class="kpi-label">Listas para entrega</div><div class="kpi-value" x-data x-contador="{{ $kpi['listo_entrega'] }}">{{ $kpi['listo_entrega'] }}</div></div>
        <a href="{{ route('citas.index') }}" wire:navigate class="kpi block"><div class="kpi-label">Citas pendientes</div><div class="kpi-value" x-data x-contador="{{ $kpi['citas'] }}">{{ $kpi['citas'] }}</div></a>
    </div>

    <div class="panel">
        <div class="filtros">
                <div class="inp-con-icono inp-buscar"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input type="search" wire:model.live.debounce.300ms="buscar" class="inp" aria-label="Buscar orden"
                       placeholder="Buscar por placa, cédula/RUC, nombre o código OT"></div>
                <select wire:model.live="estado" class="inp" aria-label="Estado">
                    <option value="activas">Activas (no entregadas)</option>
                    @foreach (\App\Models\OrdenTrabajo::ESTADOS as $k => $v)
                        <option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option>
                    @endforeach
                    <option value="todas">Todas</option>
                </select>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar,estado" />
            <table class="tbl">
                <thead>
                <tr>
                    <th>Código OT</th>
                    <th>Ingreso</th>
                    <th>Placa / Vehículo</th>
                    <th>Cliente</th>
                    <th>Técnico</th>
                    <th class="num">Total</th>
                    <th>Estado</th>
                    <th>Cobro</th>
                    <th class="acciones">Acciones</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($ordenes as $o)
                    <tr wire:key="ot-{{ $o->id }}">
                        <td><a href="{{ route('ordenes.edit', $o) }}" wire:navigate class="link font-semibold whitespace-nowrap">{{ $o->codigo }}</a></td>
                        <td class="whitespace-nowrap">{{ $o->fecha_ingreso->format('d/m/Y H:i') }}</td>
                        <td>
                            <span class="placa">{{ $o->vehiculo->placa_formateada }}</span>
                            <div class="muted text-[12px]">{{ $o->vehiculo->marca_modelo }}</div>
                        </td>
                        <td>
                            {{ $o->cliente->nombres }}
                            <div class="muted text-[12px]">{{ $o->cliente->numero_documento }}</div>
                        </td>
                        <td>{{ $o->tecnico?->nombre_completo ?? '—' }}</td>
                        <td class="num">{{ \App\Support\Dinero::mostrar($o->total) }}@unless ($o->incluye_iva)<div class="muted text-[11.5px]">{{ __('ordenes.resumen.sin_iva') }}</div>@endunless</td>
                        <td>
                            @php $opciones = $o->estadosElegibles(auth()->user()); @endphp
                            @if (count($opciones) > 1)
                                {{-- Solo el estado actual y las transiciones permitidas (config/taller.php). --}}
                                <select class="inp w-[160px] badge st-{{ $o->estado }}"
                                        wire:key="est-{{ $o->id }}-{{ $o->estado }}-{{ $version }}"
                                        wire:change="cambiarEstado({{ $o->id }}, $event.target.value)" aria-label="Estado de {{ $o->codigo }}">
                                    @foreach ($opciones as $k)
                                        <option value="{{ $k }}" wire:key="est-{{ $o->id }}-{{ $k }}" @selected($o->estado === $k)>{{ \App\Models\OrdenTrabajo::ESTADOS[$k] }}</option>
                                    @endforeach
                                </select>
                            @else
                                <x-estado :estado="$o->estado" />
                            @endif
                        </td>
                        <td>
                            <x-estado :estado="$o->estado_cobro" tipo="cobro" />
                            @if ($o->forma_cobro)<div class="muted text-[11.5px]">{{ \App\Models\OrdenTrabajo::etiquetaFormaCobro($o->forma_cobro) }}</div>@endif
                        </td>
                        <td class="acciones">
                            {{-- TODO FACTURACION: aquí irá la acción de facturar la OT (módulo diferido). Hoy solo avisa, sin ir al servidor. --}}
                            <x-boton variante="secundario" tamano="sm" icono="documento" data-facturar :data-mensaje="__('ordenes.acciones.facturacion_proximamente')"
                                     x-data x-on:click="Taller.toast({ mensaje: $el.dataset.mensaje, tipo: 'info' })">{{ __('ordenes.acciones.facturar') }}</x-boton>
                            <x-boton tamano="sm" :href="route('ordenes.edit', $o)">{{ __('ordenes.acciones.ver_editar') }}</x-boton>
                            <x-boton-etiqueta :vehiculo="$o->vehiculo_id" class="btn-sm" />
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="9" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($ordenes->hasPages())
            <div class="panel-paginas">{{ $ordenes->links() }}</div>
        @endif
    </div>

    <x-modal model="entregaPendienteId" tamano="sm" cerrar="cancelarEntrega" titulo="Entregar con cobro pendiente">
        @if ($porEntregar)
        <div class="space-y-2">
                    <p>La orden <strong>{{ $porEntregar->codigo }}</strong> tiene el cobro pendiente ({{ \App\Support\Dinero::mostrar($porEntregar->total) }}).</p>
                    <p class="muted text-[12.5px]">Puede entregarla igual; el cobro seguirá pendiente hasta que se registre en la orden.</p>
                </div>
        @endif
        <x-slot:pie>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <button type="button" class="btn btn-primary" wire:click="confirmarEntrega" wire:loading.attr="disabled" wire:target="confirmarEntrega">Entregar de todas formas</button>
                </x-slot:pie>
    </x-modal>
</div>
