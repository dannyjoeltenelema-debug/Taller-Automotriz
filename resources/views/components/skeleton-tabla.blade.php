@props(['target', 'filas' => 6])
{{--
 | Skeleton sobre una tabla mientras Livewire procesa una búsqueda, filtro o página: barras grises con un shimmer
 | suave (movimiento.css; sin shimmer con prefers-reduced-motion). Va dentro de un contenedor "relative".
--}}
<div wire:loading.delay wire:target="{{ $target }},gotoPage,nextPage,previousPage" class="absolute inset-0 bg-white/70 z-[3] p-4 space-y-3" aria-hidden="true">
    @for ($i = 0; $i < $filas; $i++)<div class="skel" style="width: {{ 92 - $i * 7 }}%"></div>@endfor
</div>
