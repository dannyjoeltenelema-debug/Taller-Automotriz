<?php

namespace App\Livewire\Sedes;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Sede;
use App\Services\GestorSedes;
use App\Support\NombreNormalizado;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administración › Sedes: tabla (Nombre · Dirección · Teléfono · Principal · Empleados · Acciones) y formulario en el
 * modal global. Las reglas (una sola principal, no borrar con registros) viven en App\Services\GestorSedes.
 */
#[Layout('components.layouts.panel')]
#[Title('Sedes')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso;

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    /** @var array{nombre: string, direccion: string, telefono: string, es_principal: bool} */
    public array $form = ['nombre' => '', 'direccion' => '', 'telefono' => '', 'es_principal' => false];

    /** Sede a eliminar (abre el modal de confirmación). */
    public ?int $eliminandoId = null;

    protected function permisoRequerido(): string
    {
        return 'sedes.ver';
    }

    public function nueva(): void
    {
        $this->resetValidation();
        $this->reset(['editandoId', 'form']);
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $sede = Sede::find($id);
        if (! $sede) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->editandoId = $sede->id;
        $this->form = [
            'nombre' => $sede->nombre, 'direccion' => (string) $sede->direccion,
            'telefono' => (string) $sede->telefono, 'es_principal' => (bool) $sede->es_principal,
        ];
        $this->modal = true;
    }

    public function guardar(GestorSedes $gestor): void
    {
        $this->authorize($this->editandoId ? 'sedes.editar' : 'sedes.crear');
        $sede = $this->editandoId ? Sede::find($this->editandoId) : null;
        if ($this->editandoId && ! $sede) {
            $this->modal = false;
            $this->avisarInexistente();

            return;
        }

        // Solo estos cuatro campos: una clave extra (o un valor que no es texto) que llegue desde el navegador se descarta.
        $texto = fn (string $clave) => is_scalar($this->form[$clave] ?? null) ? (string) $this->form[$clave] : '';
        $this->form = [
            'nombre' => NombreNormalizado::limpio($texto('nombre')),
            'direccion' => NombreNormalizado::limpio($texto('direccion')),
            'telefono' => preg_replace('/\s+/', '', $texto('telefono')),
            'es_principal' => filter_var($this->form['es_principal'] ?? false, FILTER_VALIDATE_BOOL),
        ];
        $datos = $this->validate([
            'form.nombre' => ['required', 'string', 'max:100', function (string $a, $valor, \Closure $falla) {
                $clave = NombreNormalizado::de($valor);
                if (Sede::query()->whereKeyNot($this->editandoId ?? 0)->pluck('nombre')->contains(fn ($n) => NombreNormalizado::de($n) === $clave)) {
                    $falla(__('sedes.errores.nombre_repetido'));
                }
            }],
            'form.direccion' => ['required', 'string', 'max:255'],
            'form.telefono' => ['nullable', 'regex:/^\d{7,10}$/'],
            'form.es_principal' => ['boolean'],
        ], ['form.telefono.regex' => __('validation.digits_between', ['attribute' => 'teléfono', 'min' => 7, 'max' => 10])], __('sedes.atributos'))['form'];

        $sede = $gestor->guardar($sede, $datos);

        $this->modal = false;
        $this->dispatch('toast', mensaje: __('sedes.guardada'));
        $this->dispatch('fila-nueva', id: 'sede-'.$sede->id);
    }

    public function marcarPrincipal(int $id, GestorSedes $gestor): void
    {
        $this->authorize('sedes.editar');
        $sede = Sede::find($id);
        if (! $sede) {
            $this->avisarInexistente();

            return;
        }
        $gestor->marcarPrincipal($sede);
        $this->dispatch('toast', mensaje: __('sedes.principal_cambiada', ['nombre' => $sede->nombre]));
        $this->dispatch('fila-nueva', id: 'sede-'.$sede->id);
    }

    public function confirmarEliminar(int $id): void
    {
        if (! Sede::whereKey($id)->exists()) {
            $this->avisarInexistente();

            return;
        }
        $this->eliminandoId = $id;
    }

    public function eliminar(GestorSedes $gestor): void
    {
        $this->authorize('sedes.eliminar');
        $sede = Sede::find($this->eliminandoId);
        $this->eliminandoId = null;
        if (! $sede) {
            $this->avisarInexistente();

            return;
        }
        try {
            $gestor->eliminar($sede);
        } catch (ValidationException $e) {
            $this->dispatch('toast', tipo: 'error', mensaje: collect($e->errors())->flatten()->first());

            return;
        }
        $this->dispatch('toast', mensaje: __('sedes.eliminada'));
    }

    public function render()
    {
        // Una consulta: las sedes con su conteo de empleados (incluidos los ocultos, que también impiden borrarla).
        return view('livewire.sedes.listado', [
            'sedes' => Sede::query()->withCount('empleados')->orderByDesc('es_principal')->orderBy('nombre')
                ->get(['id', 'nombre', 'direccion', 'telefono', 'es_principal']),
            'porEliminar' => $this->eliminandoId ? Sede::find($this->eliminandoId, ['id', 'nombre']) : null,
        ]);
    }
}
