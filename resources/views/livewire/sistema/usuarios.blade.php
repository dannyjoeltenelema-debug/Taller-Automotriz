@php use App\Models\Empleado; @endphp
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Usuarios y roles</h1>
            <div class="page-sub">Cuentas del panel: el usuario es la cédula. El rol (Spatie) define el acceso; el cargo del empleado es solo descriptivo</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nuevo usuario</button>
    </div>

    @if ($claveTemporal)
        <div class="alert alert-info mb-3 flex flex-wrap items-center justify-between gap-2 anim-aparece">
            <span>Contraseña temporal de <strong>{{ $claveDe }}</strong>: <code class="placa">{{ $claveTemporal }}</code> — entréguela en persona; no se volverá a mostrar.</span>
            <button class="btn btn-sm" wire:click="$set('claveTemporal', null)">Listo</button>
        </div>
    @endif

    <div class="panel">
        <div class="filtros">
            <input class="inp w-64" type="search" placeholder="Buscar por nombre o cédula…" wire:model.live.debounce.300ms="buscar" aria-label="Buscar">
        </div>
        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar" :filas="4" />
            <table class="tbl">
                <thead><tr><th>Nombre</th><th>Usuario (cédula)</th><th>Correo</th><th>Rol</th><th>Empleado vinculado</th><th>Acceso</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($usuarios as $u)
                    <tr wire:key="usr-{{ $u->id }}" @class(['muted' => $u->bloqueado_at])>
                        <td class="font-medium">{{ $u->name }} @if ($u->id === auth()->id())<span class="tag-soon">Usted</span>@endif</td>
                        <td>{{ $u->cedula ?? '—' }}</td>
                        <td>{{ $u->email ?? '—' }}</td>
                        <td>{{ $u->roles->pluck('name')->join(', ') ?: 'sin rol' }}</td>
                        <td>{{ $u->empleado ? $u->empleado->apellidos.', '.$u->empleado->nombres.' ('.(Empleado::CARGOS[$u->empleado->cargo] ?? $u->empleado->cargo).')' : '—' }}</td>
                        <td>{!! $u->bloqueado_at ? '<span class="badge st-cancelado">Bloqueado</span>' : '<span class="badge st-listo_entrega">Habilitado</span>' !!}</td>
                        <td class="acciones">
                            <button class="btn btn-sm" wire:click="editar({{ $u->id }})">Editar</button>
                            <button class="btn btn-sm" wire:click="pedirConfirmacion({{ $u->id }}, 'restablecer')">Restablecer contraseña</button>
                            @if ($u->bloqueado_at)
                                <button class="btn btn-sm" wire:click="pedirConfirmacion({{ $u->id }}, 'desbloquear')">Desbloquear</button>
                            @elseif ($u->id !== auth()->id())
                                <button class="btn btn-sm btn-danger" wire:click="pedirConfirmacion({{ $u->id }}, 'bloquear')">Bloquear</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="7" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($usuarios->hasPages())<div class="panel-paginas">{{ $usuarios->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Formulario">
        <x-slot:cabecera>{{ $editandoId ? 'Editar usuario' : 'Nuevo usuario' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
                    <x-campo label="Nombre" :req="true" error="form.name" class="sm:col-span-2"><input class="inp" wire:model="form.name"></x-campo>
                    <x-campo label="Cédula (usuario)" :req="true" error="form.cedula"><input class="inp" wire:model="form.cedula" inputmode="numeric" maxlength="10"></x-campo>
                    <x-campo label="Correo (recuperar contraseña)" error="form.email"><input class="inp" type="email" wire:model="form.email"></x-campo>
                    <x-campo label="Rol" :req="true" error="form.rol">
                        <select class="inp" wire:model="form.rol">
                            <option value="">—</option>
                            @foreach ($this->roles as $r)<option value="{{ $r }}" wire:key="rol-{{ $r }}">{{ $r }}</option>@endforeach
                        </select>
                    </x-campo>
                    <x-campo label="Empleado vinculado" error="form.empleado_id">
                        <select class="inp" wire:model="form.empleado_id">
                            <option value="">Sin empleado</option>
                            @foreach ($this->empleados as $e)<option value="{{ $e->id }}" wire:key="emp-{{ $e->id }}">{{ $e->apellidos }}, {{ $e->nombres }} — {{ Empleado::CARGOS[$e->cargo] ?? $e->cargo }}</option>@endforeach
                        </select>
                    </x-campo>
                    <x-campo :label="$editandoId ? 'Nueva contraseña (vacío = no cambia)' : 'Contraseña'" :req="! $editandoId" error="form.password" class="sm:col-span-2">
                        <input class="inp" type="password" wire:model="form.password" autocomplete="new-password">
                    </x-campo>
                </div>
        <x-slot:pie>
                    <span class="muted text-[12px] mr-auto" wire:dirty wire:target="form">Cambios sin guardar</span>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar accion="guardar" texto="Guardar" cargando="Guardando…" />
                </x-slot:pie>
    </x-modal>

    <x-modal model="confirmarId" tamano="sm" titulo="Detalle">
        <x-slot:cabecera>@if ($confirmando){{ ['bloquear' => 'Bloquear acceso', 'desbloquear' => 'Desbloquear acceso', 'restablecer' => 'Restablecer contraseña'][$confirmarAccion] }}@endif</x-slot:cabecera>
        @if ($confirmando)
        <div>
                    @if ($confirmarAccion === 'bloquear')
                        <p><strong>{{ $confirmando->name }}</strong> no podrá iniciar sesión y se cerrarán sus sesiones abiertas.</p>
                    @elseif ($confirmarAccion === 'desbloquear')
                        <p><strong>{{ $confirmando->name }}</strong> podrá volver a iniciar sesión con su contraseña actual.</p>
                    @else
                        <p>Se generará una contraseña temporal para <strong>{{ $confirmando->name }}</strong> y se cerrará su "Recordarme". La contraseña se muestra una sola vez.</p>
                    @endif
                </div>
        @endif
        <x-slot:pie>
            @if ($confirmando)
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar tipo="button" wire:click="confirmar" accion="confirmar" texto="Confirmar" cargando="Procesando…" />
                
            @endif
        </x-slot:pie>
    </x-modal>
</div>
