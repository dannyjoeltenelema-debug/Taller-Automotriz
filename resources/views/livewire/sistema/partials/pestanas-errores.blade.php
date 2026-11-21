{{-- Pestañas de Sistema > Registro de errores: el registro en BD y el visor de archivos de storage/logs. --}}
<nav class="pestanas" aria-label="Errores y logs">
    <a href="{{ route('sistema.errores') }}" wire:navigate class="pestana" @if ($activa === 'errores') aria-current="page" @endif>Registro de errores</a>
    <a href="{{ route('sistema.logs') }}" wire:navigate class="pestana" @if ($activa === 'logs') aria-current="page" @endif>Archivos de log</a>
</nav>
