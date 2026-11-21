<?php

namespace App\Livewire\Convenios;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Models\EmpresaColaboradora;
use App\Rules\CedulaRucEcuador;
use App\Services\GestorConvenios;
use App\Support\NombreNormalizado;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.panel')]
#[Title('Empresas colaboradoras')]
class Listado extends Component
{
    use AvisaRegistroInexistente, WithPagination;

    public bool $modal = false;

    public ?int $editandoId = null;

    public string $nombre = '';

    public string $ruc = '';

    public $porcentaje_descuento = '';

    public string $contacto = '';

    public string $telefono = '';

    /** Convenio a eliminar (abre el modal de confirmación). */
    public ?int $eliminandoId = null;

    public function nuevo(): void
    {
        $this->reset(['editandoId', 'nombre', 'ruc', 'porcentaje_descuento', 'contacto', 'telefono']);
        $this->resetValidation();
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $e = EmpresaColaboradora::find($id);
        if (! $e) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->editandoId = $e->id;
        $this->nombre = $e->nombre;
        $this->ruc = (string) $e->ruc;
        $this->porcentaje_descuento = (string) (float) $e->porcentaje_descuento;
        $this->contacto = (string) $e->contacto;
        $this->telefono = (string) $e->telefono;
        $this->modal = true;
    }

    public function guardar(): void
    {
        $this->nombre = NombreNormalizado::limpio($this->nombre);
        $datos = $this->validate([
            // Único normalizado, incluidas las eliminadas (mismo criterio que el UNIQUE de nombre_normalizado).
            'nombre' => ['required', 'string', 'max:150', function (string $attr, $valor, \Closure $fail) {
                if ($mensaje = $this->mensajeNombreRepetido((string) $valor)) {
                    $fail($mensaje);
                }
            }],
            // El UNIQUE de BD incluye los eliminados: si el RUC es de uno eliminado, se restaura desde Sistema.
            'ruc' => ['nullable', 'digits:13', new CedulaRucEcuador('ruc'), Rule::unique('empresas_colaboradoras', 'ruc')->ignore($this->editandoId)],
            'porcentaje_descuento' => ['required', 'numeric', 'min:0', 'max:100'],
            'contacto' => ['nullable', 'string', 'max:120'],
            'telefono' => ['nullable', 'regex:/^\+?\d{9,13}$/'],
        ], [
            'ruc.unique' => 'Ya existe una empresa colaboradora con ese RUC (puede estar eliminada: el superadmin la restaura en Sistema > Registros eliminados).',
        ], ['porcentaje_descuento' => '% de descuento', 'telefono' => 'teléfono']);

        $datos['ruc'] = $datos['ruc'] ?: null;
        $nueva = ! $this->editandoId;
        try {
            $e = EmpresaColaboradora::updateOrCreate(['id' => $this->editandoId], $datos);
        } catch (QueryException $ex) {
            // Carrera: otro usuario guardó el mismo nombre entre la validación y el INSERT/UPDATE.
            if (($ex->errorInfo[0] ?? $ex->getCode()) !== '23000' || ! str_contains($ex->getMessage(), 'nombre_normalizado')) {
                throw $ex;
            }
            $this->addError('nombre', $this->mensajeNombreRepetido($this->nombre) ?? __('convenios.nombre_duplicado'));

            return;
        }

        $this->modal = false;
        $this->dispatch('toast', mensaje: 'Empresa colaboradora guardada.');
        if ($nueva) {
            $this->dispatch('fila-nueva', id: 'emp-'.$e->id);
        }
    }

    /** Mensaje si el nombre (normalizado) ya existe en otra empresa, activa o eliminada; null si está libre. 1 consulta. */
    private function mensajeNombreRepetido(string $nombre): ?string
    {
        $otra = EmpresaColaboradora::withTrashed()
            ->where('nombre_normalizado', NombreNormalizado::de($nombre))
            ->when($this->editandoId, fn ($q) => $q->whereKeyNot($this->editandoId))
            ->first(['id', 'deleted_at']);

        return match (true) {
            $otra === null => null,
            $otra->trashed() => __('convenios.nombre_eliminado'),
            default => __('convenios.nombre_duplicado'),
        };
    }

    // ───────────── Eliminar (soft delete) ─────────────

    public function confirmarEliminar(int $id): void
    {
        $this->eliminandoId = $id; // el modal (render) carga nombre y nº de clientes
    }

    public function eliminar(GestorConvenios $gestor): void
    {
        $convenio = EmpresaColaboradora::find($this->eliminandoId);
        if (! $convenio) {
            $this->eliminandoId = null;
            $this->avisarInexistente();

            return;
        }
        $n = $gestor->eliminar($convenio);
        $this->eliminandoId = null;

        $this->dispatch('toast', mensaje: "Convenio «{$convenio->nombre}» eliminado. {$n} ".($n === 1 ? 'cliente quedó' : 'clientes quedaron')." en 'No aplica'.");
    }

    public function render()
    {
        // Modal de eliminar: cuántos clientes quedarán en "No aplica". Si otro usuario lo eliminó mientras
        // el modal estaba abierto, se cierra con un aviso (antes: findOrFail → 404 en cada render).
        $porEliminar = $this->eliminandoId
            ? EmpresaColaboradora::withCount('clientes')->find($this->eliminandoId, ['id', 'nombre'])
            : null;
        if ($this->eliminandoId && ! $porEliminar) {
            $this->eliminandoId = null;
            $this->avisarInexistente();
        }

        return view('livewire.convenios.listado', [
            'empresas' => EmpresaColaboradora::withCount('clientes')->orderBy('nombre')->paginate(config('taller.paginacion.convenios')),
            'porEliminar' => $porEliminar,
        ]);
    }
}
