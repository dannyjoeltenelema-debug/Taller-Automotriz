@php
    $empresa = \App\Models\Empresa::actual();
    $user = auth()->user();
    // [ruta, texto, permiso]: el menú muestra solo lo que el rol puede usar (las rutas exigen lo mismo).
    $nav = [
        'Operación' => [
            ['ordenes.index', 'Órdenes de trabajo', 'ordenes.ver'],
            ['citas.index', 'Citas / Solicitudes', 'citas.ver'],
            ['vehiculos.index', 'Vehículos', 'vehiculos.ver'],
            ['clientes.index', 'Clientes', 'clientes.ver'],
        ],
        'Administración' => [
            ['convenios.index', 'Empresas colaboradoras', 'empresas.ver'],
            ['empleados.index', 'Empleados', 'empleados.ver'],
            ['catalogos.index', 'Catálogos', 'catalogos.ver'],
            ['configuracion.empresa', 'Datos del taller', 'taller.ver'],
        ],
    ];
    $nav = array_filter(array_map(fn ($items) => array_filter($items, fn ($i) => $user->can($i[2])), $nav));
    $rol = $user->getRoleNames()->first();
    $sistema = [
        ['sistema.auditoria', 'Auditoría'],
        ['sistema.sesiones', 'Sesiones activas'],
        ['sistema.eliminados', 'Registros eliminados'],
        ['sistema.estado', 'Estado del sistema'],
        ['sistema.errores', 'Registro de errores'],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- Livewire toma el token de aquí en cada petición: tras navegar (p. ej. al cerrar sesión) usa el nuevo. --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Panel' }} · {{ $empresa?->razon_social ?? config('app.name') }}</title>
    @include('partials.iconos', ['empresa' => $empresa])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ui min-h-dvh">
    {{--
     | Marco persistente (cabecera + menú): con wire:navigate no se vuelve a renderizar ni pierde su estado.
     | El ítem activo lo marca el componente Alpine "indicadorNav" (resources/js/app.js) al cargar y tras cada navegación.
    --}}
    @persist('marco-panel')
    <div x-data="{ menu: false }" x-on:livewire:navigated.window="menu = false">
        <header class="topbar no-print fixed inset-x-0 top-0 z-20 flex items-center justify-between gap-3 px-3">
            <div class="flex items-center gap-3 min-w-0">
                <button class="btn btn-sm md:hidden" @click="menu = !menu" aria-label="Menú">☰</button>
                <a href="{{ route('ordenes.index') }}" wire:navigate class="min-w-0">
                    <x-marca-empresa :empresa="$empresa" />
                </a>
                <span class="muted hidden lg:inline whitespace-nowrap">| Sistema de gestión de taller</span>
            </div>
            <div class="flex items-center gap-3 shrink-0" x-data="{ open: false }" @click.outside="open = false" x-on:livewire:navigated.window="open = false">
                <a href="{{ route('home') }}" wire:navigate class="link hidden sm:inline text-[12.5px] whitespace-nowrap">Portal público</a>
                <div class="relative">
                    <button class="btn btn-sm" @click="open = !open" :aria-expanded="open">
                        <span class="max-w-[120px] sm:max-w-none truncate">{{ $user->name }}</span>
                        <span class="muted hidden sm:inline">({{ $rol ? (__('empleados.roles')[$rol] ?? $rol) : 'sin rol' }})</span> ▾
                    </button>
                    <div x-show="open" x-cloak
                         x-transition:enter="anim-enter" x-transition:enter-start="anim-from-up"
                         x-transition:leave="anim-leave" x-transition:leave-end="anim-from-up"
                         class="panel absolute right-0 mt-1 w-48 z-30">
                        <a href="{{ route('settings.profile') }}" wire:navigate class="nav-link">Mi cuenta</a>
                        <button type="button" class="nav-link w-full text-left" x-data="cerrarSesion(@js(route('logout')), @js(route('home')))" @click="salir" :disabled="cerrando">
                            <span x-text="cerrando ? 'Cerrando…' : 'Cerrar sesión'">Cerrar sesión</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <aside class="sidebar no-print w-56 fixed left-0 top-12 bottom-0 overflow-y-auto overscroll-contain z-10 md:block" :class="menu ? 'block' : 'hidden'">
            <nav class="py-2 relative con-indicador" x-data="indicadorNav" x-init="$nextTick(() => mover())" x-on:livewire:navigated.window="$nextTick(() => mover())">
                {{-- Indicador del ítem activo: se desliza con transform (la altura no se anima). --}}
                <span class="nav-indicador" aria-hidden="true" :style="estilo"></span>

                @foreach ($nav as $grupo => $items)
                    <div class="nav-title">{{ $grupo }}</div>
                    @foreach ($items as [$ruta, $texto, $permiso])
                        <a href="{{ route($ruta) }}" wire:navigate class="nav-link">{{ $texto }}</a>
                    @endforeach
                @endforeach

                <div class="nav-title">Bodega</div>
                {{-- Módulo Inventario: lo construye el otro programador (routes/inventario.php). --}}
                <span class="nav-link disabled" title="Módulo en construcción">Inventario <span class="tag-soon">Próximamente</span></span>

                @role('superadmin')
                    <div class="nav-title">Sistema</div>
                    @foreach ($sistema as [$ruta, $texto])
                        @if ($ruta === 'sistema.errores')
                            {{-- También queda activo en la pestaña "Archivos de log". El número lo pone Alpine (el menú es persistente). --}}
                            <a href="{{ route($ruta) }}" wire:navigate class="nav-link flex items-center" data-activo-tambien="{{ route('sistema.logs', absolute: false) }}"
                               x-data="{ n: 0 }" x-init="n = Number(document.getElementById('contador-errores')?.dataset.n ?? 0)"
                               x-on:livewire:navigated.window="n = Number(document.getElementById('contador-errores')?.dataset.n ?? n)">
                                {{ $texto }} <span class="contador-menu" x-show="n > 0" x-cloak x-text="n" :title="n + ' errores sin resolver en las últimas {{ config('taller.errores.contador_horas') }} h'"></span>
                            </a>
                        @else
                            <a href="{{ route($ruta) }}" wire:navigate class="nav-link">{{ $texto }}</a>
                        @endif
                    @endforeach
                @endrole
            </nav>
        </aside>
    </div>
    @endpersist

    @role('superadmin')
        {{-- Fuera del marco persistente: se renderiza en cada navegación y el menú lee el número de aquí (de caché). --}}
        <span id="contador-errores" data-n="{{ \App\Support\RegistroErrores::contadorMenu() }}" hidden></span>
    @endrole

    <main class="md:ml-56 pt-12 min-w-0 min-h-dvh">
        {{-- Contenido: se reemplaza al navegar y entra con un fundido corto. --}}
        <div class="mx-auto max-w-[1280px] px-3 sm:px-4 py-4 pagina-entra">
            {{ $slot }}
        </div>
    </main>

    <x-modal-etiqueta />
    @include('partials.toasts')
</body>
</html>
