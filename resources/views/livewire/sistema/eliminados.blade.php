<div>
    <div class="mb-3">
        <h1 class="page-title">Registros eliminados</h1>
        <div class="page-sub">Lo eliminado no se borra de la base de datos: desde aquí se puede restaurar</div>
    </div>

    <div class="panel">
        <div class="panel-head">Empresas colaboradoras</div>
        <div class="tbl-wrap">
            <table class="tbl">
                <thead><tr><th>Empresa</th><th>RUC</th><th class="num">% descuento</th><th>Eliminada el</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($convenios as $c)
                    <tr wire:key="del-conv-{{ $c->id }}">
                        <td class="font-medium">{{ $c->nombre }}</td>
                        <td>{{ $c->ruc ?? '—' }}</td>
                        <td class="num">{{ number_format($c->porcentaje_descuento, 2) }} %</td>
                        <td>{{ $c->deleted_at->format('d/m/Y H:i') }}</td>
                        <td class="acciones"><button class="btn btn-sm" wire:click="confirmarRestaurar({{ $c->id }})">Restaurar</button></td>
                    </tr>
                @empty
                    <x-tabla-vacia :cols="5" />
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($convenios->hasPages())<div class="panel-paginas">{{ $convenios->links() }}</div>@endif
    </div>

    <x-modal model="restaurandoId" tamano="sm" titulo="Restaurar empresa colaboradora">
        @if ($porRestaurar)
        <div class="space-y-2">
                    <p class="font-semibold">{{ $porRestaurar->nombre }}</p>
                    <p>El convenio vuelve a estar disponible para asignarlo a clientes.</p>
                    <p class="muted text-[12.5px]">Los clientes que tenía NO se vuelven a vincular solos: quedaron en 'No aplica' al eliminarlo. Asígnelos de nuevo desde Clientes si corresponde.</p>
                </div>
        @endif
        <x-slot:pie>
                    <button type="button" class="btn" x-on:click="cerrar()">Cancelar</button>
                    <x-boton-guardar tipo="button" wire:click="restaurar" accion="restaurar" texto="Restaurar" cargando="Restaurando…" />
                </x-slot:pie>
    </x-modal>
</div>
