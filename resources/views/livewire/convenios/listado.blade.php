<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empresas colaboradoras</h1>
            <div class="page-sub">Convenios corporativos: sus clientes reciben el % de descuento automáticamente en la OT</div>
        </div>
        <button class="btn btn-primary" wire:click="nuevo">+ Nueva empresa</button>
    </div>

    <div class="panel tbl-wrap tbl-listado">
        <table class="tbl">
            <thead><tr><th>Empresa</th><th>RUC</th><th class="num">% descuento</th><th>Contacto</th><th>Teléfono</th><th class="num">Clientes</th><th class="acciones">Acciones</th></tr></thead>
            <tbody>
            @forelse ($empresas as $e)
                <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}">
                    <td class="font-medium">{{ $e->nombre }}</td>
                    <td>{{ $e->ruc ?? '—' }}</td>
                    <td class="num">{{ number_format($e->porcentaje_descuento, 2) }} %</td>
                    <td>{{ $e->contacto ?? '—' }}</td>
                    <td>{{ $e->telefono ?? '—' }}</td>
                    <td class="num">{{ $e->clientes_count }}</td>
                    <td class="acciones">
                        <button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button>
                        <button class="btn btn-sm btn-danger" wire:click="confirmarEliminar({{ $e->id }})">Eliminar</button>
                    </td>
                </tr>
            @empty
                <x-tabla-vacia :cols="7" />
            @endforelse
            </tbody>
        </table>
        @if ($empresas->hasPages())<div class="panel-paginas">{{ $empresas->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Formulario">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empresa colaboradora' : 'Nueva empresa colaboradora' }}</x-slot:cabecera>
        <div class="grid sm:grid-cols-2 gap-3">
                    <x-campo label="Nombre" :req="true" error="nombre" class="sm:col-span-2"><input class="inp" wire:model="nombre"></x-campo>
                    <x-campo label="RUC" error="ruc"><input class="inp" wire:model="ruc" inputmode="numeric" maxlength="13"></x-campo>
                    <x-campo label="% de descuento" :req="true" error="porcentaje_descuento"><input type="number" step="0.01" min="0" max="100" class="inp" wire:model="porcentaje_descuento"></x-campo>
                    <x-campo label="Contacto" error="contacto"><input class="inp" wire:model="contacto"></x-campo>
                    <x-campo label="Teléfono" error="telefono"><input class="inp" wire:model="telefono"></x-campo>
                </div>
        <x-slot:pie>
                    <span class="muted text-[12px] mr-auto" wire:dirty>Cambios sin guardar</span>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar accion="guardar" texto="Guardar" cargando="Guardando…" />
                </x-slot:pie>
    </x-modal>

    <x-modal model="eliminandoId" tamano="sm" titulo="Eliminar empresa colaboradora">
        @if ($porEliminar)
        <div class="space-y-2">
                    <p class="font-semibold">{{ $porEliminar->nombre }}</p>
                    <p>Se eliminará el convenio. {{ $porEliminar->clientes_count }} {{ $porEliminar->clientes_count === 1 ? 'cliente quedará' : 'clientes quedarán' }} en 'No aplica'. Las órdenes ya emitidas no cambian.</p>
                    <p class="muted text-[12.5px]">El superadmin puede restaurarlo desde Sistema &gt; Registros eliminados (los clientes no se vuelven a vincular solos).</p>
                </div>
        @endif
        <x-slot:pie>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar tipo="button" wire:click="eliminar" accion="eliminar" texto="Eliminar" cargando="Eliminando…" />
                </x-slot:pie>
    </x-modal>
</div>
