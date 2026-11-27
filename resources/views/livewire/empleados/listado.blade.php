@php
    use App\Models\Empleado;
    $conAcceso = Illuminate\Support\Js::from(Empleado::CARGOS_CON_ACCESO);
@endphp
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empleados</h1>
            <div class="page-sub">Personal del taller. El cargo define el acceso: administradores y superadmins ingresan con su cédula; los técnicos no inician sesión</div>
        </div>
        @can('create', Empleado::class)<x-boton variante="acento" icono="mas" wire:click="nuevo" accion="nuevo">Nuevo empleado</x-boton>@endcan
    </div>

    <div class="panel">
        <div class="filtros">
            <input type="search" class="inp inp-buscar" wire:model.live.debounce.300ms="buscar" placeholder="Buscar por nombre o cédula" aria-label="Buscar empleado">
            <select class="inp" wire:model.live="filtroCargo" aria-label="Cargo">
                <option value="">Todos los cargos</option>
                @foreach (Empleado::CARGOS as $k => $v)<option value="{{ $k }}" wire:key="fc-{{ $k }}">{{ $v }}</option>@endforeach
            </select>
            <span class="filtros-total">{{ $empleados->total() }} registros</span>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar,filtroCargo" />
            <table class="tbl">
                <thead><tr><th>Apellidos y nombres</th><th>Cédula</th><th>Cargo</th><th>Sede</th><th>Rol</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($empleados as $e)
                    @php
                        $rol = $e->user?->roles->first()?->name;
                        $esUsted = $e->user_id !== null && $e->user_id === auth()->id();
                    @endphp
                    <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}">
                        <td class="font-medium">{{ $e->apellidos }}, {{ $e->nombres }} @if ($esUsted)<span class="tag-soon">Usted</span>@endif</td>
                        <td>{{ $e->cedula }}</td>
                        <td>{{ Empleado::CARGOS[$e->cargo] ?? $e->cargo }}</td>
                        <td>{{ $e->sede->nombre }}</td>
                        <td>@if ($rol){{ $etiquetasRol[$rol] ?? $rol }}@else<span class="muted">{{ __('empleados.sin_acceso') }}</span>@endif</td>
                        <td class="acciones">
                            @can('update', $e)
                                <button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button>
                                @if ($e->user_id && ! $esUsted)
                                    <button class="btn btn-sm" wire:click="confirmarRestablecer({{ $e->id }})">{{ __('empleados.acciones.restablecer') }}</button>
                                @endif
                            @endcan
                            @can('delete', $e)
                                @unless ($esUsted)
                                    <button class="btn btn-sm btn-texto-peligro" wire:click="confirmarEliminar({{ $e->id }})">Eliminar</button>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="6" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($empleados->hasPages())<div class="panel-paginas">{{ $empleados->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Empleado">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empleado' : 'Nuevo empleado' }}</x-slot:cabecera>
        {{-- Grilla de 2 columnas iguales, controles de 40 px y etiquetas en una línea (.form-alineado). --}}
        <div class="form-alineado grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
            <x-campo label="Nombres" :req="true" error="form.nombres"><input class="inp" wire:model="form.nombres" x-filtro="'letras'" maxlength="100" autocomplete="off"></x-campo>
            <x-campo label="Apellidos" :req="true" error="form.apellidos"><input class="inp" wire:model="form.apellidos" x-filtro="'letras'" maxlength="100" autocomplete="off"></x-campo>
            <x-campo label="Cédula" :req="true" error="form.cedula"><input class="inp" wire:model="form.cedula" x-filtro="'digitos'" maxlength="10" inputmode="numeric" placeholder="10 dígitos" autocomplete="off"></x-campo>
            <x-campo label="Teléfono" error="form.telefono"><input class="inp" wire:model="form.telefono" x-filtro="'digitos'" maxlength="10" inputmode="tel" placeholder="09XXXXXXXX" autocomplete="off"></x-campo>
            <x-campo label="Cargo" :req="true" error="form.cargo">
                <select class="inp" wire:model="form.cargo">
                    @foreach ($this->cargosAsignables as $k => $v)<option value="{{ $k }}" wire:key="cargo-{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </x-campo>
            @if ($sedes->count() === 1)
                <x-campo label="Sede" :req="true" error="form.sede_id"><input class="inp" readonly tabindex="-1" value="{{ $sedes->first()->nombre }}"></x-campo>
            @else
                <x-campo label="Sede" :req="true" error="form.sede_id">
                    <select class="inp" wire:model="form.sede_id">@foreach ($sedes as $s)<option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select>
                </x-campo>
            @endif
            <p class="sm:col-span-2 muted text-[12.5px]" x-show="{{ $conAcceso }}.includes($wire.form.cargo)">{{ __('empleados.acceso.informativo') }}</p>
        </div>
        <x-slot:pie>
            <span class="muted text-[12px] mr-auto" wire:dirty wire:target="form">{{ __('panel.sin_guardar') }}</span>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>

    <x-modal model="eliminandoId" tamano="sm" titulo="Eliminar empleado">
        @if ($porEliminar)
            <p>{{ __($porEliminarConHistorial ? 'empleados.confirmar_eliminar.con_historial' : 'empleados.confirmar_eliminar.sin_historial', ['nombre' => $porEliminar->nombre_completo]) }}</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" wire:click="eliminar" accion="eliminar" texto="Eliminar" cargando="Eliminando…" />
        </x-slot:pie>
    </x-modal>

    <x-modal model="restableciendoId" tamano="sm" titulo="Restablecer contraseña">
        @if ($porRestablecer)
            <p>{{ __('empleados.confirmar_restablecer', ['nombre' => $porRestablecer->nombres.' '.$porRestablecer->apellidos]) }}</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" wire:click="restablecer" accion="restablecer" texto="Restablecer" cargando="Restableciendo…" />
        </x-slot:pie>
    </x-modal>
</div>
