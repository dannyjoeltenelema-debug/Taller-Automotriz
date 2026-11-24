<div>
    <div class="pagina-cab">
        <div>
            <div class="page-sub"><a href="{{ route('vehiculos.index') }}" wire:navigate class="link">Vehículos</a> /</div>
            <h1 class="page-title">{{ $vehiculo ? 'Editar vehículo '.$vehiculo->placa_formateada : 'Nuevo vehículo' }}</h1>
        </div>
        @if ($vehiculo)<x-boton-etiqueta :vehiculo="$vehiculo" />@endif
    </div>

    <form wire:submit="guardar" novalidate class="panel max-w-[920px]" x-data="focoEnError('guardar')">
        <div class="panel-head">Propietario</div>
        <div class="panel-body">
            @if ($this->cliente)
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <div><strong>{{ $this->cliente->nombres }}</strong> <span class="muted">· {{ $this->cliente->numero_documento }}</span></div>
                    <button type="button" class="btn btn-sm" wire:click="$set('cliente_id', null)">Cambiar</button>
                </div>
            @else
                <div class="relative">
                    <label class="lbl" for="veh-buscar-cliente">Cliente <span class="req">*</span></label>
                    <input type="search" id="veh-buscar-cliente" class="inp" wire:model.live.debounce.300ms="buscarCliente" placeholder="Buscar cliente por cédula/RUC o nombre" autocomplete="off">
                    @if ($this->resultadosCliente->isNotEmpty())
                        <div class="dropdown">
                            @foreach ($this->resultadosCliente as $r)
                                <button type="button" wire:click="seleccionarCliente({{ $r->id }})" wire:key="rc-{{ $r->id }}">{{ $r->nombres }} <span class="muted">· {{ $r->numero_documento }}</span></button>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="muted text-[12px] mt-1">¿Cliente nuevo? Regístrelo en <a href="{{ route('clientes.index') }}" wire:navigate class="link">Clientes</a> o use el registro rápido de la OT.</div>
            @endif
            @error('cliente_id') <div class="err">{{ $message }}</div> @enderror
        </div>

        <div class="panel-head border-t border-[var(--c-border)]">Datos del vehículo</div>
        <div class="panel-body">
            <x-campos-vehiculo :marcas="$marcas" columnas="sm:grid-cols-2 lg:grid-cols-3" />
        </div>

        <div class="panel-head border-t border-[var(--c-border)]">{{ __('vehiculos.fotos.titulo') }}</div>
        <div class="panel-body space-y-3">
            @if ($guardadas->isNotEmpty())
                <x-galeria-fotos :vehiculo="$vehiculo" :fotos="$guardadas" eliminar="eliminarFoto" />
            @endif
            <x-fotos-vehiculo :existentes="$guardadas->count()" />
        </div>

        <div class="panel-pie">
            <span class="muted text-[12px] mr-auto" wire:dirty>{{ __('panel.sin_guardar') }}</span>
            <a href="{{ $vehiculo ? route('vehiculos.show', $vehiculo) : route('vehiculos.index') }}" wire:navigate class="btn">{{ __('panel.cancelar') }}</a>
            <x-boton-guardar x-data="{ subiendo: false }" x-on:fotos-subiendo.window="subiendo = $event.detail" x-bind:disabled="subiendo" />
        </div>
    </form>
</div>
