{{--
 | Página de error del panel y del portal (403, 404, 419, 429, 500, 503) con la paleta de la empresa.
 | No debe fallar nunca: la empresa y la sesión se leen con rescue() (si la BD es lo que falló, igual se muestra).
 | El código ERR-XXXXXX lo pone App\Support\RegistroErrores al capturar el error en esta misma petición.
--}}
@php
    $codigo = (int) ($codigo ?? 500);
    $textos = __('errores.paginas.'.$codigo);
    $textos = is_array($textos) ? $textos : __('errores.paginas.'.($codigo >= 500 ? 500 : 404));
    $empresa = rescue(fn () => \App\Models\Empresa::actual(), null, false);
    $conSesion = rescue(fn () => auth()->check(), false, false);
    $referencia = \App\Support\RegistroErrores::codigoActual();
    $volver = $conSesion ? rescue(fn () => route('ordenes.index'), '/', false) : rescue(fn () => route('home'), '/', false);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    @include('partials.iconos', ['empresa' => $empresa])
    <title>{{ $textos['titulo'] }} · {{ $empresa?->razon_social ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui min-h-screen flex flex-col">
    <header class="topbar flex items-center px-4">
        <x-marca-empresa :empresa="$empresa" />
    </header>
    <main class="flex-1 w-full max-w-xl mx-auto px-4 py-10 sm:py-16 pagina-entra">
        <section class="tarjeta">
            <div class="tarjeta-cuerpo space-y-4">
                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center justify-center w-11 h-11 rounded-full bg-azul-50 text-azul-800 shrink-0"><x-icono :nombre="$codigo >= 500 ? 'errores' : 'alerta'" :tamano="24" /></span>
                    <div>
                        <div class="muted text-[12.5px] font-semibold uppercase tracking-wide">Error {{ $codigo }}</div>
                        <h1 class="page-title">{{ $textos['titulo'] }}</h1>
                    </div>
                </div>
                <p>{{ $textos['texto'] }}</p>
                @if ($referencia)
                    <div class="border border-[var(--c-border)] rounded-[6px] p-3 bg-gris-50">
                        <div class="muted text-[12px]">{{ __('errores.referencia') }}</div>
                        <div class="codigo-err text-[16px] text-azul-800" data-codigo-error>{{ $referencia }}</div>
                        <div class="muted text-[12px] mt-1">{{ __('errores.referencia_ayuda') }}</div>
                    </div>
                @endif
                <div class="flex flex-wrap gap-2">
                    @if ($codigo === 419 && ! $conSesion)
                        <a href="{{ rescue(fn () => route('login'), '/login', false) }}" class="btn btn-primario">{{ __('errores.iniciar_sesion') }}</a>
                    @endif
                    <a href="{{ $volver }}" wire:navigate class="btn btn-secundario"><x-icono nombre="flecha-izq" :tamano="16" /> {{ $conSesion ? __('errores.volver_panel') : __('errores.volver_inicio') }}</a>
                </div>
            </div>
        </section>
    </main>
    @livewireScripts
</body>
</html>
