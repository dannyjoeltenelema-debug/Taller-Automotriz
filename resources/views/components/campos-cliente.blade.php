{{--
 | Campos de un cliente. Único lugar donde se dibujan: los usan Clientes (alta/edición) y el registro rápido de la OT.
 | Filtro de teclado y pegado en el navegador (x-filtro); la validación real está en App\Support\ReglasCliente.
 |
 | - prefijo:   propiedad de Livewire que contiene los campos ("cliente"); vacío = propiedades sueltas.
 | - existente: cliente ya registrado con ese documento (solo se muestran el documento y el aviso).
 | - verificar: consulta al salir del documento si ya existe (registro rápido).
 | - alineado:  grilla de 4 filas iguales (Tipo|Número, Nombre|Teléfono, Correo|Empresa, Dirección) para alinear con
 |              la de Vehículo en el registro rápido. Sin él, la disposición de siempre (Clientes).
--}}
@props(['prefijo' => '', 'convenios' => collect(), 'existente' => null, 'verificar' => false, 'alineado' => false])
@php($p = $prefijo === '' ? '' : $prefijo.'.')
<div class="grid sm:grid-cols-2 gap-3" x-data="camposCliente({ prefijo: @js($prefijo), placeholders: @js(__('clientes.placeholders')) })">
    <x-campo label="Tipo de documento" :req="true" :error="$p.'tipo_documento'">
        <select class="inp" x-model="tipo">
            @foreach (\App\Models\Cliente::TIPOS_DOCUMENTO as $k => $v)<option value="{{ $k }}" wire:key="doc-{{ $k }}">{{ $v }}</option>@endforeach
        </select>
    </x-campo>
    <x-campo label="Número de documento" :req="true" :error="$p.'numero_documento'">
        <input class="inp" @if ($verificar) wire:model.live.blur="{{ $p }}numero_documento" @else wire:model="{{ $p }}numero_documento" @endif data-foco autocomplete="off"
               x-filtro="filtroDocumento" x-bind:maxlength="largoDocumento" x-bind:inputmode="tipo === 'pasaporte' ? 'text' : 'numeric'" x-bind:placeholder="placeholders[tipo]">
    </x-campo>
    @if ($existente)
        <div class="sm:col-span-2 alert alert-info" wire:key="cliente-existente-{{ $existente->id }}">{{ __('convenios.cliente_existente', ['nombre' => $existente->nombres]) }}</div>
        <x-selector-convenio :cliente="$existente" class="sm:col-span-2" wire:key="conv-existente-{{ $existente->id }}" />
    @else
        <x-campo label="Nombre / Razón social" :req="true" :error="$p.'nombres'" :class="$alineado ? '' : 'sm:col-span-2'" wire:key="{{ $p }}campo-nombres">
            <input class="inp" wire:model="{{ $p }}nombres" maxlength="150" x-filtro="tipo === 'ruc' ? 'razon' : 'letras'" autocomplete="off">
        </x-campo>
        <x-campo label="Teléfono WhatsApp" :req="true" :error="$p.'telefono'" wire:key="{{ $p }}campo-telefono">
            <input class="inp" wire:model="{{ $p }}telefono" inputmode="tel" maxlength="10" x-filtro="'digitos'" placeholder="09XXXXXXXX" autocomplete="off">
        </x-campo>
        <x-campo label="Correo (opcional)" :error="$p.'email'" wire:key="{{ $p }}campo-email">
            <input type="text" inputmode="email" class="inp" wire:model="{{ $p }}email" maxlength="120" x-filtro="'correo'" autocomplete="off" autocapitalize="none">
        </x-campo>
        @if ($alineado)
            <x-selector-convenio :model="$p.'empresa_colaboradora_id'" :convenios="$convenios" wire:key="{{ $p }}campo-convenio" />
        @endif
        <x-campo label="Dirección (opcional)" :error="$p.'direccion'" class="sm:col-span-2" wire:key="{{ $p }}campo-direccion">
            <input class="inp" wire:model="{{ $p }}direccion" maxlength="255" autocomplete="off">
        </x-campo>
        @unless ($alineado)
            <x-selector-convenio :model="$p.'empresa_colaboradora_id'" :convenios="$convenios" class="sm:col-span-2" wire:key="{{ $p }}campo-convenio" />
        @endunless
    @endif
</div>
