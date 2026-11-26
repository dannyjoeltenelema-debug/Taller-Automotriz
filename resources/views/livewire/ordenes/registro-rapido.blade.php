<div>
    <x-modal model="modal" tamano="5xl" submit="guardar" titulo="Registro rápido de cliente y vehículo">
        <x-slot:cabecera>{{ $soloVehiculoDe ? 'Agregar vehículo a '.$titular?->nombres : 'Registro rápido de cliente y vehículo' }}</x-slot:cabecera>

        {{-- Escritorio: Cliente | Vehículo, cada uno con 2 columnas iguales y 4 filas de la misma altura (form-alineado),
             así las filas quedan a la par. Tablet: uno debajo del otro, 2 columnas. Móvil: una columna. --}}
        <div class="form-alineado grid lg:grid-cols-2 gap-x-6 gap-y-2 items-start">
            <fieldset class="min-w-0">
                <legend class="campos-titulo">Cliente</legend>
                @if ($soloVehiculoDe && $titular)
                    <div class="space-y-3">
                        <div><strong>{{ $titular->nombres }}</strong> <span class="muted">· {{ $titular->numero_documento }}</span></div>
                        <x-selector-convenio :cliente="$titular" />
                    </div>
                @else
                    <x-campos-cliente prefijo="cliente" :convenios="$convenios" :existente="$titular" :verificar="true" :alineado="true" />
                @endif
            </fieldset>
            <fieldset class="min-w-0">
                <legend class="campos-titulo">Vehículo</legend>
                <x-campos-vehiculo prefijo="vehiculo" :marcas="$marcas">
                    <div class="campo sm:col-span-2">
                        <span class="lbl" title="{{ __('vehiculos.fotos.titulo') }}">{{ __('vehiculos.fotos.titulo') }}</span>
                        <x-fotos-vehiculo :compacto="true" />
                    </div>
                </x-campos-vehiculo>
            </fieldset>
        </div>

        <x-slot:pie>
            <span class="muted text-[12px] mr-auto" wire:dirty wire:target="cliente,vehiculo">{{ __('panel.sin_guardar') }}</span>
            <button type="button" class="btn" x-on:click="cerrar()">{{ __('panel.cancelar') }}</button>
            <x-boton-guardar x-data="{ subiendo: false }" x-on:fotos-subiendo.window="subiendo = $event.detail" x-bind:disabled="subiendo" />
        </x-slot:pie>
    </x-modal>
</div>
