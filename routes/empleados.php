<?php

use App\Livewire\Configuracion\Catalogos;
use App\Livewire\Configuracion\DatosEmpresa;
use App\Livewire\Empleados\Listado;
use App\Livewire\Sedes\Listado as Sedes;
use Illuminate\Support\Facades\Route;

// Administración: empleados (con su acceso al sistema), sedes, catálogos y datos del taller. Permisos de administrador.
Route::middleware(['auth'])->prefix('panel')->group(function () {
    Route::get('empleados', Listado::class)->middleware('permission:empleados.ver')->name('empleados.index');
    Route::get('sedes', Sedes::class)->middleware('permission:sedes.ver')->name('sedes.index');
    Route::get('catalogos', Catalogos::class)->middleware('permission:catalogos.ver')->name('catalogos.index');
    Route::get('configuracion', DatosEmpresa::class)->middleware('permission:taller.ver')->name('configuracion.empresa');

    // La antigua pantalla "Usuarios y roles" se unificó con Empleados.
    Route::permanentRedirect('sistema/usuarios', '/panel/empleados')->middleware('permission:empleados.ver');
});
