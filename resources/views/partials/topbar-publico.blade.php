{{-- Encabezado público en azul corporativo (logo + nombre en blanco). Compartido por el portal y el acceso. --}}
@php($empresa = \App\Models\Empresa::actual())
<header class="portal-cab topbar !bg-azul-800 !border-azul-900 flex items-center justify-between gap-3 px-4">
    <a href="{{ route('home') }}" wire:navigate class="min-w-0"><x-marca-empresa :empresa="$empresa" class="en-azul" /></a>
    @if ($conAcceso ?? true)
        <a href="{{ route('login') }}" wire:navigate class="btn btn-sm btn-en-azul">{{ __('portal.acceso') }}</a>
    @endif
</header>
