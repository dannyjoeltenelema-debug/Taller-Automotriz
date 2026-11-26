<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;
use Tests\TestCase;

/**
 * Sin "¿Olvidó su contraseña?": la contraseña la restablece un administrador desde Empleados (vuelve a ser la cédula).
 * Las URL viejas del starter kit redirigen al login (no 404).
 */
class SinRecuperacionContrasenaTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_y_reset_password_redirigen_al_login(): void
    {
        $this->get('/forgot-password')->assertRedirect('/login');
        $this->get('/reset-password/un-token-viejo')->assertRedirect(route('login'));
        $this->get('/reset-password/un-token-viejo?email=a@b.ec')->assertRedirect(route('login'));
        $this->assertFalse(Route::has('password.request'));
        $this->assertFalse(Route::has('password.reset'));
        $this->assertFalse(view()->exists('livewire.auth.forgot-password'));
        $this->assertFalse(view()->exists('livewire.auth.reset-password'));
    }

    public function test_el_login_no_ofrece_recuperar_y_dice_cedula(): void
    {
        $html = $this->get('/login')->assertOk()->assertDontSee('Olvidó')->getContent();
        $this->assertMatchesRegularExpression('/<label class="lbl"\s+for="cedula"\s+title="Cédula">Cédula/u', $html);
        $this->assertDoesNotMatchRegularExpression('/>\s*Usuario\s*</u', $html);
    }

    public function test_el_login_con_cedula_sigue_funcionando_y_con_throttle(): void
    {
        $user = User::factory()->create(['cedula' => '1713175071', 'password' => 'clave-segura-1']);

        Volt::test('auth.login')->set('cedula', '1713175071')->set('password', 'mala')->call('login')
            ->assertHasErrors('cedula')->assertSee('Usuario o contraseña incorrectos.');
        foreach (range(1, 4) as $i) {
            Volt::test('auth.login')->set('cedula', '1713175071')->set('password', 'mala')->call('login');
        }
        Volt::test('auth.login')->set('cedula', '1713175071')->set('password', 'clave-segura-1')->call('login')
            ->assertHasErrors('cedula')->assertSee('Demasiados intentos');
        $this->assertGuest();

        \Illuminate\Support\Facades\RateLimiter::clear('1713175071|127.0.0.1');
        Volt::test('auth.login')->set('cedula', '1713175071')->set('password', 'clave-segura-1')->call('login')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }
}
