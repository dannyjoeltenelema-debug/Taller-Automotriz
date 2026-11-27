@php
    $empresa = \App\Models\Empresa::actual();
    $principal = \App\Support\Catalogos::sedePrincipal();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Consulta de vehículo' }} · {{ $empresa?->razon_social ?? config('app.name') }}</title>
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ config('taller.colores.azul') }}">
    @include('partials.iconos', ['empresa' => $empresa])
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui min-h-dvh flex flex-col">
    @include('partials.topbar-publico')

    <main class="flex-1 w-full pagina-entra">
        {{ $slot }}
    </main>

    {{-- Pie: dirección de la sede principal (de la BD). --}}
    <footer class="border-t border-[var(--c-border)] bg-white text-center muted text-[12.5px] py-4 px-4 space-y-0.5">
        <div class="font-semibold text-azul-800">{{ $empresa?->razon_social }}</div>
        @if ($principal)
            <div class="inline-flex items-center gap-1"><x-icono nombre="sedes" :tamano="14" /> {{ $principal->nombre }}{{ $principal->direccion ? ' — '.$principal->direccion : '' }}@if ($principal->telefono) · Tel. {{ $principal->telefono }}@endif</div>
        @endif
        <div>RUC {{ $empresa?->ruc }}</div>
    </footer>
    @include('partials.toasts')
</body>
</html>
