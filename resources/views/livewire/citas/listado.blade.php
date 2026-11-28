@php use App\Models\Cita; @endphp
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Citas / Solicitudes</h1>
            <div class="page-sub">Solicitudes desde el portal (QR) y citas registradas en recepción</div>
        </div>
        <x-boton variante="acento" icono="mas" wire:click="nueva" accion="nueva">Nueva cita (recepción)</x-boton>
    </div>


    <div class="panel">
        <div class="filtros">
                <select class="inp" wire:model.live="estado" aria-label="Estado">
                    <option value="abiertas">Pendientes y confirmadas</option>
                    @foreach (Cita::ESTADOS as $k => $v)<option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option>@endforeach
                    <option value="todas">Todas</option>
                </select>
                <input type="date" class="inp w-auto" wire:model.live="fecha" aria-label="Fecha deseada" title="Filtrar por fecha deseada">
                @if ($fecha)<button class="btn btn-sm" wire:click="$set('fecha', '')">Quitar fecha</button>@endif
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="estado,fecha" />
            <table class="tbl">
                <thead><tr><th>Solicitada</th><th>Fecha / franja deseada</th><th>Placa / Vehículo</th><th>Cliente</th><th>Motivo</th><th>Origen</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($citas as $c)
                    <tr wire:key="cita-{{ $c->id }}" data-fila="cita-{{ $c->id }}">
                        <td class="whitespace-nowrap muted">{{ $c->created_at->format('d/m/Y H:i') }}</td>
                        <td class="whitespace-nowrap"><strong>{{ $c->fecha_deseada->format('d/m/Y') }}</strong><div class="text-[12px]">{{ $c->franja }} · {{ $c->sede->nombre }}</div></td>
                        <td>
                            <span class="placa">{{ \App\Support\Placa::formatear($c->placa) }}</span>
                            <div class="muted text-[12px]">{{ $c->vehiculo ? $c->vehiculo->marca_modelo : 'No registrado' }}</div>
                        </td>
                        <td>{{ $c->cliente_nombre }}<div class="muted text-[12px]">{{ $c->cliente_telefono }}</div></td>
                        <td>{{ $c->motivo }}@if($c->observacion)<div class="muted text-[12px]">{{ \Illuminate\Support\Str::limit($c->observacion, 60) }}</div>@endif</td>
                        <td>{{ Cita::ORIGENES[$c->origen] }}</td>
                        <td>
                            <x-estado :estado="$c->estado" :labels="Cita::ESTADOS" />
                            @if ($c->orden)<div><a href="{{ route('ordenes.edit', $c->orden) }}" wire:navigate class="link text-[12px]">{{ $c->orden->codigo }}</a></div>@endif
                        </td>
                        <td class="acciones">
                            @if ($c->estado === 'pendiente')
                                <button class="btn btn-sm" wire:click="confirmar({{ $c->id }})">Confirmar</button>
                            @endif
                            @if (in_array($c->estado, ['pendiente', 'confirmada']))
                                <button class="btn btn-sm btn-primary" wire:click="convertir({{ $c->id }})">Convertir en OT</button>
                                <button class="btn btn-sm btn-danger" wire:click="cancelar({{ $c->id }})" wire:confirm="¿Cancelar esta cita?">Cancelar</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="8" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($citas->hasPages())<div class="panel-paginas">{{ $citas->links() }}</div>@endif
    </div>

    {{-- Izquierda: datos de la cita; derecha: calendario (solo fines de semana) y franjas con cupos. En móvil, una columna. --}}
    <x-modal model="modal" tamano="lg" submit="guardar" titulo="Nueva cita (recepción)">
        <div class="cita-modal form-alineado">
            <div class="space-y-1">
                <x-campo label="Placa" :req="true" error="form.placa"><div class="inp-con-icono"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input class="inp inp-placa" wire:model.live.blur="form.placa" x-filtro="'placa'" maxlength="8" placeholder="ABC-1234" autocomplete="off"></div></x-campo>
                <x-campo label="Nombre del cliente" :req="true" error="form.cliente_nombre"><input class="inp" wire:model="form.cliente_nombre" autocomplete="off"></x-campo>
                <x-campo label="Teléfono" :req="true" error="form.cliente_telefono"><input class="inp" wire:model="form.cliente_telefono" x-filtro="'digitos'" inputmode="tel" maxlength="10" placeholder="09XXXXXXXX" autocomplete="off"></x-campo>
                <x-campo label="Motivo / servicio" :req="true" error="form.motivo"><input class="inp" wire:model="form.motivo"></x-campo>
                <x-campo label="Observaciones" error="form.observacion"><textarea class="inp" rows="2" wire:model="form.observacion"></textarea></x-campo>
                @if ($sedes->count() > 1)
                    <x-campo :label="__('citas.sede')" :req="true" error="form.sede_id">
                        <select class="inp" wire:model="form.sede_id" x-on:change="$dispatch('cita-sede-cambio')">@foreach ($sedes as $s)<option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select>
                    </x-campo>
                @elseif ($sedes->isNotEmpty())
                    <div class="campo"><div class="lbl">{{ __('citas.sede') }}</div><div class="cita-sede"><x-icono nombre="sedes" :tamano="16" class="text-gris-500" />{{ $sedes->first()->nombre }}</div></div>
                @endif
            </div>
            <div>
                @if ($modal)
                    <x-selector-cita fecha="form.fecha_deseada" franja="form.hora_inicio" wire:key="selector-cita-panel" />
                @endif
            </div>
        </div>
        <x-slot:pie>
            <span class="muted text-[12px] mr-auto" wire:dirty>Cambios sin guardar</span>
            <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
            <x-boton-guardar accion="guardar" texto="Registrar cita" cargando="Guardando…"
                             x-bind:disabled="! $wire.$get('form.fecha_deseada') || ! $wire.$get('form.hora_inicio')" />
        </x-slot:pie>
    </x-modal>
</div>
