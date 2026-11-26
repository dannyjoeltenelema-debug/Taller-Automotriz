@php($empresa = \App\Models\Empresa::actual())
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Acceso personal' }} · {{ $empresa?->razon_social ?? config('app.name') }}</title>
    <meta name="robots" content="noindex">
    @include('partials.iconos', ['empresa' => $empresa])
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui min-h-screen flex flex-col">
    @include('partials.topbar-publico', ['conAcceso' => false])

    <main class="flex-1 w-full flex items-start sm:items-center justify-center px-4 py-10">
        <div class="w-full max-w-sm">
            <div class="auth-card">
                {{ $slot }}
            </div>
        </div>
    </main>

    <footer class="border-t border-[var(--c-border)] bg-white text-center muted text-[12px] py-3 px-4">
        {{ $empresa?->razon_social }} · RUC {{ $empresa?->ruc }} · {{ $empresa?->direccion }}
    </footer>
    @include('partials.toasts')
</body>
</html>
