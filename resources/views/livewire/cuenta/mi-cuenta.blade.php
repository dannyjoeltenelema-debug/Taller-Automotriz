<div>
    <div class="pagina-cab">
        <div>
            <h1 class="page-title">{{ __('cuenta.titulo') }}</h1>
            <div class="page-sub">{{ __('cuenta.subtitulo') }}</div>
        </div>
    </div>

    <div class="pestanas" role="tablist">
        @foreach (['perfil' => 'settings.profile', 'contrasena' => 'settings.password'] as $clave => $ruta)
            <a href="{{ route($ruta) }}" wire:navigate role="tab" class="pestana" wire:key="tab-{{ $clave }}" @if ($seccion === $clave) aria-current="page" aria-selected="true" @endif>{{ __('cuenta.pestanas.'.$clave) }}</a>
        @endforeach
    </div>

    <div class="max-w-[640px]">
        @if ($contrasenaEsCedula)
            <div class="aviso-cuenta mb-3" role="status" data-aviso-cedula>{{ __('cuenta.contrasena.aviso_cedula') }}</div>
        @endif

        @if ($seccion === 'perfil')
            <form class="panel" wire:submit="guardarPerfil" novalidate wire:key="form-perfil">
                <div class="panel-body form-alineado grid gap-x-3 gap-y-1">
                    <x-campo :label="__('cuenta.perfil.nombre')" :req="true" error="name"><input class="inp" wire:model="name" x-filtro="'letras'" maxlength="150" autocomplete="name"></x-campo>
                    <x-campo :label="__('cuenta.perfil.cedula')">
                        <input class="inp" value="{{ $cedula }}" readonly tabindex="-1" aria-describedby="ayuda-cedula">
                        <div class="muted text-[12px]" id="ayuda-cedula">{{ __('cuenta.perfil.cedula_ayuda') }}</div>
                    </x-campo>
                    <x-campo :label="__('cuenta.perfil.correo')" error="email"><input type="text" inputmode="email" class="inp" wire:model="email" x-filtro="'correo'" maxlength="120" autocomplete="email"></x-campo>
                </div>
                <div class="panel-pie">
                    <span class="muted text-[12px] mr-auto" wire:dirty wire:target="name,email">{{ __('panel.sin_guardar') }}</span>
                    <x-boton-guardar accion="guardarPerfil" />
                </div>
            </form>
        @else
            <form class="panel" wire:submit="actualizarContrasena" novalidate wire:key="form-contrasena">
                <div class="panel-body form-alineado grid gap-x-3 gap-y-1">
                    <x-campo :label="__('cuenta.contrasena.actual')" :req="true" error="current_password"><input type="password" class="inp" wire:model="current_password" autocomplete="current-password" maxlength="100"></x-campo>
                    <x-campo :label="__('cuenta.contrasena.nueva').' ('.__('cuenta.contrasena.nueva_ayuda').')'" :req="true" error="password"><input type="password" class="inp" wire:model="password" autocomplete="new-password" maxlength="100"></x-campo>
                    <x-campo :label="__('cuenta.contrasena.confirmar')" :req="true" error="password_confirmation"><input type="password" class="inp" wire:model="password_confirmation" autocomplete="new-password" maxlength="100"></x-campo>
                </div>
                <div class="panel-pie">
                    <x-boton-guardar accion="actualizarContrasena" :texto="__('cuenta.contrasena.boton')" :cargando="__('cuenta.contrasena.actualizando')" />
                </div>
            </form>
        @endif
    </div>
</div>
