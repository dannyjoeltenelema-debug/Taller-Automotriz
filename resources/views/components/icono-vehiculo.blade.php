{{--
 | Ícono de vehículo (public/images/vehiculo_icono-{32,64,128}.webp con PNG de respaldo; los genera
 | `php artisan taller:icono-vehiculo`). Decorativo: alt="".
 |   <x-icono-vehiculo :tamano="20" />  ·  <x-icono-vehiculo :tamano="48" :lazy="false" />
--}}
@props(['tamano' => 32, 'lazy' => true])
@php
    $tamanos = \App\Console\Commands\GenerarIconoVehiculo::TAMANOS;
    $elegir = fn (int $px) => collect($tamanos)->first(fn ($t) => $t >= $px) ?? end($tamanos);
    $uno = $elegir((int) $tamano);
    $dos = $elegir((int) $tamano * 2);
@endphp
<picture {{ $attributes->merge(['class' => 'inline-flex shrink-0']) }}>
    <source type="image/webp" srcset="{{ asset("images/vehiculo_icono-{$uno}.webp") }} 1x, {{ asset("images/vehiculo_icono-{$dos}.webp") }} 2x">
    <img src="{{ asset("images/vehiculo_icono-{$uno}.png") }}" srcset="{{ asset("images/vehiculo_icono-{$dos}.png") }} 2x"
         width="{{ $tamano }}" height="{{ $tamano }}" alt="" @if ($lazy) loading="lazy" @endif decoding="async" class="icono-vehiculo">
</picture>
