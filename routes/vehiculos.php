<?php

use App\Http\Controllers\EtiquetaQrController;
use App\Http\Controllers\VehiculoFotoController;
use App\Livewire\Vehiculos\Ficha;
use App\Livewire\Vehiculos\Formulario;
use App\Livewire\Vehiculos\Listado;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:vehiculos.ver'])->prefix('panel')->group(function () {
    Route::get('vehiculos', Listado::class)->name('vehiculos.index');
    Route::get('vehiculos/nuevo', Formulario::class)->middleware('permission:vehiculos.crear')->name('vehiculos.create');
    Route::get('vehiculos/{vehiculo}', Ficha::class)->name('vehiculos.show');
    Route::get('vehiculos/{vehiculo}/editar', Formulario::class)->middleware('permission:vehiculos.editar')->name('vehiculos.edit');
    Route::get('vehiculos/{vehiculo}/etiqueta', EtiquetaQrController::class)->name('vehiculos.etiqueta');

    // Fotos privadas: la foto debe ser de ese vehículo (scopeBindings → 404) y el usuario debe poder verla (Policy).
    Route::get('vehiculos/{vehiculo}/fotos/{foto}/{tamano?}', VehiculoFotoController::class)
        ->scopeBindings()->whereNumber('foto')->whereIn('tamano', ['grande', 'miniatura'])->name('vehiculos.fotos.show');
});
