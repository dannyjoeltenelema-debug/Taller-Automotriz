{{--
 | Campos de un vehículo. Los usan el formulario de vehículo y el registro rápido de la OT.
 | La validación real está en App\Support\ReglasVehiculo. El slot agrega campos al final de la misma grilla.
--}}
@props(['prefijo' => '', 'marcas' => collect(), 'columnas' => 'sm:grid-cols-2'])
@php($p = $prefijo === '' ? '' : $prefijo.'.')
<div class="grid {{ $columnas }} gap-3">
    <x-campo label="Placa" :req="true" :error="$p.'placa'">
        <div class="inp-con-icono"><x-icono-vehiculo :tamano="20" class="inp-icono" /><input class="inp inp-placa" wire:model.live.blur="{{ $p }}placa" x-data x-filtro="'placa'" maxlength="8" placeholder="ABC-1234" autocomplete="off" autocapitalize="characters" spellcheck="false"></div>
    </x-campo>
    <x-campo label="Marca" :req="true" :error="$p.'marca'">
        <x-combobox-marca :model="$p.'marca'" :marcas="$marcas" />
    </x-campo>
    <x-campo label="Modelo" :req="true" :error="$p.'modelo'">
        <input class="inp" wire:model="{{ $p }}modelo" maxlength="{{ config('taller.vehiculos.modelo_max') }}" autocomplete="off">
    </x-campo>
    <x-campo label="Año" :req="true" :error="$p.'anio'">
        <input class="inp" wire:model="{{ $p }}anio" x-data x-filtro="'digitos'" inputmode="numeric" maxlength="4" placeholder="{{ now()->format('Y') }}" autocomplete="off">
    </x-campo>
    <x-campo label="Color" :req="true" :error="$p.'color'">
        <input class="inp" wire:model="{{ $p }}color" x-data x-filtro="'letras'" maxlength="40" autocomplete="off">
    </x-campo>
    <x-campo label="Tipo de combustible" :req="true" :error="$p.'tipo_combustible'">
        <select class="inp" wire:model="{{ $p }}tipo_combustible">
            @foreach (\App\Enums\TipoCombustible::opciones() as $k => $v)<option value="{{ $k }}" wire:key="comb-{{ $k }}">{{ $v }}</option>@endforeach
        </select>
    </x-campo>
    {{-- Campos extra en la misma grilla (p. ej. las fotos compactas del registro rápido). --}}
    {{ $slot }}
</div>
