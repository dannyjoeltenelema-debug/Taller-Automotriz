@php
    $empresa = \App\Models\Empresa::actual();
    $user = auth()->user();
    // [ruta, texto, permiso, ícono]: el menú muestra solo lo que el rol puede usar (las rutas exigen lo mismo).
    $nav = [
        'Operación' => [
            ['ordenes.index', 'Órdenes de trabajo', 'ordenes.ver', 'ordenes'],
            ['citas.index', 'Citas / Solicitudes', 'citas.ver', 'citas'],
            ['vehiculos.index', 'Vehículos', 'vehiculos.ver', 'vehiculos'],
            ['clientes.index', 'Clientes', 'clientes.ver', 'clientes'],
        ],
        'Administración' => [
            ['convenios.index', 'Empresas colaboradoras', 'empresas.ver', 'empresas'],
            ['empleados.index', 'Empleados', 'empleados.ver', 'empleados'],
            ['sedes.index', 'Sedes', 'sedes.ver', 'sedes'],
            ['catalogos.index', 'Catálogos', 'catalogos.ver', 'catalogos'],
            ['configuracion.empresa', 'Datos del taller', 'taller.ver', 'taller'],
        ],
    ];
    $nav = array_filter(array_map(fn ($items) => array_filter($items, fn ($i) => $user->can($i[2])), $nav));
    $rol = $user->getRoleNames()->first();
    $sistema = [
        ['sistema.auditoria', 'Auditoría', 'auditoria'],
        ['sistema.sesiones', 'Sesiones activas', 'sesiones'],
        ['sistema.eliminados', 'Registros eliminados', 'eliminados'],
        ['sistema.estado', 'Estado del sistema', 'estado'],
        ['sistema.errores', 'Registro de errores', 'errores'],
    ];
    $iniciales = collect(preg_split('/\s+/', trim($user->name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('');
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
     | Bajo 1024 px el menú se oculta y entra deslizándose (transform) sobre un fondo oscuro.
    --}}
    @persist('marco-panel')
    <div x-data="{ menu: false }" x-on:livewire:navigated.window="menu = false" x-on:keydown.escape.window="menu = false">
        <header class="topbar no-print fixed inset-x-0 top-0 z-20 flex items-center justify-between gap-3 px-3 sm:px-4">
            <div class="flex items-center gap-2 min-w-0">
                <button type="button" class="btn btn-icono lg:hidden" x-on:click="menu = ! menu" :aria-expanded="menu" aria-controls="menu-panel" aria-label="Menú" title="Menú">
                    <x-icono nombre="menu" :tamano="20" />
                </button>
                <a href="{{ route('ordenes.index') }}" wire:navigate class="min-w-0">
                    <x-marca-empresa :empresa="$empresa" />
                </a>
            </div>
            <div class="flex items-center gap-3 shrink-0" x-data="{ open: false }" x-on:click.outside="open = false" x-on:livewire:navigated.window="open = false">
                <a href="{{ route('home') }}" wire:navigate class="topbar-enlace hidden sm:inline-flex items-center gap-1"><x-icono nombre="externo" :tamano="15" /> Portal público</a>
                <div class="relative">
                    <button type="button" class="menu-usuario" x-on:click="open = ! open" :aria-expanded="open" aria-haspopup="menu">
                        <span class="avatar" aria-hidden="true">{{ $iniciales ?: '·' }}</span>
                        <span class="hidden sm:flex flex-col items-start leading-tight min-w-0">
                            <span class="max-w-[160px] truncate font-medium">{{ $user->name }}</span>
                            <span class="muted text-[11.5px]">{{ $rol ? (__('empleados.roles')[$rol] ?? $rol) : 'sin rol' }}</span>
                        </span>
                        <x-icono nombre="flecha-abajo" :tamano="14" class="muted" />
                    </button>
                    <div x-show="open" x-cloak role="menu"
                         x-transition:enter="anim-enter" x-transition:enter-start="anim-from-up"
                         x-transition:leave="anim-leave" x-transition:leave-end="anim-from-up"
                         class="menu-flotante">
                        <a href="{{ route('settings.profile') }}" wire:navigate class="menu-flotante-item" role="menuitem"><x-icono nombre="usuario" :tamano="16" /> Mi cuenta</a>
                        <a href="{{ route('home') }}" wire:navigate class="menu-flotante-item sm:hidden" role="menuitem"><x-icono nombre="externo" :tamano="16" /> Portal público</a>
                        <button type="button" class="menu-flotante-item" role="menuitem" x-data="cerrarSesion(@js(route('logout')), @js(route('home')))" x-on:click="salir" :disabled="cerrando">
                            <x-icono nombre="salir" :tamano="16" /> <span x-text="cerrando ? 'Cerrando…' : 'Cerrar sesión'">Cerrar sesión</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <div class="sidebar-fondo no-print lg:hidden" x-show="menu" x-cloak x-on:click="menu = false"
             x-transition:enter="anim-modal" x-transition:enter-start="anim-oculto" x-transition:leave="anim-modal" x-transition:leave-end="anim-oculto"></div>

        <aside id="menu-panel" class="sidebar sidebar-scroll no-print w-60 fixed left-0 top-14 bottom-0 overflow-y-auto overscroll-contain z-10" :class="menu && 'abierto'">
            <nav class="py-2 relative con-indicador" aria-label="Menú principal" x-data="indicadorNav" x-init="$nextTick(() => mover())" x-on:livewire:navigated.window="$nextTick(() => mover())">
                {{-- Indicador del ítem activo (barra amarilla): se desliza con transform (la altura no se anima). --}}
                <span class="nav-indicador" aria-hidden="true" :style="estilo"></span>

                @foreach ($nav as $grupo => $items)
                    <div class="nav-title">{{ $grupo }}</div>
                    @foreach ($items as [$ruta, $texto, $permiso, $icono])
                        <a href="{{ route($ruta) }}" wire:navigate class="nav-link"><x-icono :nombre="$icono" /><span class="min-w-0 truncate">{{ $texto }}</span></a>
                    @endforeach
                @endforeach

                <div class="nav-title">Bodega</div>
                {{-- Módulo Inventario: lo construye el otro programador (routes/inventario.php). --}}
                <span class="nav-link disabled" title="Módulo en construcción"><x-icono nombre="inventario" /> Inventario <span class="tag-soon ml-auto">Próximamente</span></span>

                @role('superadmin')
                    <div class="nav-title">Sistema</div>
                    @foreach ($sistema as [$ruta, $texto, $icono])
                        @if ($ruta === 'sistema.errores')
                            {{-- También queda activo en la pestaña "Archivos de log". El número lo pone Alpine (el menú es persistente). --}}
                            <a href="{{ route($ruta) }}" wire:navigate class="nav-link" data-activo-tambien="{{ route('sistema.logs', absolute: false) }}"
                               x-data="{ n: 0 }" x-init="n = Number(document.getElementById('contador-errores')?.dataset.n ?? 0)"
                               x-on:livewire:navigated.window="n = Number(document.getElementById('contador-errores')?.dataset.n ?? n)">
                                <x-icono :nombre="$icono" /><span class="min-w-0 truncate">{{ $texto }}</span> <span class="contador-menu" x-show="n > 0" x-cloak x-text="n" :title="n + ' errores sin resolver en las últimas {{ config('taller.errores.contador_horas') }} h'"></span>
                            </a>
                        @else
                            <a href="{{ route($ruta) }}" wire:navigate class="nav-link"><x-icono :nombre="$icono" /><span class="min-w-0 truncate">{{ $texto }}</span></a>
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

    <main class="lg:ml-60 pt-14 min-w-0 min-h-dvh">
        {{-- Contenido: se reemplaza al navegar y entra con un fundido corto. --}}
        <div class="mx-auto max-w-[1320px] px-3 sm:px-6 py-5 sm:py-6 pagina-entra">
            {{ $slot }}
        </div>
    </main>

    <x-modal-etiqueta />
    @include('partials.toasts')
</body>
</html>
