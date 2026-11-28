<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Catálogos</h1>
            <div class="page-sub">Servicios del taller y checklist de recepción</div>
        </div>
        @if ($tab === 'servicios')<x-boton variante="acento" icono="mas" wire:click="nuevoServicio" accion="nuevoServicio">Nuevo servicio</x-boton>@endif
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
                            <td><span @class(['badge', 'st-atendida' => $c->activo, 'st-recibido' => ! $c->activo])>{{ $c->activo ? 'Activo' : 'Inactivo' }}</span></td>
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
            <div class="tbl-wrap tbl-listado">
                <table class="tbl">
                    <thead><tr><th class="num">Orden</th><th>Servicio</th><th>Descripción</th><th class="num">Precio ref.</th><th>Destacado</th><th class="acciones">Acciones</th></tr></thead>
                    <tbody>
                    @forelse ($servicios as $s)
                        <tr wire:key="s-{{ $s->id }}" data-fila="srv-{{ $s->id }}">
                            <td class="num w-14">{{ $loop->iteration }}</td>
                            <td class="font-medium">{{ $s->nombre }}</td>
                            <td class="text-[12px]">{{ $s->descripcion ?? '—' }}</td>
                            <td class="num">{{ \App\Support\Dinero::mostrar($s->precio_referencial) }}</td>
                            <td>@if ($s->destacado)<span class="tag-destacado">{{ __('catalogos.destacado') }}</span>@endif</td>
                            <td class="acciones">
                                <button class="btn btn-sm" wire:click="editarServicio({{ $s->id }})">Editar</button>
                                <button class="btn btn-sm btn-texto-peligro" wire:click="eliminarServicio({{ $s->id }})" wire:confirm="{{ __('catalogos.confirmar_eliminar_servicio', ['nombre' => $s->nombre]) }}">Eliminar</button>
                            </td>
                        </tr>
                    @empty
                        <x-tabla-vacia :cols="6" />
                    @endforelse
                    </tbody>
                </table>
            </div>
            <p class="muted text-[12px] px-3 py-2 border-t border-[var(--c-border)]">{{ __('catalogos.destacados_nota', ['dias' => config('taller.servicios_destacados_dias'), 'cantidad' => config('taller.servicios_destacados_cantidad')]) }}</p>
        </div>
    @endif

    <x-modal model="modalServicio" tamano="md" submit="guardarServicio" titulo="Servicio">
        <x-slot:cabecera>{{ $servicioId ? 'Editar servicio' : 'Nuevo servicio' }}</x-slot:cabecera>
        {{-- Servicio | Precio en una fila; la descripción (larga) a ancho completo. --}}
        <div class="form-alineado grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
            <x-campo label="Servicio" :req="true" error="servicio.nombre"><input class="inp" wire:model="servicio.nombre" maxlength="120" autocomplete="off"></x-campo>
            <x-campo label="Precio ref. (USD, sin IVA)" :req="true" error="servicio.precio_referencial"><input class="inp" inputmode="decimal" x-filtro="'decimal'" wire:model="servicio.precio_referencial" placeholder="0.00" autocomplete="off"></x-campo>
            <x-campo label="Descripción (opcional)" error="servicio.descripcion" class="sm:col-span-2"><input class="inp" wire:model="servicio.descripcion" maxlength="255" autocomplete="off"></x-campo>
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
