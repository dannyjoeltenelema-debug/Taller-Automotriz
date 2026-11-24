<?php

use App\Livewire\Clientes\Listado as ClientesListado;
use App\Livewire\Convenios\Listado as ConveniosListado;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->prefix('panel')->group(function () {
    Route::get('clientes', ClientesListado::class)->middleware('permission:clientes.ver')->name('clientes.index');
    Route::get('empresas-colaboradoras', ConveniosListado::class)->middleware('permission:empresas.ver')->name('convenios.index');
});
