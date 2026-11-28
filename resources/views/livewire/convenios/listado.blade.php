<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Empresas colaboradoras</h1>
            <div class="page-sub">Empresas con las que el taller tiene convenio.</div>
        </div>
        <x-boton variante="acento" icono="mas" wire:click="nuevo" accion="nuevo">Nueva empresa</x-boton>
    </div>

    <div class="panel">
        <div class="tbl-wrap tbl-listado">
            <table class="tbl">
                <thead><tr><th>Empresa</th><th>RUC</th><th>Contacto</th><th class="num">Clientes</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($empresas as $e)
                    <tr wire:key="emp-{{ $e->id }}" data-fila="emp-{{ $e->id }}">
                        <td class="font-medium">{{ $e->nombre }}</td>
                        <td>{{ $e->ruc ?? '—' }}</td>
                        <td>{{ $e->contacto ?? '—' }}</td>
                        <td class="num">{{ $e->clientes_count }}</td>
                        <td class="acciones">
                            @can('empresas.editar')
                                <button class="btn btn-sm" wire:click="editar({{ $e->id }})">Editar</button>
                                <button class="btn btn-sm" wire:click="abrirAgregar({{ $e->id }})">{{ __('convenios.agregar.boton') }}</button>
                            @endcan
                            @can('empresas.eliminar')
                                <button class="btn btn-sm btn-texto-peligro" wire:click="confirmarEliminar({{ $e->id }})">Eliminar</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="5" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($empresas->hasPages())<div class="panel-paginas">{{ $empresas->links() }}</div>@endif
    </div>

    <x-modal model="modal" tamano="md" submit="guardar" titulo="Empresa colaboradora">
        <x-slot:cabecera>{{ $editandoId ? 'Editar empresa colaboradora' : 'Nueva empresa colaboradora' }}</x-slot:cabecera>
        <div class="form-alineado grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
            <x-campo label="Nombre" :req="true" error="nombre" class="sm:col-span-2"><input class="inp" wire:model="nombre" maxlength="150" autocomplete="off"></x-campo>
            <x-campo label="RUC (opcional)" error="ruc"><input class="inp" wire:model="ruc" x-filtro="'digitos'" inputmode="numeric" maxlength="13" placeholder="13 dígitos" autocomplete="off"></x-campo>
            <x-campo label="Contacto (opcional)" error="contacto"><input class="inp" wire:model="contacto" maxlength="120" autocomplete="off"></x-campo>
        </div>
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar />
        </x-slot:pie>
    </x-modal>

    {{-- Agregar clientes: buscador (1 consulta, máx. config) + lista de los clientes de la empresa con "Quitar". --}}
    <x-modal model="agregandoId" tamano="md" titulo="Agregar clientes">
        <x-slot:cabecera>{{ __('convenios.agregar.titulo', ['empresa' => $agregando?->nombre]) }}</x-slot:cabecera>
        @if ($agregando)
            <div class="space-y-4">
                <div>
                    <input type="search" class="inp w-full" wire:model.live.debounce.300ms="buscarCliente" placeholder="{{ __('convenios.agregar.buscar') }}" aria-label="{{ __('convenios.agregar.buscar') }}" autocomplete="off">
                    <div class="mt-2 border border-[var(--c-border)]" wire:loading.class="opacity-60" wire:target="buscarCliente">
                        @if (trim($buscarCliente) === '')
                            <p class="muted text-[12.5px] px-3 py-2">{{ __('convenios.agregar.escriba') }}</p>
                        @else
                            <table class="tbl">
                                <tbody>
                                @forelse ($this->resultados as $c)
                                    <tr wire:key="res-{{ $c->id }}">
                                        <td>
                                            <div class="font-medium">{{ $c->nombres }}</div>
                                            <div class="muted text-[12px]">{{ $c->numero_documento }}@if ($c->empresaColaboradora) · {{ __('convenios.agregar.de_otra', ['empresa' => $c->empresaColaboradora->nombre]) }}@endif</div>
                                        </td>
                                        <td class="acciones"><button type="button" class="btn btn-sm" wire:click="agregarCliente({{ $c->id }})" wire:loading.attr="disabled" wire:target="agregarCliente({{ $c->id }})">{{ __('convenios.agregar.boton') }}</button></td>
                                    </tr>
                                @empty
                                    <tr><td class="muted text-[12.5px]">{{ __('convenios.agregar.sin_resultados') }}</td></tr>
                                @endforelse
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>

                <div>
                    <div class="campos-titulo">{{ __('convenios.agregar.lista', ['empresa' => $agregando->nombre]) }} ({{ $agregando->clientes_count }})</div>
                    <div class="border border-[var(--c-border)] max-h-64 overflow-y-auto">
                        <table class="tbl">
                            <tbody>
                            @forelse ($this->clientesEmpresa as $c)
                                <tr wire:key="de-{{ $c->id }}">
                                    <td><span class="font-medium">{{ $c->nombres }}</span> <span class="muted text-[12px]">{{ $c->numero_documento }}</span></td>
                                    <td class="acciones"><button type="button" class="btn btn-sm btn-texto-peligro" wire:click="quitarCliente({{ $c->id }})" wire:loading.attr="disabled" wire:target="quitarCliente({{ $c->id }})">{{ __('convenios.agregar.quitar') }}</button></td>
                                </tr>
                            @empty
                                <tr><td class="muted text-[12.5px]">{{ __('convenios.agregar.lista_vacia') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($agregando->clientes_count > $this->clientesEmpresa->count())
                        <p class="muted text-[12px] mt-1">{{ __('convenios.agregar.mostrando', ['n' => $this->clientesEmpresa->count(), 'total' => $agregando->clientes_count]) }}</p>
                    @endif
                </div>
            </div>
        @endif
        <x-slot:pie>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('convenios.agregar.cerrar') }}</button>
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
