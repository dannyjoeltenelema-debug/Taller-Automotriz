{{--
 | Tarjeta blanca con borde gris 200, radio de 8 px y encabezado opcional (título + acciones).
 |   <x-tarjeta titulo="Historial"> … </x-tarjeta>
 |   <x-tarjeta titulo="Sedes" :sin-relleno="true"><x-slot:acciones>…</x-slot:acciones> <table>…</table> </x-tarjeta>
--}}
@props(['titulo' => null, 'acciones' => null, 'sinRelleno' => false, 'icono' => null])
<section {{ $attributes->merge(['class' => 'tarjeta']) }}>
    @if ($titulo || $acciones)
        <header class="tarjeta-cab">
            <h2 class="seccion-titulo flex items-center gap-2 min-w-0">@if ($icono)<x-icono :nombre="$icono" :tamano="18" />@endif<span class="truncate">{{ $titulo }}</span></h2>
            @if ($acciones)<div class="flex items-center gap-2 shrink-0">{{ $acciones }}</div>@endif
        </header>
    @endif
    @if ($sinRelleno)
        {{ $slot }}
    @else
        <div class="tarjeta-cuerpo">{{ $slot }}</div>
    @endif
</section>
