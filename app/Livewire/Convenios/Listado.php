<?php

namespace App\Livewire\Convenios;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\EmpresaColaboradora;
use App\Rules\CedulaRucEcuador;
use App\Services\GestorConvenios;
use App\Support\NombreNormalizado;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.panel')]
#[Title('Empresas colaboradoras')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $nombre = '';

    public string $ruc = '';

    public string $contacto = '';

    /** Empresa a eliminar (abre el modal de confirmación). */
    public ?int $eliminandoId = null;

    protected function permisoRequerido(): string
    {
        return 'empresas.ver';
    }

    public function nuevo(): void
    {
        $this->reset(['editandoId', 'nombre', 'ruc', 'contacto']);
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
        $this->contacto = (string) $e->contacto;
        $this->modal = true;
    }

    public function guardar(): void
    {
        $this->authorize($this->editandoId ? 'empresas.editar' : 'empresas.crear');

        $this->nombre = NombreNormalizado::limpio($this->nombre);
        $this->ruc = preg_replace('/\D/', '', $this->ruc);
        $this->contacto = NombreNormalizado::limpio($this->contacto);
        $datos = $this->validate([
            // Único normalizado, incluidas las eliminadas (mismo criterio que el UNIQUE de nombre_normalizado).
            'nombre' => ['required', 'string', 'max:150', function (string $attr, $valor, \Closure $fail) {
                if ($mensaje = $this->mensajeNombreRepetido((string) $valor)) {
                    $fail($mensaje);
                }
            }],
            // El UNIQUE de BD incluye los eliminados: si el RUC es de uno eliminado, se restaura desde Sistema.
            'ruc' => ['bail', 'nullable', 'digits:13', new CedulaRucEcuador('ruc'), Rule::unique('empresas_colaboradoras', 'ruc')->ignore($this->editandoId)],
            'contacto' => ['nullable', 'string', 'max:120'],
        ], [
            'ruc.unique' => 'Ya existe una empresa colaboradora con ese RUC (puede estar eliminada: el superadmin la restaura en Sistema > Registros eliminados).',
        ], ['ruc' => 'RUC']);

        $datos['ruc'] = $datos['ruc'] ?: null;
        $datos['contacto'] = $datos['contacto'] ?: null;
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

    /** Con clientes asociados no se puede: avisa con la cantidad. Si está libre, abre el modal de confirmación. */
    public function confirmarEliminar(int $id): void
    {
        $empresa = EmpresaColaboradora::withCount('clientes')->find($id, ['id', 'nombre']);
        if (! $empresa) {
            $this->avisarInexistente();

            return;
        }
        if ($empresa->clientes_count > 0) {
            $this->dispatch('toast', tipo: 'error', mensaje: trans_choice('convenios.con_clientes', $empresa->clientes_count, ['nombre' => $empresa->nombre, 'count' => $empresa->clientes_count]));

            return;
        }
        $this->eliminandoId = $empresa->id;
    }

    public function eliminar(GestorConvenios $gestor): void
    {
        $this->authorize('empresas.eliminar');

        $convenio = EmpresaColaboradora::find($this->eliminandoId);
        $this->eliminandoId = null;
        if (! $convenio) {
            $this->avisarInexistente();

            return;
        }
        try {
            $gestor->eliminar($convenio);
        } catch (ValidationException $e) { // le agregaron un cliente mientras el modal estaba abierto
            $this->dispatch('toast', tipo: 'error', mensaje: $e->getMessage());

            return;
        }

        $this->dispatch('toast', mensaje: "Empresa «{$convenio->nombre}» eliminada.");
    }

    public function render()
    {
        return view('livewire.convenios.listado', [
            'empresas' => EmpresaColaboradora::withCount(['clientes', 'vehiculos'])->orderBy('nombre')->paginate(config('taller.paginacion.convenios')),
            'porEliminar' => $this->eliminandoId ? EmpresaColaboradora::find($this->eliminandoId, ['id', 'nombre']) : null,
        ]);
    }
}
