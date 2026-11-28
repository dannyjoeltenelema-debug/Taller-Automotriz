<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Clientes</h1>
            <div class="page-sub">Personas y empresas propietarias de vehículos</div>
        </div>
        <x-boton variante="acento" icono="mas" wire:click="nuevo" accion="nuevo">Nuevo cliente</x-boton>
    </div>

    <div class="panel">
        <div class="filtros">
            <div class="inp-con-icono inp-buscar"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input type="search" class="inp" aria-label="Buscar cliente" wire:model.live.debounce.300ms="buscar" placeholder="Buscar por cédula/RUC, nombre o placa"></div>
            <span class="filtros-total">{{ $clientes->total() }} registros</span>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar" />
            <table class="tbl">
                <thead><tr><th>Nombre / Razón social</th><th>Documento</th><th>Teléfono</th><th>Correo</th><th>Empresa colaboradora</th><th>Vehículos</th><th class="num">OT</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($clientes as $c)
                    <tr wire:key="cli-{{ $c->id }}" data-fila="cli-{{ $c->id }}">
                        <td class="font-medium">{{ $c->nombres }}</td>
                        <td class="whitespace-nowrap"><span class="muted">{{ \App\Models\Cliente::TIPOS_DOCUMENTO[$c->tipo_documento] }}</span> {{ $c->numero_documento }}</td>
                        <td class="whitespace-nowrap">{{ $c->telefono }}</td>
                        <td>{{ $c->email ?? '—' }}</td>
                        <td>{{ $c->empresaColaboradora?->nombre ?? __('convenios.no_aplica') }}</td>
                        <td>
                            @foreach ($c->vehiculos as $v)
                                <a wire:key="cli-{{ $c->id }}-veh-{{ $v->id }}" href="{{ route('vehiculos.show', $v) }}" wire:navigate class="link placa">{{ $v->placa_formateada }}</a>@if(! $loop->last), @endif
                            @endforeach
                        </td>
                        <td class="num">{{ $c->ordenes_count }}</td>
                        <td class="acciones">
                            <button class="btn btn-sm" wire:click="ver({{ $c->id }})">{{ __('clientes.acciones.ver') }}</button>
                            @can('clientes.editar')<button class="btn btn-sm" wire:click="editar({{ $c->id }})">{{ __('clientes.acciones.editar') }}</button>@endcan
                            @can('vehiculos.crear')<a class="btn btn-sm" href="{{ route('vehiculos.create', ['cliente' => $c->id]) }}" wire:navigate>{{ __('clientes.acciones.vehiculo') }}</a>@endcan
                            @can('delete', \App\Models\Cliente::class)<button class="btn btn-sm btn-texto-peligro" wire:click="confirmarEliminar({{ $c->id }})">{{ __('clientes.acciones.eliminar') }}</button>@endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="8" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($clientes->hasPages())<div class="panel-paginas">{{ $clientes->links() }}</div>@endif
    </div>

    <x-modal model="verId" tamano="lg" :titulo="__('clientes.ver.titulo')" :fuera="true">
        @if ($d = $this->detalle)
            @php($cv = $d['cliente'])
            <x-slot:cabecera>{{ $cv->nombres }}</x-slot:cabecera>
            <div class="space-y-4">
                <section>
                    <div class="lbl">{{ __('clientes.ver.datos') }}</div>
                    <table class="tbl">
                        <tr><td class="muted w-44">{{ __('clientes.ver.documento') }}</td><td>{{ \App\Models\Cliente::TIPOS_DOCUMENTO[$cv->tipo_documento] }} {{ $cv->numero_documento }}</td></tr>
                        <tr><td class="muted">{{ __('clientes.ver.telefono') }}</td><td>{{ $cv->telefono }}</td></tr>
                        <tr><td class="muted">{{ __('clientes.ver.correo') }}</td><td>{{ $cv->email ?? '—' }}</td></tr>
                        <tr><td class="muted">{{ __('clientes.ver.direccion') }}</td><td>{{ $cv->direccion ?: '—' }}</td></tr>
                        <tr><td class="muted">{{ __('convenios.etiqueta') }}</td><td>{{ $cv->empresaColaboradora?->nombre ?? __('convenios.no_aplica') }}</td></tr>
                    </table>
                </section>
                <section>
                    <div class="lbl">{{ __('clientes.ver.vehiculos') }}</div>
                    <table class="tbl">
                        @forelse ($cv->vehiculos as $v)
                            <tr wire:key="ver-veh-{{ $v->id }}">
                                <td class="w-32"><a href="{{ route('vehiculos.show', $v) }}" wire:navigate class="link placa">{{ $v->placa_formateada }}</a></td>
                                <td>{{ $v->marca_modelo }}</td><td>{{ $v->anio }}</td><td>{{ $v->color }}</td>
                            </tr>
                        @empty
                            <tr><td class="muted">{{ __('clientes.ver.sin_vehiculos') }}</td></tr>
                        @endforelse
                    </table>
                </section>
                <section>
                    <div class="lbl">{{ __('clientes.ver.ultimas_ordenes') }}</div>
                    <div class="tbl-wrap">
                        <table class="tbl">
                            <thead><tr><th>{{ __('clientes.ver.codigo') }}</th><th>{{ __('clientes.ver.fecha') }}</th><th>{{ __('clientes.ver.estado') }}</th><th class="num">{{ __('clientes.ver.total') }}</th></tr></thead>
                            <tbody>
                            @forelse ($d['ordenes'] as $o)
                                <tr wire:key="ver-ot-{{ $o->id }}">
                                    <td>@can('ordenes.editar')<a href="{{ route('ordenes.edit', $o) }}" wire:navigate class="link font-semibold">{{ $o->codigo }}</a>@else{{ $o->codigo }}@endcan</td>
                                    <td>{{ $o->fecha_ingreso->format('d/m/Y') }}</td>
                                    <td><x-estado :estado="$o->estado" /></td>
                                    <td class="num">{{ \App\Support\Dinero::mostrar($o->total) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="muted">{{ __('clientes.ver.sin_ordenes') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cerrar') }}</button>
        </x-slot:pie>
    </x-modal>

    <x-modal model="eliminandoId" tamano="sm" :titulo="__('clientes.eliminar.titulo')">
        @if ($pe = $this->porEliminar)
            <p>{{ __('clientes.eliminar.confirmar', ['nombre' => $pe->nombres, 'documento' => \App\Models\Cliente::TIPOS_DOCUMENTO[$pe->tipo_documento].' '.$pe->numero_documento]) }}</p>
            <p class="mt-2">{{ trans_choice('clientes.eliminar.vehiculos', $pe->vehiculos_count, ['count' => $pe->vehiculos_count]) }}</p>
            <p class="muted text-[12.5px] mt-2">{{ __('clientes.eliminar.irreversible') }}</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" wire:click="eliminar" accion="eliminar" texto="Eliminar" cargando="Eliminando…" />
        </x-slot:pie>
    </x-modal>

    {{-- Misma grilla que el registro rápido: Tipo | Número, Nombre | Teléfono, Correo | Empresa, Dirección. --}}
    <x-modal model="modal" tamano="md" submit="guardar" titulo="Cliente">
        <x-slot:cabecera>{{ $editandoId ? 'Editar cliente' : 'Nuevo cliente' }}</x-slot:cabecera>
        <div class="form-alineado"><x-campos-cliente :convenios="$convenios" :alineado="true" /></div>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>
</div>
