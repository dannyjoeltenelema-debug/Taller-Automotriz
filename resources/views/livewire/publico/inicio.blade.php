{{-- Portal del cliente: hero azul con la búsqueda en una tarjeta superpuesta. Mobile-first. --}}
<div>
    <section class="portal-hero">
        <h1>{{ __('portal.hero_titulo') }}</h1>
        <p>{{ __('portal.hero_texto') }}</p>
    </section>

    <div class="px-4 pb-12">
        <div class="portal-busqueda space-y-4">
            <div class="tarjeta anim-aparece-subir">
                <form class="tarjeta-cuerpo space-y-4 sm:p-6" wire:submit="consultar" novalidate>
                    <x-segmentado modelo="tipo" :live="true" :valor="$tipo" :opciones="__('portal.tipos')" :etiqueta="__('portal.buscar_por')" tamano="lg" :bloque="true" />

                    <div>
                        <label class="lbl" for="valor">{{ $tipo === 'placa' ? __('portal.etiqueta_placa') : __('portal.etiqueta_documento') }}</label>
                        <div class="inp-con-icono" wire:key="campo-{{ $tipo }}">
                            @if ($tipo === 'placa')
                                <x-icono-vehiculo :tamano="22" :lazy="false" class="inp-icono" />
                                <input id="valor" class="inp inp-placa @error('valor') inp-error @enderror" wire:model="valor" x-filtro="'placa'" maxlength="8"
                                       placeholder="{{ __('portal.placeholder_placa') }}" inputmode="text" autocomplete="off" autocapitalize="characters" autofocus
                                       @error('valor') aria-invalid="true" aria-describedby="valor-error" @enderror>
                            @else
                                <x-icono nombre="documento-id" :tamano="20" class="inp-icono" />
                                <input id="valor" class="inp @error('valor') inp-error @enderror" wire:model="valor" x-filtro="'digitos'" maxlength="13"
                                       placeholder="{{ __('portal.placeholder_documento') }}" inputmode="numeric" autocomplete="off" autofocus
                                       @error('valor') aria-invalid="true" aria-describedby="valor-error" @enderror>
                            @endif
                        </div>
                        @error('valor') @unless ($noEncontrado)<div class="err" id="valor-error">{{ $message }}</div>@endunless @enderror
                    </div>

                    <x-boton variante="acento" tipo="submit" tamano="lg" :bloque="true" accion="consultar">{{ __('portal.consultar') }}</x-boton>

                    <p class="ayuda flex items-center justify-center gap-1.5 text-center"><x-icono nombre="qr" :tamano="16" /> {{ __('portal.qr') }}</p>
                </form>
            </div>

            {{-- Consulta válida sin resultados: estado vacío amable, nunca una pantalla en blanco. --}}
            @if ($noEncontrado)
                <div class="tarjeta estado-vacio anim-aparece-subir" role="status" wire:key="sin-resultados" id="valor-error">
                    <x-icono nombre="buscar" :tamano="32" />
                    <p class="text-[14.5px] text-grafito">@error('valor'){{ $message }}@enderror</p>
                </div>
            @endif

            {{-- Cédula/RUC con varios vehículos: tarjetas para elegir. --}}
            @if ($opciones)
                <div class="space-y-2 anim-aparece-subir" wire:key="opciones">
                    <div>
                        <h2 class="seccion-titulo">{{ __('portal.seleccione') }}</h2>
                        <p class="ayuda">{{ __('portal.seleccione_ayuda') }}</p>
                    </div>
                    <div class="space-y-2 escalonado">
                        @foreach ($opciones as $o)
                            <a href="{{ route('publico.vehiculo', $o['token']) }}" wire:key="op-{{ $o['token'] }}" wire:navigate class="opcion-vehiculo">
                                <span class="vehiculo-icono-caja !w-12 !h-12"><x-icono-vehiculo :tamano="32" /></span>
                                <span class="min-w-0 flex-1">
                                    <span class="placa text-[16px] text-azul-800 block">{{ $o['placa'] }}</span>
                                    <span class="muted text-[13px] block truncate">{{ $o['detalle'] }}</span>
                                </span>
                                <x-icono nombre="flecha-der" class="muted" />
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
