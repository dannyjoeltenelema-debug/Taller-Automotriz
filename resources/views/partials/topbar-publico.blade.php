{{-- Encabezado público (wordmark del taller). Compartido por el home y las páginas de acceso. --}}
@php($empresa = \App\Models\Empresa::actual())
<header class="topbar flex items-center justify-between px-4">
    <a href="{{ route('home') }}" wire:navigate class="min-w-0"><x-marca-empresa :empresa="$empresa" /></a>
    @if ($conAcceso ?? true)
        <a href="{{ route('login') }}" wire:navigate class="btn btn-sm">Acceso Personal</a>
    @endif
</header>
