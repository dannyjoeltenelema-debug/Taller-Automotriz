{{-- Tarjeta de sección del formulario de OT: una sola caja (borde 1px, radio y padding definidos una vez en .seccion-ot),
     número + título en mayúsculas pequeñas + una línea de ayuda. El id sirve de ancla para el resumen guiado. --}}
@props(['id', 'numero' => null, 'titulo', 'ayuda' => null])
<section id="{{ $id }}" {{ $attributes->merge(['class' => 'seccion-ot']) }}>
    <header class="seccion-ot-head">
        <h2 class="seccion-ot-titulo">@if ($numero)<span class="seccion-ot-num">{{ $numero }}.</span> @endif{{ $titulo }}</h2>
        @if ($ayuda)<p class="seccion-ot-ayuda">{{ $ayuda }}</p>@endif
    </header>
    {{ $slot }}
</section>
