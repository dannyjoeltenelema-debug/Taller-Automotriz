<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Datos del taller</h1>
            <div class="page-sub">Se usan en el encabezado del panel, el PDF de la OT, la etiqueta QR y el botón de WhatsApp del portal</div>
        </div>
    </div>

    <section class="panel max-w-[820px] mb-4" aria-labelledby="titulo-logo">
        <div class="panel-body">
            <div class="lbl" id="titulo-logo">{{ __('configuracion.logo.titulo') }}</div>
            <div class="flex flex-wrap items-center gap-4">
                <div class="logo-vista" wire:loading.class="opacity-60" wire:target="logoArchivo,quitarLogo">
                    @if ($empresa?->logo)
                        <img src="{{ $empresa->logoUrl() }}" alt="{{ __('configuracion.logo.titulo') }}" wire:key="logo-{{ $empresa->updated_at?->getTimestamp() }}">
                    @else
                        <span class="muted text-[12px]">{{ __('configuracion.logo.sin_logo') }}</span>
                    @endif
                </div>
                <div class="flex items-center gap-2">
                    @can('taller.editar')
                        <label class="btn" wire:loading.attr="disabled" wire:target="logoArchivo">
                            <span wire:loading.remove wire:target="logoArchivo">{{ $empresa?->logo ? __('configuracion.logo.cambiar') : __('configuracion.logo.subir') }}</span>
                            <span wire:loading wire:target="logoArchivo">{{ __('configuracion.logo.subiendo') }}</span>
                            <input type="file" class="sr-only" wire:model="logoArchivo" accept=".png,.jpg,.jpeg,.webp,.ico,image/png,image/jpeg,image/webp,image/x-icon,image/vnd.microsoft.icon">
                        </label>
                        @if ($empresa?->logo)
                            <button type="button" class="btn btn-texto-peligro" wire:click="quitarLogo" wire:loading.attr="disabled" wire:target="quitarLogo">{{ __('configuracion.logo.quitar') }}</button>
                        @endif
                    @endcan
                </div>
            </div>
            <p class="muted text-[12px] mt-2">{{ __('configuracion.logo.ayuda') }}</p>
            @error('logoArchivo') <div class="err">{{ $message }}</div> @enderror
        </div>
    </section>

    <form class="panel max-w-[820px]" wire:submit="guardar" novalidate x-data="focoEnError('guardar')">
        <div class="panel-body form-alineado grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1">
            <x-campo label="Razón social" :req="true" error="form.razon_social" class="sm:col-span-2"><input class="inp" wire:model="form.razon_social" maxlength="150" autocomplete="off"></x-campo>
            <x-campo label="RUC" :req="true" error="form.ruc"><input class="inp" wire:model="form.ruc" x-filtro="'digitos'" inputmode="numeric" maxlength="13" autocomplete="off"></x-campo>
            <x-campo label="Teléfono / WhatsApp" error="form.telefono"><input class="inp" wire:model="form.telefono" inputmode="tel" maxlength="14" autocomplete="off"></x-campo>
            <x-campo label="Correo" error="form.email"><input type="text" inputmode="email" class="inp" wire:model="form.email" x-filtro="'correo'" maxlength="120" autocomplete="off"></x-campo>
            <x-campo label="Dirección" error="form.direccion" class="sm:col-span-2"><input class="inp" wire:model="form.direccion" maxlength="255" autocomplete="off"></x-campo>
        </div>
        <div class="panel-pie">
            <span class="muted text-[12px] mr-auto" wire:dirty wire:target="form">{{ __('panel.sin_guardar') }}</span>
            <x-boton-guardar />
        </div>
    </form>
</div>
