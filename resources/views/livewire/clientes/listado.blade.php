<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Clientes</h1>
            <div class="page-sub">Personas y empresas propietarias de vehículos</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nuevo cliente</button>
    </div>

    <div class="panel">
        <div class="filtros">
            <input type="search" class="inp inp-buscar" aria-label="Buscar cliente" wire:model.live.debounce.300ms="buscar" placeholder="Buscar por cédula/RUC, nombre o placa">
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
                            <button class="btn btn-sm" wire:click="editar({{ $c->id }})">Editar</button>
                            <a class="btn btn-sm" href="{{ route('vehiculos.create', ['cliente' => $c->id]) }}" wire:navigate>+ Vehículo</a>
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

    <x-modal model="modal" tamano="lg" submit="guardar" titulo="Cliente">
        <x-slot:cabecera>{{ $editandoId ? 'Editar cliente' : 'Nuevo cliente' }}</x-slot:cabecera>
        <x-campos-cliente :convenios="$convenios" />
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>
</div>
