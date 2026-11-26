<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    Volt::route('login', 'auth.login')
        ->name('login');

    // Registro público deshabilitado: las cuentas las crea el administrador.
});

// Sin "¿Olvidó su contraseña?": un administrador o superadmin la restablece desde Empleados. Las URL viejas llevan al login.
Route::redirect('forgot-password', '/login');
Route::get('reset-password/{token}', fn () => redirect()->route('login'));

Route::post('logout', App\Livewire\Actions\Logout::class)
    ->name('logout');
