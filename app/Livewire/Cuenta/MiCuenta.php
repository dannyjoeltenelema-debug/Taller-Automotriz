<?php

namespace App\Livewire\Cuenta;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Mi cuenta (settings/profile y settings/password): solo Perfil y Contraseña, con el layout del panel.
 * La cédula es el usuario de acceso y no se edita aquí. Cambiar la contraseña cierra las demás sesiones.
 */
#[Layout('components.layouts.panel')]
#[Title('Mi cuenta')]
class MiCuenta extends Component
{
    public const SECCIONES = ['perfil', 'contrasena'];

    private const LETRAS = '/^[\p{Latin}\p{M}]+(?: [\p{Latin}\p{M}]+)*$/u';

    #[Locked]
    public string $seccion = 'perfil';

    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** La contraseña sigue siendo la cédula (se comprueba con Hash::check al cargar y deja de mostrarse al cambiarla). */
    #[Locked]
    public bool $contrasenaEsCedula = false;

    public function mount(string $seccion = 'perfil'): void
    {
        $this->seccion = in_array($seccion, self::SECCIONES, true) ? $seccion : 'perfil';
        $user = $this->usuario();
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->contrasenaEsCedula = $user->cedula !== null && Hash::check($user->cedula, $user->password);
    }

    private function usuario(): User
    {
        return auth()->user();
    }

    public function guardarPerfil(): void
    {
        $user = $this->usuario();
        $this->name = trim(preg_replace('/\s+/u', ' ', $this->name));
        $this->email = mb_strtolower(trim($this->email));

        $datos = $this->validate([
            'name' => ['bail', 'required', 'string', 'max:150', 'regex:'.self::LETRAS],
            'email' => ['nullable', 'string', 'email', 'max:120', Rule::unique(User::class)->ignore($user->id)],
        ], ['name.regex' => __('cuenta.errores.nombre_letras')], ['name' => 'nombre', 'email' => 'correo']);

        $user->fill(['name' => $datos['name'], 'email' => $datos['email'] ?: null]);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        $this->dispatch('toast', mensaje: __('cuenta.perfil.guardado'));
    }

    public function actualizarContrasena(): void
    {
        try {
            $this->validate([
                'current_password' => ['required', 'string', 'current_password'],
                'password' => ['required', 'string', Password::min(8), 'max:100', 'confirmed'],
            ], [
                'password.confirmed' => __('cuenta.errores.confirmacion'),
            ], ['current_password' => 'contraseña actual', 'password' => 'nueva contraseña']);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $user = $this->usuario();
        // remember_token nuevo: los "Recordarme" de otros navegadores dejan de servir.
        $user->forceFill(['password' => $this->password, 'remember_token' => Str::random(60)])->save(); // cast "hashed"
        $this->cerrarOtrasSesiones($user);

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->contrasenaEsCedula = $user->cedula !== null && Hash::check($user->cedula, $user->password);
        $this->dispatch('toast', mensaje: __('cuenta.contrasena.actualizada'));
    }

    private function cerrarOtrasSesiones(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->where('id', '!=', session()->getId())->delete();
        }
    }

    public function render()
    {
        return view('livewire.cuenta.mi-cuenta', ['cedula' => $this->usuario()->cedula]);
    }
}
