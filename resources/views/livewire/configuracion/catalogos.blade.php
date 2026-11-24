<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Catálogos</h1>
            <div class="page-sub">Servicios del taller y checklist de recepción</div>
        </div>
        @if ($tab === 'servicios')<button class="btn btn-primary" wire:click="nuevoServicio">+ Nuevo servicio</button>@endif
    </div>

    <div class="pestanas" role="tablist">
        @foreach (['servicios' => 'Servicios', 'checklist' => 'Checklist de recepción'] as $k => $v)
            <button type="button" role="tab" class="pestana" wire:click="$set('tab', '{{ $k }}')" wire:key="tab-{{ $k }}" @if ($tab === $k) aria-current="page" aria-selected="true" @endif>{{ $v }}</button>
        @endforeach
    </div>

    @if ($tab === 'checklist')
        <div class="panel max-w-[760px]" wire:key="panel-checklist">
            <form class="filtros" wire:submit="agregarChecklist" novalidate>
                <input class="inp flex-1" wire:model="c_nombre" maxlength="{{ config('taller.ordenes.checklist.nombre_max') }}" placeholder="Nuevo ítem de checklist" aria-label="Nuevo ítem de checklist">
                <x-boton-guardar accion="agregarChecklist" texto="Agregar" />
                @error('c_nombre')<div class="err w-full">{{ $message }}</div>@enderror
            </form>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><th class="num">#</th><th>Ítem</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
                    <tbody>
                    @forelse ($checklist as $c)
                        <tr wire:key="c-{{ $c->id }}" @class(['muted' => ! $c->activo])>
                            <td class="w-10 num">{{ $loop->iteration }}</td>
                            <td>{{ $c->nombre }}</td>
                            <td><span @class(['badge', 'st-listo_entrega' => $c->activo, 'st-entregado' => ! $c->activo])>{{ $c->activo ? 'Activo' : 'Inactivo' }}</span></td>
                            <td class="acciones">
                                <button class="btn btn-sm" wire:click="moverChecklist({{ $c->id }}, -1)" title="Subir" aria-label="Subir {{ $c->nombre }}" @disabled($loop->first)>↑</button>
                                <button class="btn btn-sm" wire:click="moverChecklist({{ $c->id }}, 1)" title="Bajar" aria-label="Bajar {{ $c->nombre }}" @disabled($loop->last)>↓</button>
                                <button class="btn btn-sm" wire:click="renombrarChecklist({{ $c->id }})">Renombrar</button>
                                <button class="btn btn-sm" wire:click="toggleChecklist({{ $c->id }})">{{ $c->activo ? 'Desactivar' : 'Activar' }}</button>
                                <button class="btn btn-sm btn-danger" wire:click="eliminarChecklist({{ $c->id }})" wire:confirm="¿Eliminar «{{ $c->nombre }}»?">Eliminar</button>
                            </td>
                        </tr>
                    @empty
                        <x-tabla-vacia :cols="4" />
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="panel" wire:key="panel-servicios">
            <div class="filtros"><span class="muted text-[12.5px]">Destacados (botones fijos de la OT): {{ $destacados }} de {{ config('taller.ordenes.destacados_max') }}</span></div>
            <div class="tbl-wrap tbl-listado">
                <table class="tbl">
                    <thead><tr><th class="num">Orden</th><th>Servicio</th><th>Descripción</th><th class="num">Precio ref.</th><th>Destacado</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
                    @forelse ($grupos as $categoria => $lista)
                        <tbody wire:key="cat-{{ Str::slug($categoria) }}">
                            <tr class="fila-grupo"><td colspan="7">{{ $categoria }}</td></tr>
                            @foreach ($lista as $s)
                                <tr wire:key="s-{{ $s->id }}" data-fila="srv-{{ $s->id }}" @class(['muted' => ! $s->activo])>
                                    <td class="num">{{ $s->orden }}</td>
                                    <td class="font-medium">{{ $s->nombre }}</td>
                                    <td class="text-[12px]">{{ $s->descripcion ?? '—' }}</td>
                                    <td class="num">{{ \App\Support\Dinero::mostrar($s->precio_referencial) }}</td>
                                    <td>@if ($s->destacado)<span class="badge st-confirmada">Destacado</span>@else<span class="muted">—</span>@endif</td>
                                    <td><span @class(['badge', 'st-listo_entrega' => $s->activo, 'st-entregado' => ! $s->activo])>{{ $s->activo ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td class="acciones">
                                        <button class="btn btn-sm" wire:click="editarServicio({{ $s->id }})">Editar</button>
                                        <button class="btn btn-sm" wire:click="toggleServicio({{ $s->id }})">{{ $s->activo ? 'Desactivar' : 'Activar' }}</button>
                                        <button class="btn btn-sm btn-danger" wire:click="eliminarServicio({{ $s->id }})" wire:confirm="¿Eliminar «{{ $s->nombre }}»?">Eliminar</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @empty
                        <tbody><x-tabla-vacia :cols="7" /></tbody>
                    @endforelse
                </table>
            </div>
        </div>
    @endif

    <x-modal model="modalServicio" tamano="md" submit="guardarServicio" titulo="Servicio">
        <x-slot:cabecera>{{ $servicioId ? 'Editar servicio' : 'Nuevo servicio' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
            <x-campo label="Nombre" :req="true" error="servicio.nombre" class="sm:col-span-2"><input class="inp" wire:model="servicio.nombre" maxlength="120" autocomplete="off"></x-campo>
            <x-campo label="Descripción" error="servicio.descripcion" class="sm:col-span-2"><input class="inp" wire:model="servicio.descripcion" maxlength="255" autocomplete="off"></x-campo>
            <x-campo label="Categoría" error="servicio.categoria" class="sm:col-span-2">
                <input class="inp" list="dl-categorias" wire:model="servicio.categoria" maxlength="60" autocomplete="off">
                <datalist id="dl-categorias">@foreach ($categorias as $cat)<option value="{{ $cat }}" wire:key="dl-{{ Str::slug($cat) }}">@endforeach</datalist>
            </x-campo>
            <x-campo label="Precio referencial (USD, sin IVA)" :req="true" error="servicio.precio_referencial"><input class="inp" inputmode="decimal" x-filtro="'decimal'" wire:model="servicio.precio_referencial" autocomplete="off"></x-campo>
            <x-campo label="Orden" :req="true" error="servicio.orden"><input class="inp" inputmode="numeric" x-filtro="'digitos'" maxlength="4" wire:model="servicio.orden" autocomplete="off"></x-campo>
            <div>
                <label class="inline-flex items-center gap-2"><input type="checkbox" class="chk-casilla" wire:model="servicio.activo"> Activo</label>
            </div>
            <div>
                <label class="inline-flex items-center gap-2"><input type="checkbox" class="chk-casilla" wire:model="servicio.destacado"> Destacado (botón fijo en la OT)</label>
                @error('servicio.destacado') <div class="err">{{ $message }}</div> @enderror
            </div>
        </div>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar accion="guardarServicio" />
        </x-slot:pie>
    </x-modal>

    <x-modal model="renombrandoId" tamano="sm" submit="guardarNombreChecklist" titulo="Renombrar ítem">
        <x-campo label="Nombre" :req="true" error="c_renombrar"><input class="inp" wire:model="c_renombrar" maxlength="{{ config('taller.ordenes.checklist.nombre_max') }}" autocomplete="off"></x-campo>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar accion="guardarNombreChecklist" />
        </x-slot:pie>
    </x-modal>
</div>
