<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empresas colaboradoras</h1>
            <div class="page-sub">Empresas con las que el taller tiene convenio.</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nueva empresa</button>
    </div>

    <div class="panel">
        <div class="tbl-wrap tbl-listado">
            <table class="tbl">
                <thead><tr><th>Empresa</th><th>RUC</th><th>Contacto</th><th class="num">Clientes</th><th class="num">Vehículos</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($empresas as $e)
                    <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}">
                        <td class="font-medium">{{ $e->nombre }}</td>
                        <td>{{ $e->ruc ?? '—' }}</td>
                        <td>{{ $e->contacto ?? '—' }}</td>
                        <td class="num">{{ $e->clientes_count }}</td>
                        <td class="num">{{ $e->vehiculos_count }}</td>
                        <td class="acciones">
                            <button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button>
                            <button class="btn btn-sm btn-danger" wire:click="confirmarEliminar({{ $e->id }})">Eliminar</button>
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="6" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($empresas->hasPages())<div class="panel-paginas">{{ $empresas->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Empresa colaboradora">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empresa colaboradora' : 'Nueva empresa colaboradora' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
            <x-campo label="Nombre" :req="true" error="nombre" class="sm:col-span-2"><input class="inp" wire:model="nombre" maxlength="150" autocomplete="off"></x-campo>
            <x-campo label="RUC (opcional)" error="ruc"><input class="inp" wire:model="ruc" x-filtro="'digitos'" inputmode="numeric" maxlength="13" placeholder="13 dígitos" autocomplete="off"></x-campo>
            <x-campo label="Contacto (opcional)" error="contacto"><input class="inp" wire:model="contacto" maxlength="120" autocomplete="off"></x-campo>
        </div>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>

    <x-modal model="eliminandoId" tamano="sm" titulo="Eliminar empresa colaboradora">
        @if ($porEliminar)
            <p>Se eliminará <strong>{{ $porEliminar->nombre }}</strong>. Las órdenes ya emitidas no cambian.</p>
            <p class="muted text-[12.5px] mt-2">El superadmin puede restaurarla desde Sistema &gt; Registros eliminados.</p>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar tipo="button" wire:click="eliminar" accion="eliminar" texto="Eliminar" cargando="Eliminando…" />
        </x-slot:pie>
    </x-modal>
</div>
