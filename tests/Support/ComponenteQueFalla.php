<?php

namespace Tests\Support;

use Livewire\Component;
use RuntimeException;

/** Componente solo de tests: su acción falla a propósito (con datos sensibles en el mensaje). */
class ComponenteQueFalla extends Component
{
    public string $password = '';

    public string $nota = '';

    public function fallar(): void
    {
        throw new RuntimeException('Fallo de prueba password='.$this->password.' clave '.config('app.key'));
    }

    public function render(): string
    {
        return '<div>componente de prueba</div>';
    }
}
