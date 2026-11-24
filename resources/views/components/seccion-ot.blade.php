{{-- Tarjeta de sección del formulario de OT: una sola caja (borde 1px, radio y padding definidos una vez en .seccion-ot),
     número + título en mayúsculas pequeñas + una línea de ayuda y, a la derecha, acciones opcionales de la sección. --}}
@props(['id', 'numero' => null, 'titulo', 'ayuda' => null, 'acciones' => null])
<section id="{{ $id }}" {{ $attributes->merge(['class' => 'seccion-ot']) }}>
    <header class="seccion-ot-head">
        <div class="min-w-0">
            <h2 class="seccion-ot-titulo">@if ($numero)<span class="seccion-ot-num">{{ $numero }}.</span> @endif{{ $titulo }}</h2>
            @if ($ayuda)<p class="seccion-ot-ayuda">{{ $ayuda }}</p>@endif
        </div>
        {{ $acciones }}
    </header>
    {{ $slot }}
</section>
