<?php

use App\Livewire\Cuenta\MiCuenta;
use App\Support\Permisos;
use Illuminate\Support\Facades\Route;

// Mi cuenta: solo Perfil y Contraseña, con el layout del panel. Solo usuarios con un rol del panel.
Route::middleware(['auth', Permisos::middlewareRolDelPanel()])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::get('settings/profile', MiCuenta::class)->name('settings.profile');
    Route::get('settings/password', MiCuenta::class)->defaults('seccion', 'contrasena')->name('settings.password');

    // Secciones del starter kit que se quitaron (apariencia, verificación de correo, confirmar contraseña).
    Route::redirect('settings/appearance', '/settings/profile');
    Route::redirect('verify-email', '/settings/profile');
    Route::redirect('verify-email/{id}/{hash}', '/settings/profile');
    Route::redirect('confirm-password', '/settings/profile');
});

// Rutas divididas por módulo
require __DIR__.'/ordenes.php';
require __DIR__.'/clientes.php';
require __DIR__.'/vehiculos.php';
require __DIR__.'/citas.php';
require __DIR__.'/empleados.php';
require __DIR__.'/publico.php';
require __DIR__.'/sistema.php';  // solo superadmin
require __DIR__.'/inventario.php'; // vacío, del otro dev

require __DIR__.'/auth.php';
