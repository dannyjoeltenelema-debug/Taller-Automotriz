@php use App\Models\Empleado; @endphp
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empleados</h1>
            <div class="page-sub">Técnicos y mecánicos no tienen acceso al sistema; administradores/asesores pueden tener usuario vinculado</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nuevo empleado</button>
    </div>


    <div class="panel">
        <div class="filtros">
            <select class="inp w-auto" aria-label="Cargo" wire:model.live="filtroCargo">
                <option value="">Todos los cargos</option>
                @foreach (Empleado::CARGOS as $k => $v)<option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option>@endforeach
            </select>
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="filtroCargo" />
            <table class="tbl">
                <thead><tr><th>Apellidos y nombres</th><th>Cédula</th><th>Cargo</th><th>Especialidad</th><th>Sede</th><th>Teléfono</th><th>Acceso al sistema</th><th>Estado</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @foreach ($empleados as $e)
                    <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}" @class(['muted' => ! $e->activo])>
                        <td class="font-medium">{{ $e->apellidos }}, {{ $e->nombres }}</td>
                        <td>{{ $e->cedula }}</td>
                        <td>{{ Empleado::CARGOS[$e->cargo] }}</td>
                        <td>{{ $e->especialidad ?? '—' }}</td>
                        <td>{{ $e->sede->nombre }}</td>
                        <td>{{ $e->telefono ?? '—' }}</td>
                        <td>@if ($e->user){{ $e->user->cedula }} <span class="muted">({{ $e->user->roles->pluck('name')->join(', ') ?: 'sin rol' }})</span>@else<span class="muted">Sin usuario</span>@endif</td>
                        <td>{!! $e->activo ? '<span class="badge st-listo_entrega">Activo</span>' : '<span class="badge st-entregado">Inactivo</span>' !!}</td>
                        <td class="acciones"><button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($empleados->hasPages())<div class="panel-paginas">{{ $empleados->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Formulario">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empleado' : 'Nuevo empleado' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
                    <x-campo label="Nombres" :req="true" error="form.nombres"><input class="inp" wire:model="form.nombres"></x-campo>
                    <x-campo label="Apellidos" :req="true" error="form.apellidos"><input class="inp" wire:model="form.apellidos"></x-campo>
                    <x-campo label="Cédula" :req="true" error="form.cedula"><input class="inp" wire:model="form.cedula" maxlength="10" inputmode="numeric"></x-campo>
                    <x-campo label="Teléfono" error="form.telefono"><input class="inp" wire:model="form.telefono"></x-campo>
                    <x-campo label="Cargo" :req="true" error="form.cargo">
                        <select class="inp" wire:model.live="form.cargo">@foreach (Empleado::CARGOS as $k => $v)<option value="{{ $k }}" wire:key="opt-{{ $k }}">{{ $v }}</option>@endforeach</select>
                    </x-campo>
                    <x-campo label="Sede" :req="true" error="form.sede_id">
                        <select class="inp" wire:model="form.sede_id">@foreach ($sedes as $s)<option value="{{ $s->id }}" wire:key="sede-{{ $s->id }}">{{ $s->nombre }}</option>@endforeach</select>
                    </x-campo>
                    <x-campo label="Especialidad" error="form.especialidad"><input class="inp" wire:model="form.especialidad" placeholder="Ej. Frenos, electricidad…"></x-campo>
                    <label class="flex items-center gap-2 mt-5"><input type="checkbox" wire:model="form.activo"> Empleado activo</label>

                    @if (in_array($form['cargo'] ?? '', ['admin', 'asesor']))
                        <div class="sm:col-span-2 border-t border-[var(--c-border)] pt-3">
                            @if ($empleadoEditando?->user)
                                <div class="muted">Usuario vinculado: <strong>{{ $empleadoEditando->user->cedula }}</strong></div>
                            @else
                                <label class="flex items-center gap-2 font-semibold"><input type="checkbox" wire:model.live="crearAcceso"> Crear usuario para acceder al sistema</label>
                                @if ($crearAcceso)
                                    <div class="grid sm:grid-cols-3 gap-3 mt-2">
                                        <div class="sm:col-span-3 muted">El usuario para iniciar sesión será la cédula del empleado.</div>
                                        <x-campo label="Correo (opcional, para recuperar contraseña)" error="email"><input type="email" class="inp" wire:model="email" autocomplete="off"></x-campo>
                                        <x-campo label="Contraseña" :req="true" error="password"><input type="password" class="inp" wire:model="password" autocomplete="new-password"></x-campo>
                                        <x-campo label="Rol" error="rol">
                                            <select class="inp" wire:model="rol">
                                                <option value="admin">admin</option>
                                                @role('superadmin')<option value="superadmin">superadmin</option>@endrole
                                            </select>
                                        </x-campo>
                                    </div>
                                @endif
                            @endif
                        </div>
                    @else
                        <div class="sm:col-span-2 muted text-[12px]">Técnicos y mecánicos se registran sin usuario (no inician sesión).</div>
                    @endif
                </div>
        <x-slot:pie>
                    <span class="muted text-[12px] mr-auto" wire:dirty>Cambios sin guardar</span>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar accion="guardar" texto="Guardar" cargando="Guardando…" />
                </x-slot:pie>
    </x-modal>
</div>
