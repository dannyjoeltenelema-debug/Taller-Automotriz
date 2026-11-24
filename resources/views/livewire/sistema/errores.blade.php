@php
    use App\Livewire\Sistema\Errores;
    use App\Models\RegistroError;
    $d = $this->detalle;
@endphp
<div class="anim-aparece">
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Registro de errores</h1>
            <div class="page-sub">Qué falló, a quién, en qué pantalla, componente y acción. Un mismo error se agrupa en una fila y suma ocurrencias</div>
        </div>
        <button class="btn" wire:click="exportarPdf" wire:loading.attr="disabled" wire:target="exportarPdf">
            <span wire:loading.remove wire:target="exportarPdf">Exportar PDF</span><span wire:loading wire:target="exportarPdf">Generando…</span>
        </button>
    </div>

    @include('livewire.sistema.partials.pestanas-errores', ['activa' => 'errores'])

    <div class="panel">
        <div class="filtros">
            <input class="inp w-64" type="search" placeholder="Buscar mensaje, URL, componente o ERR-…" wire:model.live.debounce.300ms="buscar" aria-label="Buscar">
            <select class="inp w-auto" wire:model.live="estado" aria-label="Estado">
                <option value="abiertos" wire:key="e-abiertos">Sin resolver</option>
                <option value="resueltos" wire:key="e-resueltos">Resueltos</option>
                <option value="todos" wire:key="e-todos">Todos</option>
            </select>
            <select class="inp w-auto" wire:model.live="tipo" aria-label="Tipo">
                <option value="" wire:key="t-todos">Todos los tipos</option>
                @foreach ($tipos as $k => $v)<option value="{{ $k }}" wire:key="t-{{ $k }}">{{ $v }}</option>@endforeach
            </select>
            <select class="inp w-auto" wire:model.live="nivel" aria-label="Nivel">
                <option value="" wire:key="n-todos">Todos los niveles</option>
                @foreach ($niveles as $k => $v)<option value="{{ $k }}" wire:key="n-{{ $k }}">{{ $v }}</option>@endforeach
            </select>
            <select class="inp w-auto" wire:model.live="usuario" aria-label="Usuario">
                <option value="" wire:key="u-todos">Todos los usuarios</option>
                @foreach ($this->usuarios as $u)<option value="{{ $u->id }}" wire:key="u-{{ $u->id }}">{{ $u->name }}</option>@endforeach
            </select>
            <label class="flex items-center gap-1 text-[12px] font-normal">Desde <input type="date" class="inp w-auto" wire:model.live="desde"></label>
            <label class="flex items-center gap-1 text-[12px] font-normal">Hasta <input type="date" class="inp w-auto" wire:model.live="hasta"></label>
            <button class="btn btn-sm" wire:click="limpiarFiltros">Limpiar</button>
            @error('desde')<span class="err">{{ $message }}</span>@enderror
            @error('hasta')<span class="err">{{ $message }}</span>@enderror
        </div>

        <div class="tbl-wrap tbl-listado relative">
            <x-skeleton-tabla target="buscar,estado,tipo,nivel,usuario,desde,hasta,limpiarFiltros" :filas="6" />
            <table class="tbl">
                <thead><tr><th>Código</th><th>Nivel</th><th>Tipo</th><th>Mensaje</th><th>Componente / ruta</th><th class="num">Veces</th><th>Última vez</th><th>Usuario</th><th class="acciones">Acciones</th></tr></thead>
                <tbody>
                @forelse ($registros as $r)
                    <tr wire:key="err-{{ $r->id }}" @class(['muted' => $r->resuelto_at])>
                        <td class="codigo-err whitespace-nowrap">{{ $r->codigo }}</td>
                        <td><span class="badge nivel-{{ $r->nivel }}">{{ $niveles[$r->nivel] ?? $r->nivel }}</span></td>
                        <td class="whitespace-nowrap">{{ $tipos[$r->tipo] ?? $r->tipo }}</td>
                        <td class="break-all">{{ Str::limit($r->mensaje, 110) }}</td>
                        <td class="text-[12.5px] break-all">
                            @if ($r->componente_livewire)
                                {{ $r->componente_livewire }} <span class="muted">→ {{ $r->accion_livewire ?? '—' }}</span>
                            @else
                                {{ $r->ruta_nombre ?? Str::limit((string) $r->url, 60) }}
                            @endif
                        </td>
                        <td class="num">{{ number_format($r->ocurrencias, 0, ',', '.') }}</td>
                        <td class="whitespace-nowrap">{{ $r->ultima_vez?->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $r->user?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap text-right">
                            <button type="button" class="link text-[12.5px]" wire:click="verDetalle({{ $r->id }})" wire:loading.attr="disabled" wire:target="verDetalle({{ $r->id }})">Detalle</button>
                        </td>
                    </tr>
                @empty
                    <tr class="fila-vacia"><td colspan="9">Sin errores {{ $estado === 'abiertos' ? 'sin resolver' : '' }} con estos filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($registros->hasPages())
            <div class="panel-paginas">{{ $registros->links() }}</div>
        @endif
    </div>

    {{-- ── Detalle del error ── --}}
    <x-modal model="detalleId" tamano="lg" titulo="Detalle del error" :fuera="true">
        <x-slot:cabecera>@if ($d)<span class="codigo-err">{{ $d->codigo }}</span> · <span class="badge nivel-{{ $d->nivel }}">{{ RegistroError::NIVELES[$d->nivel] ?? $d->nivel }}</span> {{ RegistroError::TIPOS[$d->tipo] ?? $d->tipo }}@endif</x-slot:cabecera>
        @if ($d)
                <div class="space-y-3 text-[13px]" wire:key="det-{{ $d->id }}">
                    <div class="break-all"><strong>{{ $d->mensaje }}</strong></div>
                    <table class="w-full text-[12.5px]">
                        <tr><td class="muted pr-3 w-36 align-top">Excepción</td><td class="break-all">{{ $d->clase_excepcion ?? '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Archivo</td><td class="break-all">{{ $d->archivo ? $d->archivo.':'.$d->linea : '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Petición</td><td class="break-all">{{ $d->metodo }} {{ $d->url ?? '—' }} @if ($d->codigo_http)<span class="muted">→ {{ $d->codigo_http }}</span>@endif</td></tr>
                        <tr><td class="muted pr-3 align-top">Ruta</td><td>{{ $d->ruta_nombre ?? '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Componente</td><td class="break-all">{{ $d->componente_livewire ? $d->componente_livewire.' → '.$d->accion_livewire : '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Usuario</td><td>{{ $d->user ? $d->user->name.' ('.$d->user->cedula.')' : 'Sin sesión' }} · IP {{ $d->ip ?? '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Navegador</td><td class="break-all text-[12px]">{{ $d->user_agent ?? '—' }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Ocurrencias</td><td>{{ number_format($d->ocurrencias, 0, ',', '.') }} · primera {{ $d->primera_vez?->format('d/m/Y H:i:s') }} · última {{ $d->ultima_vez?->format('d/m/Y H:i:s') }}</td></tr>
                        <tr><td class="muted pr-3 align-top">Estado</td><td>{{ $d->resuelto_at ? 'Resuelto el '.$d->resuelto_at->format('d/m/Y H:i').' por '.($d->resueltoPor?->name ?? '—') : 'Sin resolver' }}</td></tr>
                    </table>

                    @if ($d->traza)
                        <div>
                            <div class="lbl">Traza <span class="muted font-normal">(líneas del proyecto resaltadas; las de vendor, plegadas)</span></div>
                            <div class="traza">@foreach (Errores::bloquesDeTraza($d->traza) as $i => $b)@if ($b['tipo'] === 'vendor')<details wire:key="tr-{{ $i }}"><summary>{{ count($b['lineas']) }} {{ count($b['lineas']) === 1 ? 'línea' : 'líneas' }} de vendor</summary><div class="traza-vendor">{{ implode("\n", $b['lineas']) }}</div></details>@else<div wire:key="tr-{{ $i }}" @class(['traza-propia' => $b['tipo'] === 'propia'])>{{ implode("\n", $b['lineas']) }}</div>@endif @endforeach</div>
                        </div>
                    @endif
                    <textarea class="hidden" data-detalle-texto readonly>{{ Errores::textoDe($d) }}</textarea>
                </div>
        @endif
        <x-slot:pie>
            @if ($d)
                    <span class="muted text-[12px] mr-auto" x-show="datos.copiado" x-cloak x-transition:enter="anim-enter" x-transition:enter-start="anim-oculto">Detalle copiado al portapapeles</span>
                    <button type="button" class="btn" @click="navigator.clipboard.writeText($refs.cuerpo.querySelector('[data-detalle-texto]').value).then(() => { datos.copiado = true; setTimeout(() => datos.copiado = false, 2500) })">Copiar detalle</button>
                    @if ($d->resuelto_at)
                        <button type="button" class="btn" wire:click="reabrir({{ $d->id }})" wire:loading.attr="disabled" wire:target="reabrir">Reabrir</button>
                    @else
                        <button type="button" class="btn btn-primary" wire:click="resolver({{ $d->id }})" wire:loading.attr="disabled" wire:target="resolver">
                            <span wire:loading.remove wire:target="resolver">Marcar resuelto</span><span wire:loading wire:target="resolver">Guardando…</span>
                        </button>
                    @endif
            @endif
        </x-slot:pie>
    </x-modal>
</div>
