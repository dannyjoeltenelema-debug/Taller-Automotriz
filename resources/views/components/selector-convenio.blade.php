{{--
    Convenio (empresa colaboradora) de un cliente. Único lugar donde se dibuja este select:
    lo usan Clientes (alta/edición) y el registro rápido de la OT.

    - Editable:     <x-selector-convenio model="empresa_colaboradora_id" :convenios="$convenios" />
    - Solo lectura: <x-selector-convenio :cliente="$cliente" />   (cliente existente: no se cambia aquí)

    $convenios sale de App\Support\Catalogos::convenios() (caché, sin eliminadas): la vista no consulta la BD.
    En solo lectura, el cliente debe venir con empresaColaboradora cargada (eager loading).
--}}
@props(['model' => null, 'convenios' => collect(), 'cliente' => null, 'error' => null])
@php
    $porcentaje = fn ($p) => rtrim(rtrim(number_format((float) $p, 2, '.', ''), '0'), '.');
@endphp
<x-campo :label="__('convenios.etiqueta')" :error="$cliente ? null : ($error ?? $model)" {{ $attributes }}>
    @if ($cliente)
        @php $conv = $cliente->empresaColaboradora; @endphp
        <div class="inp bg-[var(--c-bg)] flex items-center justify-between gap-2" aria-readonly="true">
            <span>{{ $conv ? __('convenios.opcion', ['nombre' => $conv->nombre, 'porcentaje' => $porcentaje($conv->porcentaje_descuento)]) : __('convenios.no_aplica') }}</span>
            <a href="{{ route('clientes.index', ['editar' => $cliente->id]) }}" wire:navigate class="link text-[12px] shrink-0">{{ __('convenios.editar_cliente') }}</a>
        </div>
        <div class="muted text-[12px] mt-1">{{ __('convenios.solo_lectura') }}</div>
    @else
        <select class="inp" wire:model="{{ $model }}">
            <option value="" wire:key="conv-ninguno">{{ __('convenios.no_aplica') }}</option>
            @foreach ($convenios as $cv)
                <option value="{{ $cv->id }}" wire:key="conv-{{ $cv->id }}">{{ __('convenios.opcion', ['nombre' => $cv->nombre, 'porcentaje' => $porcentaje($cv->porcentaje_descuento)]) }}</option>
            @endforeach
        </select>
    @endif
</x-campo>
