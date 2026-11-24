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
                <thead><tr><th>Nombre / Razón social</th><th>Documento</th><th>Teléfono</th><th>Correo</th><th>Convenio</th><th>Vehículos</th><th class="num">OT</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($clientes as $c)
                    <tr wire:key="cli-{{ $c->id }}" data-fila="cli-{{ $c->id }}">
                        <td class="font-medium">{{ $c->nombres }}</td>
                        <td class="whitespace-nowrap"><span class="muted">{{ \App\Models\Cliente::TIPOS_DOCUMENTO[$c->tipo_documento] }}</span> {{ $c->numero_documento }}</td>
                        <td>{{ $c->telefono }}</td>
                        <td>{{ $c->email ?? '—' }}</td>
                        <td>{{ $c->empresaColaboradora ? $c->empresaColaboradora->nombre.' ('.(float) $c->empresaColaboradora->porcentaje_descuento.'%)' : __('convenios.no_aplica') }}</td>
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

    <x-modal model="modal" tamano="lg" submit="guardar" titulo="Formulario">
        <x-slot:cabecera>{{ $editandoId ? 'Editar cliente' : 'Nuevo cliente' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
                    <x-campo label="Nombre / Razón social" :req="true" error="nombres" class="sm:col-span-2"><input class="inp" wire:model="nombres"></x-campo>
                    <x-campo label="Documento" :req="true" error="numero_documento">
                        <div class="flex gap-1">
                            <select class="inp w-28" wire:model.live="tipo_documento">
                                @foreach (\App\Models\Cliente::TIPOS_DOCUMENTO as $k => $v)<option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option>@endforeach
                            </select>
                            <input class="inp" wire:model="numero_documento" inputmode="numeric">
                        </div>
                    </x-campo>
                    <x-campo label="Teléfono WhatsApp" :req="true" error="telefono"><input class="inp" wire:model="telefono" placeholder="09XXXXXXXX"></x-campo>
                    <x-campo label="Correo" error="email"><input type="email" class="inp" wire:model="email"></x-campo>
                    <x-campo label="Dirección" error="direccion"><input class="inp" wire:model="direccion"></x-campo>
                    <x-selector-convenio model="empresa_colaboradora_id" :convenios="$convenios" class="sm:col-span-2" />
                </div>
        <x-slot:pie>
                    <span class="muted text-[12px] mr-auto" wire:dirty>Cambios sin guardar</span>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar accion="guardar" texto="Guardar" cargando="Guardando…" />
                </x-slot:pie>
    </x-modal>
</div>
