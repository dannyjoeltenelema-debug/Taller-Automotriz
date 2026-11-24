<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">Datos del taller</h1>
            <div class="page-sub">Se usan en el encabezado del panel, el PDF de la OT, la etiqueta QR y el botón de WhatsApp del portal</div>
        </div>
    </div>

    <form class="panel max-w-[820px]" wire:submit="guardar" novalidate x-data="focoEnError('guardar')">
        <div class="panel-body grid sm:grid-cols-2 gap-3">
            <x-campo label="Razón social" :req="true" error="form.razon_social" class="sm:col-span-2"><input class="inp" wire:model="form.razon_social" maxlength="150" autocomplete="off"></x-campo>
            <x-campo label="RUC" :req="true" error="form.ruc"><input class="inp" wire:model="form.ruc" x-filtro="'digitos'" inputmode="numeric" maxlength="13" autocomplete="off"></x-campo>
            <x-campo label="IVA (%)" :req="true" error="form.iva_porcentaje"><input class="inp" wire:model="form.iva_porcentaje" x-filtro="'decimal'" inputmode="decimal" maxlength="6" autocomplete="off"></x-campo>
            <x-campo label="Teléfono / WhatsApp" error="form.telefono"><input class="inp" wire:model="form.telefono" inputmode="tel" maxlength="14" autocomplete="off"></x-campo>
            <x-campo label="Correo" error="form.email"><input type="text" inputmode="email" class="inp" wire:model="form.email" x-filtro="'correo'" maxlength="120" autocomplete="off"></x-campo>
            <x-campo label="Dirección" error="form.direccion" class="sm:col-span-2"><input class="inp" wire:model="form.direccion" maxlength="255" autocomplete="off"></x-campo>
        </div>
        <div class="panel-pie">
            <span class="muted text-[12px] mr-auto" wire:dirty>{{ __('panel.sin_guardar') }}</span>
            <x-boton-guardar />
        </div>
    </form>
</div>
