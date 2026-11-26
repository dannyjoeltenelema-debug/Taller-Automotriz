{{--
 | Marca del taller: {LOGO} Nombre. Único componente para la barra del panel, el portal y las páginas de acceso.
 | Sin logo solo se ve el nombre. Al subir o quitar el logo en Datos del taller, el evento "marca-empresa-actualizada"
 | cambia la imagen sin recargar (la barra del panel es persistente y no se vuelve a renderizar al navegar).
--}}
@props(['empresa' => null])
@php($logo = $empresa?->logoUrl())
<span {{ $attributes->merge(['class' => 'marca-empresa']) }} x-data="{ logo: @js($logo) }" x-on:marca-empresa-actualizada.window="logo = $event.detail.logo">
    <img {!! $logo ? 'src="'.e($logo).'"' : 'style="display: none"' !!} x-bind:src="logo" x-show="logo" alt="" class="marca-logo" height="30">
    <span class="marca-nombre">{{ $empresa?->razon_social ?? config('app.name') }}</span>
</span>
