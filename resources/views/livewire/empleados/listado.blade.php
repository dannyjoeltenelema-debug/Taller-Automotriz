@php
    use App\Models\Empleado;
    use App\Support\Permisos;
    $etiquetasRol = __('empleados.roles');
@endphp
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empleados</h1>
            <div class="page-sub">Personal del taller y su acceso al sistema. El usuario es la cédula; los técnicos no inician sesión</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nuevo empleado</button>
    </div>

    <div class="panel">
        <div class="filtros">
            <input type="search" class="inp inp-buscar" wire:model.live.debounce.300ms="buscar" placeholder="Buscar por nombre o cédula" aria-label="Buscar empleado">
            <select class="inp" wire:model.live="filtroCargo" aria-label="Cargo">
                <option value="">Todos los cargos</option>
                @foreach (Empleado::CARGOS as $k => $v)<option value="{{ $k }}" wire:key="fc-{{ $k }}">{{ $v }}</option>@endforeach
            </select>
            <select class="inp" wire:model.live="filtroRol" aria-label="Acceso al sistema">
                <option value="">Todos los accesos</option>
                @foreach (Permisos::ROLES as $r)<option value="{{ $r }}" wire:key="fr-{{ $r }}">{{ $etiquetasRol[$r] }}</option>@endforeach
                <option value="sin_acceso">{{ __('empleados.sin_acceso') }}</option>
            </select>
            <select class="inp" wire:model.live="filtroEstado" aria-label="Estado">
                <option value="">Activos e inactivos</option>
                <option value="activos">Activos</option>
                <option value="inactivos">Inactivos</option>
            </select>
            <span class="filtros-total">{{ $empleados->total() }} registros</span>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar,filtroCargo,filtroRol,filtroEstado" />
            <table class="tbl">
                <thead><tr><th>Apellidos y nombres</th><th>Cédula</th><th>Cargo</th><th>Sede</th><th>Acceso al sistema</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($empleados as $e)
                    @php $rol = $e->user?->roles->first()?->name; @endphp
                    <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}" @class(['muted' => ! $e->activo])>
                        <td class="font-medium">{{ $e->apellidos }}, {{ $e->nombres }} @if ($e->user_id === auth()->id())<span class="tag-soon">Usted</span>@endif
                            @if ($e->especialidad)<div class="muted text-[12px] font-normal">{{ $e->especialidad }}</div>@endif</td>
                        <td>{{ $e->cedula }}</td>
                        <td>{{ Empleado::CARGOS[$e->cargo] ?? $e->cargo }}</td>
                        <td>{{ $e->sede->nombre }}</td>
                        <td>@if ($rol){{ $etiquetasRol[$rol] ?? $rol }}@else<span class="muted">{{ __('empleados.sin_acceso') }}</span>@endif</td>
                        <td><span @class(['badge', 'st-listo_entrega' => $e->activo, 'st-entregado' => ! $e->activo])>{{ $e->activo ? 'Activo' : 'Inactivo' }}</span></td>
                        <td class="acciones">
                            @can('update', $e)
                                <button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button>
                                @if ($e->activo && $e->user_id !== auth()->id())
                                    <button class="btn btn-sm btn-danger" wire:click="alternarActivo({{ $e->id }})" wire:confirm="{{ __('empleados.confirmar_desactivar', ['nombre' => $e->nombre_completo]) }}">Desactivar</button>
                                @elseif (! $e->activo)
                                    <button class="btn btn-sm" wire:click="alternarActivo({{ $e->id }})">Activar</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="7" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($empleados->hasPages())<div class="panel-paginas">{{ $empleados->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="lg" submit="guardar" titulo="Empleado">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empleado' : 'Nuevo empleado' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
            <x-campo label="Nombres" :req="true" error="form.nombres"><input class="inp" wire:model="form.nombres" x-filtro="'letras'" maxlength="100" autocomplete="off"></x-campo>
            <x-campo label="Apellidos" :req="true" error="form.apellidos"><input class="inp" wire:model="form.apellidos" x-filtro="'letras'" maxlength="100" autocomplete="off"></x-campo>
            <x-campo label="Cédula" :req="true" error="form.cedula"><input class="inp" wire:model="form.cedula" x-filtro="'digitos'" maxlength="10" inputmode="numeric" placeholder="10 dígitos" autocomplete="off"></x-campo>
            <x-campo label="Teléfono" error="form.telefono"><input class="inp" wire:model="form.telefono" x-filtro="'digitos'" maxlength="10" inputmode="tel" autocomplete="off"></x-campo>
            <x-campo label="Cargo" :req="true" error="form.cargo">
                <select class="inp" wire:model="form.cargo" x-on:change="if ($wire.acceso.rol !== 'superadmin') $wire.acceso.rol = $event.target.value === 'admin' ? 'administrador' : 'asesor'">
                    @foreach (Empleado::CARGOS as $k => $v)<option value="{{ $k }}" wire:key="cargo-{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </x-campo>
            <x-campo label="Sede" :req="true" error="form.sede_id">
                <select class="inp" wire:model="form.sede_id">@foreach ($sedes as $s)<option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select>
            </x-campo>
            <x-campo label="Especialidad (opcional)" error="form.especialidad"><input class="inp" wire:model="form.especialidad" maxlength="100" placeholder="Ej. Frenos, electricidad…" autocomplete="off"></x-campo>
            <div class="sm:pt-5">
                <label class="inline-flex items-center gap-2"><input type="checkbox" class="chk-casilla" wire:model="form.activo"> Empleado activo</label>
                @error('form.activo') <div class="err">{{ $message }}</div> @enderror
            </div>

            <fieldset class="sm:col-span-2 border-t border-[var(--c-border)] pt-3 min-w-0" x-show="{{ Illuminate\Support\Js::from(Empleado::CARGOS_CON_ACCESO) }}.includes($wire.form.cargo)">
                <legend class="sr-only">{{ __('empleados.acceso.titulo') }}</legend>
                <div class="campos-titulo">{{ __('empleados.acceso.titulo') }}</div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <x-campo :label="__('empleados.acceso.usuario')"><input class="inp" readonly tabindex="-1" x-bind:value="$wire.form.cedula"></x-campo>
                    <x-campo :label="__('empleados.acceso.rol')" :req="true" error="acceso.rol">
                        <select class="inp" wire:model="acceso.rol">
                            @foreach ($roles as $r)<option value="{{ $r }}" wire:key="rol-{{ $r }}">{{ $etiquetasRol[$r] }}</option>@endforeach
                        </select>
                    </x-campo>
                    <x-campo :label="$tieneUsuario ? __('empleados.acceso.contrasena_editar') : __('empleados.acceso.contrasena')" :req="! $tieneUsuario" error="acceso.password"><input type="password" class="inp" wire:model="acceso.password" autocomplete="new-password" maxlength="100"></x-campo>
                    <x-campo :label="__('empleados.acceso.confirmacion')" :req="! $tieneUsuario" error="acceso.password_confirmation"><input type="password" class="inp" wire:model="acceso.password_confirmation" autocomplete="new-password" maxlength="100"></x-campo>
                    <x-campo :label="__('empleados.acceso.correo')" error="acceso.email" class="sm:col-span-2"><input type="text" inputmode="email" class="inp" wire:model="acceso.email" x-filtro="'correo'" maxlength="120" autocomplete="off"></x-campo>
                </div>
            </fieldset>
            <div class="sm:col-span-2 muted text-[12px]" x-show="! {{ Illuminate\Support\Js::from(Empleado::CARGOS_CON_ACCESO) }}.includes($wire.form.cargo)">{{ __('empleados.acceso.tecnico') }}</div>
        </div>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>
</div>
