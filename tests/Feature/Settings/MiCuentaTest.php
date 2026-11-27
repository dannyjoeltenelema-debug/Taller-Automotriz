<?php

namespace Tests\Feature\Settings;

use App\Livewire\Cuenta\MiCuenta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Mi cuenta: solo Perfil y Contraseña, con el layout del panel (sin Flux). */
class MiCuentaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    /** María (administradora): en los seeders su contraseña es su cédula. */
    private function admin(): User
    {
        return User::where('cedula', '1710000009')->firstOrFail();
    }

    public function test_solo_perfil_y_contrasena_con_el_layout_del_panel(): void
    {
        $html = $this->actingAs($this->admin())->get('/settings/profile')->assertOk()
            ->assertSee('Mi cuenta')->assertSee('Perfil')->assertSee('Contraseña')
            ->assertSee('Es su usuario de acceso')->assertSee('1710000009')
            ->assertDontSee('Appearance')->assertDontSee('Apariencia')->assertDontSee('Delete account')->assertDontSee('Eliminar cuenta')
            ->assertDontSee('flux:', false)->assertDontSee('data-flux', false)
            ->getContent();
        $this->assertStringContainsString('x-persist="marco-panel"', $html, 'Layout del panel.');
        preg_match('/<div class="pestanas"[^>]*>(.*?)<\/div>/s', $html, $m);
        preg_match_all('/<a [^>]*>(.*?)<\/a>/s', $m[1], $tabs);
        $this->assertSame(['Perfil', 'Contraseña'], array_map('trim', $tabs[1]));

        $this->get('/settings/password')->assertOk()->assertSee('Contraseña actual')->assertSee('Actualizar contraseña');
    }

    public function test_las_rutas_quitadas_redirigen_a_mi_cuenta(): void
    {
        $this->actingAs($this->admin());
        foreach (['/settings/appearance', '/verify-email', '/verify-email/1/abc', '/confirm-password'] as $url) {
            $this->get($url)->assertRedirect('/settings/profile');
        }
        $this->get('/settings')->assertRedirect('/settings/profile');
    }

    public function test_el_menu_de_usuario_lleva_a_mi_cuenta(): void
    {
        $this->actingAs($this->admin())->get('/panel/ordenes')->assertOk()
            ->assertSee('<a href="'.route('settings.profile').'" wire:navigate class="menu-flotante-item" role="menuitem">', false)
            ->assertSee('Mi cuenta')
            ->assertDontSee('settings/appearance');
    }

    public function test_guardar_perfil_solo_letras_y_correo_en_minusculas(): void
    {
        $user = $this->admin();
        $lw = Livewire::actingAs($user)->test(MiCuenta::class);

        $lw->set('name', 'María 2')->call('guardarPerfil')->assertHasErrors('name');
        $lw->set('name', '')->call('guardarPerfil')->assertHasErrors('name');
        $lw->set('name', '  María   López ')->set('email', ' MARIA@Taller.EC ')->call('guardarPerfil')->assertHasNoErrors()->assertDispatched('toast');

        $user->refresh();
        $this->assertSame(['María López', 'maria@taller.ec', '1710000009'], [$user->name, $user->email, $user->cedula]);

        $lw->set('email', '')->call('guardarPerfil')->assertHasNoErrors();
        $this->assertNull($user->fresh()->email);

        User::factory()->create(['cedula' => '1700000001', 'email' => 'otro@taller.ec']);
        $lw->set('email', 'otro@taller.ec')->call('guardarPerfil')->assertHasErrors('email');
    }

    public function test_cambiar_la_contrasena_exige_la_actual_y_cierra_las_demas_sesiones(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->admin();
        DB::table('sessions')->insert(['id' => 'otra', 'user_id' => $user->id, 'ip_address' => '10.0.0.9', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $lw = Livewire::actingAs($user)->test(MiCuenta::class, ['seccion' => 'contrasena']);

        $lw->set('current_password', 'incorrecta')->set('password', 'nueva-clave-1')->set('password_confirmation', 'nueva-clave-1')
            ->call('actualizarContrasena')->assertHasErrors('current_password')->assertSet('password', '');
        $lw->set('current_password', '1710000009')->set('password', 'corta')->set('password_confirmation', 'corta')
            ->call('actualizarContrasena')->assertHasErrors('password');
        $lw->set('current_password', '1710000009')->set('password', 'nueva-clave-1')->set('password_confirmation', 'otra-clave-1')
            ->call('actualizarContrasena')->assertHasErrors('password');
        $this->assertTrue(Hash::check('1710000009', $user->fresh()->password));
        $this->assertDatabaseHas('sessions', ['id' => 'otra']);

        $lw->set('current_password', '1710000009')->set('password', 'nueva-clave-1')->set('password_confirmation', 'nueva-clave-1')
            ->call('actualizarContrasena')->assertHasNoErrors()->assertDispatched('toast')->assertSet('current_password', '');
        $this->assertTrue(Hash::check('nueva-clave-1', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'otra']);
    }

    public function test_el_aviso_de_contrasena_igual_a_la_cedula_aparece_y_desaparece(): void
    {
        $user = $this->admin();
        $aviso = 'Su contraseña inicial es su cédula. Le recomendamos cambiarla.';

        $this->actingAs($user)->get('/settings/profile')->assertSee($aviso);
        $lw = Livewire::actingAs($user)->test(MiCuenta::class, ['seccion' => 'contrasena'])->assertSet('contrasenaEsCedula', true)->assertSee($aviso);

        $lw->set('current_password', '1710000009')->set('password', 'nueva-clave-1')->set('password_confirmation', 'nueva-clave-1')
            ->call('actualizarContrasena')->assertSet('contrasenaEsCedula', false)->assertDontSee($aviso);
        $this->actingAs($user->fresh())->get('/settings/password')->assertDontSee($aviso);

        // Si un administrador la restablece, vuelve a aparecer.
        $user->fresh()->forceFill(['password' => '1710000009'])->save();
        $this->actingAs($user->fresh())->get('/settings/profile')->assertSee($aviso);
    }

    public function test_sin_rol_del_panel_recibe_403(): void
    {
        $this->actingAs(User::factory()->create(['cedula' => '1700000002']))->get('/settings/profile')->assertForbidden();
        $this->get('/settings/profile')->assertForbidden();
    }
}
