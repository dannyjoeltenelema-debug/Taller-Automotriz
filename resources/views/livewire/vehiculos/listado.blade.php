<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Vehículos</h1>
            <div class="page-sub">Fichas de vehículos y etiquetas QR</div>
        </div>
        <x-boton variante="acento" icono="mas" :href="route('vehiculos.create')">Nuevo vehículo</x-boton>
    </div>

    <div class="panel">
        <div class="filtros">
            <div class="inp-con-icono inp-buscar"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input type="search" class="inp" aria-label="Buscar vehículo" wire:model.live.debounce.300ms="buscar" placeholder="Buscar por placa, cédula/RUC, propietario o modelo"></div>
            <span class="filtros-total">{{ $vehiculos->total() }} registros</span>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar" />
            <table class="tbl">
                <thead><tr><th>Placa</th><th>Marca / Modelo</th><th>Año</th><th>Color</th><th>Combustible</th><th>Propietario</th><th class="num">Km actual</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($vehiculos as $v)
                    <tr wire:key="veh-{{ $v->id }}">
                        <td><a href="{{ route('vehiculos.show', $v) }}" wire:navigate class="link placa">{{ $v->placa_formateada }}</a></td>
                        <td>{{ $v->marca_modelo }}</td>
                        <td>{{ $v->anio }}</td>
                        <td>{{ $v->color }}</td>
                        <td>{{ $v->tipo_combustible->etiqueta() }}</td>
                        <td>{{ $v->cliente->nombres }} <span class="muted text-[12px]">{{ $v->cliente->numero_documento }}</span></td>
                        <td class="num">{{ $v->kilometraje_actual ? number_format($v->kilometraje_actual, 0, ',', '.') : '—' }}</td>
                        <td class="acciones">
                            <a href="{{ route('vehiculos.show', $v) }}" wire:navigate class="btn btn-sm">{{ __('vehiculos.acciones.ver') }}</a>
                            @can('vehiculos.editar')<a href="{{ route('vehiculos.edit', $v) }}" wire:navigate class="btn btn-sm">{{ __('vehiculos.acciones.editar') }}</a>@endcan
                            <x-boton-etiqueta :vehiculo="$v" class="btn-sm" />
                            @can('delete', \App\Models\Vehiculo::class)<button class="btn btn-sm btn-texto-peligro" wire:click="confirmarEliminar({{ $v->id }})">{{ __('vehiculos.acciones.eliminar') }}</button>@endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="8" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($vehiculos->hasPages())<div class="panel-paginas">{{ $vehiculos->links() }}</div>@endif
    </div>

    <x-modal model="eliminandoId" tamano="sm" :titulo="__('vehiculos.eliminar.titulo')">
        @if ($pe = $this->porEliminar)
            <p>{{ __('vehiculos.eliminar.confirmar', ['placa' => $pe->placa_formateada, 'descripcion' => trim($pe->marca_modelo.' '.$pe->anio)]) }}</p>
            <p class="mt-2">{{ trans_choice('vehiculos.eliminar.fotos', $pe->fotos_count, ['count' => $pe->fotos_count]) }}</p>
            <p class="muted text-[12.5px] mt-2">{{ __('vehiculos.eliminar.irreversible') }}</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" wire:click="eliminar" accion="eliminar" texto="Eliminar" cargando="Eliminando…" />
        </x-slot:pie>
    </x-modal>
</div>
