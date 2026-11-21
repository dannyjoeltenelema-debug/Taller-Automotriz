<?php

namespace App\Livewire\Concerns;

/**
 * En una acción de Livewire, un registro que ya no existe (eliminado por otro usuario, id viejo en
 * la pantalla) NO es un 404: se busca con find() y, si no está, se avisa con un toast y la pantalla
 * sigue funcionando. Un findOrFail() aquí abría el modal "404 Not Found" de Livewire.
 */
trait AvisaRegistroInexistente
{
    protected function avisarInexistente(string $clave = 'errores.registro_inexistente'): void
    {
        $this->dispatch('toast', mensaje: __($clave), tipo: 'error');
    }
}
