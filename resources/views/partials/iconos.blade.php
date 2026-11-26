{{-- Ícono de la pestaña y de la pantalla de inicio (iOS): los del logo del taller si hay; si no, el favicon por defecto. --}}
@if ($empresa?->favicon)
    <link rel="icon" type="image/png" sizes="32x32" href="{{ $empresa->faviconUrl() }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
@endif
@if ($empresa?->apple_touch_icon)
    <link rel="apple-touch-icon" sizes="180x180" href="{{ $empresa->appleTouchIconUrl() }}">
@endif
