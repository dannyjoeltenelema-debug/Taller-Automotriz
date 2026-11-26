<?php

namespace App\Livewire\Empleados;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Empleado;
use App\Rules\CedulaRucEcuador;
use App\Services\GestorEmpleados;
use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Empleados y su acceso al sistema en una sola pantalla. El cargo decide el acceso (Empleado::ROL_POR_CARGO): usuario
 * y contraseña inicial = cédula. Solo un superadmin gestiona superadmins (EmpleadoPolicy); nadie se elimina ni se
 * cambia el cargo a sí mismo.
 */
#[Layout('components.layouts.panel')]
#[Title('Empleados')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    private const LETRAS = '/^[\p{Latin}\p{M}]+(?: [\p{Latin}\p{M}]+)*$/u';

    private const CAMPOS = ['nombres', 'apellidos', 'cedula', 'telefono', 'cargo', 'sede_id'];

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public string $filtroCargo = '';

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    public array $form = ['nombres' => '', 'apellidos' => '', 'cedula' => '', 'telefono' => '', 'cargo' => Empleado::TECNICO, 'sede_id' => ''];

    /** Empleado a eliminar (abre la confirmación). */
    public ?int $eliminandoId = null;

    /** Empleado cuya contraseña se restablece (abre la confirmación). */
    public ?int $restableciendoId = null;

    protected function permisoRequerido(): string
    {
        return 'empleados.ver';
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'filtroCargo'], true)) {
            $this->resetPage();
        }
    }

    /** @return array<string, string> cargos que el usuario actual puede asignar (Técnico y Administrador; + Superadmin si lo es) */
    #[Computed]
    public function cargosAsignables(): array
    {
        return array_filter(Empleado::CARGOS, fn (string $cargo) => auth()->user()->can('asignarCargo', [Empleado::class, $cargo]), ARRAY_FILTER_USE_KEY);
    }

    public function nuevo(): void
    {
        $this->authorize('create', Empleado::class);
        $this->resetValidation();
        $this->reset(['editandoId', 'form']);
        $this->form['sede_id'] = (string) Catalogos::sedePrincipal()?->id;
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $e = $this->buscarVisible($id);
        if (! $e) {
            return;
        }
        $this->authorize('update', $e);
        $this->resetValidation();
        $this->reset('form');
        $this->editandoId = $e->id;
        foreach (self::CAMPOS as $campo) {
            $this->form[$campo] = (string) $e->{$campo};
        }
        $this->modal = true;
    }

    public function guardar(GestorEmpleados $gestor): void
    {
        $empleado = $this->editandoId ? $this->buscarVisible($this->editandoId) : null;
        if ($this->editandoId && ! $empleado) {
            return;
        }
        $this->authorize($empleado ? 'update' : 'create', $empleado ?? Empleado::class);

        foreach (['nombres', 'apellidos', 'cedula', 'telefono'] as $campo) {
            $this->form[$campo] = NombreNormalizado::limpio((string) ($this->form[$campo] ?? ''));
        }
        $cargo = (string) ($this->form['cargo'] ?? '');
        // Un administrador que fuerza el cargo Superadmin (o intenta dárselo a alguien) recibe 403.
        if (! $empleado || $empleado->cargo !== $cargo) {
            $this->authorize('asignarCargo', [Empleado::class, $cargo]);
        }

        $conAcceso = Empleado::rolDeCargo($cargo) !== null;
        $usuarioId = $empleado?->user_id ?? $gestor->usuarioSuelto($this->form['cedula'])?->id;

        $this->validate([
            'form.nombres' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::LETRAS],
            'form.apellidos' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::LETRAS],
            'form.cedula' => ['bail', 'required', 'digits:10', new CedulaRucEcuador('cedula'), Rule::unique('empleados', 'cedula')->ignore($this->editandoId),
                ...($conAcceso ? [Rule::unique('users', 'cedula')->ignore($usuarioId)] : [])],
            'form.telefono' => ['nullable', 'regex:/^09\d{8}$/'],
            'form.cargo' => ['required', Rule::in(array_keys(Empleado::CARGOS))],
            'form.sede_id' => ['required', Rule::exists('sedes', 'id')],
        ], [
            'form.nombres.regex' => __('empleados.errores.letras', ['campo' => 'Los nombres']),
            'form.apellidos.regex' => __('empleados.errores.letras', ['campo' => 'Los apellidos']),
            'form.telefono.regex' => __('empleados.errores.telefono'),
            'form.cedula.unique' => __('empleados.errores.cedula_repetida'),
        ], __('empleados.atributos'));

        if ($empleado && $empleado->user_id !== null && $empleado->user_id === auth()->id() && $empleado->cargo !== $cargo) {
            $this->addError('form.cargo', __('empleados.errores.a_si_mismo'));

            return;
        }

        // Solo los campos del formulario: una clave extra enviada desde el navegador (user_id, activo…) no llega al modelo.
        $datos = array_intersect_key($this->form, array_flip(self::CAMPOS));
        $datos['telefono'] = $datos['telefono'] ?: null;
        $nuevo = ! $empleado;
        $empleado = $gestor->guardar($empleado, $datos);

        $this->modal = false;
        $this->dispatch('toast', mensaje: __('empleados.guardado'));
        if ($nuevo) {
            $this->dispatch('fila-nueva', id: 'emp-'.$empleado->id);
        }
    }

    // ───────────── Restablecer contraseña ─────────────

    public function confirmarRestablecer(int $id): void
    {
        $e = $this->buscarVisible($id);
        if (! $e) {
            return;
        }
        $this->authorize('restablecerContrasena', $e);
        if (! $e->user_id || $e->user_id === auth()->id()) {
            $this->dispatch('toast', tipo: 'error', mensaje: __($e->user_id ? 'empleados.errores.restablecer_propia' : 'empleados.errores.sin_usuario'));

            return;
        }
        $this->restableciendoId = $e->id;
    }

    public function restablecer(GestorEmpleados $gestor): void
    {
        $e = $this->restableciendoId ? $this->buscarVisible($this->restableciendoId) : null;
        $this->restableciendoId = null;
        if (! $e) {
            return;
        }
        $this->authorize('restablecerContrasena', $e);
        if (! $e->user_id || $e->user_id === auth()->id()) {
            return;
        }
        $gestor->restablecerContrasena($e);
        $this->dispatch('toast', mensaje: __('empleados.restablecida', ['nombre' => $e->nombre_completo]));
    }

    // ───────────── Eliminar ─────────────

    public function confirmarEliminar(int $id): void
    {
        $e = $this->buscarVisible($id);
        if (! $e) {
            return;
        }
        $this->authorize('delete', $e);
        if ($e->user_id !== null && $e->user_id === auth()->id()) {
            $this->dispatch('toast', tipo: 'error', mensaje: __('empleados.errores.eliminarse'));

            return;
        }
        $this->eliminandoId = $e->id;
    }

    public function eliminar(GestorEmpleados $gestor): void
    {
        $e = $this->eliminandoId ? $this->buscarVisible($this->eliminandoId) : null;
        $this->eliminandoId = null;
        if (! $e) {
            return;
        }
        $this->authorize('delete', $e);
        if ($e->user_id !== null && $e->user_id === auth()->id()) {
            return;
        }
        $resultado = $gestor->eliminar($e);
        $this->dispatch('toast', mensaje: __('empleados.eliminado.'.$resultado, ['nombre' => $e->nombre_completo]));
    }

    /** Empleado visible (los ocultos por historial cuentan como inexistentes). Con su usuario y roles para la policy. */
    private function buscarVisible(int $id): ?Empleado
    {
        $e = Empleado::visibles()->with('user.roles')->find($id);
        if (! $e) {
            $this->avisarInexistente();
        }

        return $e;
    }

    public function render(GestorEmpleados $gestor)
    {
        $t = trim($this->buscar);
        $porEliminar = $this->eliminandoId ? Empleado::visibles()->find($this->eliminandoId) : null;

        return view('livewire.empleados.listado', [
            'empleados' => Empleado::visibles()->with(['sede:id,nombre', 'user:id,cedula', 'user.roles:id,name'])
                ->when($t !== '', fn (Builder $q) => $q->where(fn (Builder $w) => ctype_digit($t)
                    ? $w->where('cedula', 'like', $t.'%')
                    : $w->where('apellidos', 'like', "%{$t}%")->orWhere('nombres', 'like', "%{$t}%")))
                ->when(array_key_exists($this->filtroCargo, Empleado::CARGOS), fn (Builder $q) => $q->where('cargo', $this->filtroCargo))
                ->orderBy('apellidos')->orderBy('nombres')
                ->paginate(config('taller.paginacion.empleados')),
            'sedes' => Catalogos::sedesActivas(),
            'porEliminar' => $porEliminar,
            'porEliminarConHistorial' => $porEliminar && $gestor->tieneHistorial($porEliminar),
            'porRestablecer' => $this->restableciendoId ? Empleado::visibles()->find($this->restableciendoId, ['id', 'nombres', 'apellidos', 'cedula']) : null,
            'etiquetasRol' => __('empleados.roles'),
            'superadmin' => Permisos::SUPERADMIN,
        ]);
    }
}
