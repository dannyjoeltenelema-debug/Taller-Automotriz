<?php

namespace App\Livewire\Empleados;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Empleado;
use App\Models\User;
use App\Rules\CedulaRucEcuador;
use App\Services\GestorEmpleados;
use App\Support\Catalogos;
use App\Support\NombreNormalizado;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Empleados y su acceso al sistema en una sola pantalla. El usuario es la cédula; el técnico no tiene cuenta.
 * Solo un superadmin crea, edita o desactiva superadmins (EmpleadoPolicy) y nadie se desactiva ni se cambia el rol a sí mismo.
 */
#[Layout('components.layouts.panel')]
#[Title('Empleados')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    private const LETRAS = '/^[\p{Latin}\p{M}]+(?: [\p{Latin}\p{M}]+)*$/u';

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public string $filtroCargo = '';

    public string $filtroRol = '';

    public string $filtroEstado = '';

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    /** El empleado en edición ya tiene usuario (la contraseña es opcional). Solo para mostrar. */
    #[Locked]
    public bool $tieneUsuario = false;

    public array $form = ['nombres' => '', 'apellidos' => '', 'cedula' => '', 'telefono' => '', 'cargo' => 'tecnico', 'especialidad' => '', 'sede_id' => '', 'activo' => true];

    public array $acceso = ['rol' => Permisos::ASESOR, 'email' => '', 'password' => '', 'password_confirmation' => ''];

    protected function permisoRequerido(): string
    {
        return 'empleados.ver';
    }

    public function updated(string $propiedad): void
    {
        if (in_array($propiedad, ['buscar', 'filtroCargo', 'filtroRol', 'filtroEstado'], true)) {
            $this->resetPage();
        }
    }

    public function nuevo(): void
    {
        $this->authorize('create', Empleado::class);
        $this->resetValidation();
        $this->reset(['editandoId', 'tieneUsuario', 'form', 'acceso']);
        $this->form['sede_id'] = (string) Catalogos::sedePrincipal()?->id;
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $e = Empleado::with('user.roles')->find($id);
        if (! $e) {
            $this->avisarInexistente();

            return;
        }
        $this->authorize('update', $e);
        $this->resetValidation();
        $this->reset(['form', 'acceso']);
        $this->editandoId = $e->id;
        $this->tieneUsuario = $e->user_id !== null;
        foreach (['nombres', 'apellidos', 'cedula', 'telefono', 'cargo', 'especialidad', 'sede_id'] as $campo) {
            $this->form[$campo] = (string) $e->{$campo};
        }
        $this->form['activo'] = $e->activo;
        $this->acceso['rol'] = $e->user?->roles->first()?->name ?? ($e->cargo === 'asesor' ? Permisos::ASESOR : Permisos::ADMINISTRADOR);
        $this->acceso['email'] = (string) $e->user?->email;
        $this->modal = true;
    }

    /** @return list<string> roles que el usuario actual puede asignar */
    private function rolesAsignables(): array
    {
        return auth()->user()->hasRole(Permisos::SUPERADMIN)
            ? [Permisos::ADMINISTRADOR, Permisos::ASESOR, Permisos::SUPERADMIN]
            : [Permisos::ADMINISTRADOR, Permisos::ASESOR];
    }

    public function guardar(GestorEmpleados $gestor): void
    {
        $empleado = $this->editandoId ? Empleado::with('user.roles')->find($this->editandoId) : null;
        if ($this->editandoId && ! $empleado) {
            $this->avisarInexistente();

            return;
        }
        $this->authorize($empleado ? 'update' : 'create', $empleado ?? Empleado::class);

        foreach (['nombres', 'apellidos', 'especialidad', 'cedula', 'telefono'] as $campo) {
            $this->form[$campo] = NombreNormalizado::limpio((string) ($this->form[$campo] ?? ''));
        }
        $this->acceso['email'] = mb_strtolower(trim((string) ($this->acceso['email'] ?? '')));

        $user = $empleado?->user;
        $cargoConAcceso = in_array($this->form['cargo'] ?? '', Empleado::CARGOS_CON_ACCESO, true);
        // Al crear, un administrador o asesor siempre tiene acceso; un empleado antiguo sin cuenta puede seguir sin ella.
        $conAcceso = $cargoConAcceso && (! $empleado || $user || ($this->acceso['password'] ?? '') !== '');
        $usuarioId = $user?->id ?? $gestor->usuarioSuelto($this->form['cedula'])?->id;

        $this->validate([
            'form.nombres' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::LETRAS],
            'form.apellidos' => ['bail', 'required', 'string', 'max:100', 'regex:'.self::LETRAS],
            'form.cedula' => ['bail', 'required', 'digits:10', new CedulaRucEcuador('cedula'), Rule::unique('empleados', 'cedula')->ignore($this->editandoId),
                ...($conAcceso ? [Rule::unique('users', 'cedula')->ignore($usuarioId)] : [])],
            'form.telefono' => ['nullable', 'regex:/^\d{7,10}$/'],
            'form.cargo' => ['required', Rule::in(array_keys(Empleado::CARGOS))],
            'form.especialidad' => ['nullable', 'string', 'max:100'],
            'form.sede_id' => ['required', 'exists:sedes,id'],
            'form.activo' => ['boolean'],
            ...($conAcceso ? [
                'acceso.rol' => ['required', Rule::in($this->rolesAsignables())],
                'acceso.email' => ['nullable', 'email', 'max:120', Rule::unique('users', 'email')->ignore($usuarioId)],
                'acceso.password' => ['bail', $user ? 'nullable' : 'required', 'string', Password::min(8), 'max:100', 'confirmed'],
            ] : []),
        ], [
            'form.nombres.regex' => __('empleados.errores.letras', ['campo' => 'Los nombres']),
            'form.apellidos.regex' => __('empleados.errores.letras', ['campo' => 'Los apellidos']),
            'form.telefono.regex' => __('empleados.errores.telefono'),
            'form.cedula.unique' => __('empleados.errores.cedula_repetida'),
            'acceso.password.confirmed' => __('empleados.errores.confirmacion'),
        ], __('empleados.atributos'));

        if ($user && ! $this->cambioDeAccesoPermitido($user, $cargoConAcceso, $gestor)) {
            return;
        }

        $datos = $this->form;
        $datos['telefono'] = $datos['telefono'] ?: null;
        $datos['especialidad'] = $datos['especialidad'] ?: null;
        $nuevo = ! $empleado;
        $empleado = $gestor->guardar($empleado, $datos, $conAcceso ? [
            'rol' => $this->acceso['rol'], 'email' => $this->acceso['email'], 'password' => $this->acceso['password'] ?: null,
        ] : null);

        $this->modal = false;
        $this->reset('acceso'); // la contraseña no se queda en el navegador
        $this->dispatch('toast', mensaje: __('empleados.guardado'));
        if ($nuevo) {
            $this->dispatch('fila-nueva', id: 'emp-'.$empleado->id);
        }
    }

    /** Nadie se desactiva ni se cambia el rol a sí mismo, y siempre queda al menos un superadmin activo. */
    private function cambioDeAccesoPermitido(User $user, bool $cargoConAcceso, GestorEmpleados $gestor): bool
    {
        $pierdeAcceso = ! $this->form['activo'] || ! $cargoConAcceso;
        $cambiaRol = ! $user->hasRole($this->acceso['rol']);

        if ($user->id === auth()->id() && ($pierdeAcceso || $cambiaRol)) {
            $this->addError($cambiaRol && ! $pierdeAcceso ? 'acceso.rol' : ($cargoConAcceso ? 'form.activo' : 'form.cargo'), __('empleados.errores.a_si_mismo'));

            return false;
        }
        if ($user->hasRole(Permisos::SUPERADMIN) && ($pierdeAcceso || $cambiaRol) && ! $gestor->hayOtroSuperadminActivo($user)) {
            $this->addError('acceso.rol', __('empleados.errores.ultimo_superadmin'));

            return false;
        }

        return true;
    }

    public function alternarActivo(int $id, GestorEmpleados $gestor): void
    {
        $empleado = Empleado::with('user.roles')->find($id);
        if (! $empleado) {
            $this->avisarInexistente();

            return;
        }
        $this->authorize('update', $empleado);

        $motivo = match (true) {
            ! $empleado->activo, ! $empleado->user => null,
            $empleado->user_id === auth()->id() => __('empleados.errores.a_si_mismo'),
            $empleado->user->hasRole(Permisos::SUPERADMIN) && ! $gestor->hayOtroSuperadminActivo($empleado->user) => __('empleados.errores.ultimo_superadmin'),
            default => null,
        };
        if ($motivo) {
            $this->dispatch('toast', tipo: 'error', mensaje: $motivo);

            return;
        }

        $gestor->cambiarActivo($empleado, ! $empleado->activo);
        $this->dispatch('toast', mensaje: __($empleado->activo ? 'empleados.activado' : 'empleados.desactivado', ['nombre' => $empleado->nombre_completo]));
    }

    public function render()
    {
        $t = trim($this->buscar);

        return view('livewire.empleados.listado', [
            'empleados' => Empleado::with(['sede:id,nombre', 'user:id,cedula,bloqueado_at', 'user.roles:id,name'])
                ->when($t !== '', fn (Builder $q) => $q->where(fn (Builder $w) => ctype_digit($t)
                    ? $w->where('cedula', 'like', $t.'%')
                    : $w->where('apellidos', 'like', "%{$t}%")->orWhere('nombres', 'like', "%{$t}%")))
                ->when($this->filtroCargo !== '', fn (Builder $q) => $q->where('cargo', $this->filtroCargo))
                ->when($this->filtroRol === 'sin_acceso', fn (Builder $q) => $q->whereNull('user_id'))
                ->when(in_array($this->filtroRol, Permisos::ROLES, true), fn (Builder $q) => $q->whereHas('user.roles', fn (Builder $r) => $r->where('name', $this->filtroRol)))
                ->when($this->filtroEstado !== '', fn (Builder $q) => $q->where('activo', $this->filtroEstado === 'activos'))
                ->orderByDesc('activo')->orderBy('apellidos')->orderBy('nombres')
                ->paginate(config('taller.paginacion.empleados')),
            'sedes' => Catalogos::sedes(),
            'roles' => $this->rolesAsignables(),
        ]);
    }
}
