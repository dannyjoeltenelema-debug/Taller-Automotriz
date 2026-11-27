@php($esPrincipalEditada = $editandoId && $sedes->firstWhere('id', $editandoId)?->es_principal)
<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">{{ __('sedes.titulo') }}</h1>
            <div class="page-sub">{{ __('sedes.subtitulo') }}</div>
        </div>
        @can('sedes.crear')<x-boton variante="acento" icono="mas" wire:click="nueva" accion="nueva">{{ __('sedes.nueva') }}</x-boton>@endcan
    </div>

    <div class="panel">
        <div class="tbl-wrap">
            <table class="tbl">
                <thead><tr>
                    <th>{{ __('sedes.columnas.nombre') }}</th><th>{{ __('sedes.columnas.direccion') }}</th><th>{{ __('sedes.columnas.telefono') }}</th>
                    <th>{{ __('sedes.columnas.principal') }}</th><th class="num">{{ __('sedes.columnas.empleados') }}</th><th class="acciones">{{ __('sedes.columnas.acciones') }}</th>
                </tr></thead>
                <tbody>
                @forelse ($sedes as $s)
                    <tr wire:key="sede-{{ $s->id }}" data-fila="sede-{{ $s->id }}">
                        <td class="font-semibold"><span class="inline-flex items-center gap-2"><x-icono nombre="sedes" :tamano="16" class="muted" />{{ $s->nombre }}</span></td>
                        <td>{{ $s->direccion ?: '—' }}</td>
                        <td class="whitespace-nowrap">{{ $s->telefono ?: '—' }}</td>
                        <td>@if ($s->es_principal)<span class="badge st-en_proceso" data-sede-principal>{{ __('sedes.principal') }}</span>@else<span class="muted">—</span>@endif</td>
                        <td class="num">{{ $s->empleados_count }}</td>
                        <td class="acciones">
                            @can('sedes.editar')
                                <x-boton tamano="sm" wire:click="editar({{ $s->id }})" accion="editar({{ $s->id }})">{{ __('sedes.acciones.editar') }}</x-boton>
                                @unless ($s->es_principal)
                                    <x-boton tamano="sm" variante="fantasma" icono="estrella" wire:click="marcarPrincipal({{ $s->id }})" accion="marcarPrincipal({{ $s->id }})">{{ __('sedes.acciones.marcar_principal') }}</x-boton>
                                @endunless
                            @endcan
                            @can('sedes.eliminar')
                                @unless ($s->es_principal)
                                    <x-boton tamano="sm" variante="texto-peligro" wire:click="confirmarEliminar({{ $s->id }})">{{ __('sedes.acciones.eliminar') }}</x-boton>
                                @endunless
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="6" icono="sedes" />
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" :titulo="__('sedes.titulo')">
        <x-slot:cabecera>{{ $editandoId ? __('sedes.editar') : __('sedes.nueva') }}</x-slot:cabecera>
        <div class="form-alineado grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
            <x-campo :label="__('sedes.campos.nombre')" :req="true" error="form.nombre" class="sm:col-span-2"><input class="inp" wire:model="form.nombre" maxlength="100" autocomplete="off" data-foco></x-campo>
            <x-campo :label="__('sedes.campos.direccion')" :req="true" error="form.direccion" class="sm:col-span-2"><input class="inp" wire:model="form.direccion" maxlength="255" autocomplete="off"></x-campo>
            <x-campo :label="__('sedes.campos.telefono')" error="form.telefono"><input class="inp" wire:model="form.telefono" x-filtro="'digitos'" maxlength="10" inputmode="tel" placeholder="{{ __('sedes.campos.telefono_ayuda') }}" autocomplete="off"></x-campo>
            <div class="campo flex flex-col justify-center">
                <label class="opcion-casilla">
                    <input type="checkbox" class="chk-casilla" wire:model="form.es_principal" @disabled($esPrincipalEditada)>
                    <span class="font-semibold">{{ __('sedes.campos.principal') }}</span>
                </label>
                <span class="ayuda">{{ $esPrincipalEditada ? __('sedes.campos.principal_fija') : __('sedes.campos.principal_ayuda') }}</span>
                @error('form.es_principal') <div class="err">{{ $message }}</div> @enderror
            </div>
        </div>
        <x-slot:pie>
            <span class="muted text-[12px] mr-auto" wire:dirty wire:target="form">{{ __('panel.sin_guardar') }}</span>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>

    <x-modal model="eliminandoId" tamano="sm" :titulo="__('sedes.eliminar_titulo')">
        @if ($porEliminar)
            <p>{{ __('sedes.confirmar_eliminar', ['nombre' => $porEliminar->nombre]) }}</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" variante="peligro" wire:click="eliminar" accion="eliminar" :texto="__('sedes.acciones.eliminar')" cargando="Eliminando…" />
        </x-slot:pie>
    </x-modal>
</div>
