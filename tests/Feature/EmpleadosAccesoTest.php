<?php

namespace Tests\Feature;

use App\Livewire\Empleados\Listado;
use App\Models\Auditoria;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

/** Pantalla unificada de empleados: datos, acceso al sistema y quién puede tocar a quién. */
class EmpleadosAccesoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function usuario(string $cedula): User
    {
        return User::where('cedula', $cedula)->firstOrFail();
    }

    private function super(): User
    {
        return $this->usuario('1729057412');
    }

    private function admin(): User
    {
        return $this->usuario('1710000009');
    }

    private function asesor(): User
    {
        return $this->usuario('1712345675');
    }

    private function nuevo(User $quien, array $form = [], array $acceso = []): Testable
    {
        $lw = Livewire::actingAs($quien)->test(Listado::class)->call('nuevo');
        foreach (['nombres' => 'Andrea', 'apellidos' => 'Mena', 'cedula' => '1713579132', 'cargo' => 'asesor', ...$form] as $k => $v) {
            $lw->set("form.{$k}", $v);
        }
        foreach (['rol' => 'asesor', 'password' => 'clave-larga-1', 'password_confirmation' => 'clave-larga-1', ...$acceso] as $k => $v) {
            $lw->set("acceso.{$k}", $v);
        }

        return $lw->call('guardar');
    }

    public function test_crear_asesor_crea_empleado_usuario_y_rol_juntos(): void
    {
        $this->nuevo($this->admin())->assertHasNoErrors()->assertSet('acceso.password', '')->assertSet('modal', false);

        $e = Empleado::where('cedula', '1713579132')->with('user.roles')->firstOrFail();
        $this->assertSame('1713579132', $e->user->cedula);
        $this->assertSame('Andrea Mena', $e->user->name);
        $this->assertTrue($e->user->hasRole('asesor'));
        $this->assertTrue(Hash::check('clave-larga-1', $e->user->password));
        $this->assertDatabaseHas('auditorias', ['accion' => 'creado', 'auditable_type' => User::class, 'auditable_id' => $e->user_id]);
    }

    public function test_la_contrasena_es_obligatoria_y_debe_confirmarse_al_crear(): void
    {
        $this->nuevo($this->admin(), [], ['password' => '', 'password_confirmation' => ''])->assertHasErrors('acceso.password');
        $this->nuevo($this->admin(), [], ['password_confirmation' => 'otra-clave-1'])->assertHasErrors('acceso.password');
        $this->nuevo($this->admin(), [], ['password' => 'corta', 'password_confirmation' => 'corta'])->assertHasErrors('acceso.password');
        $this->assertSame(0, Empleado::where('cedula', '1713579132')->count(), 'Nada queda a medias.');
        $this->assertSame(0, User::where('cedula', '1713579132')->count());
    }

    public function test_tecnico_sin_usuario_aunque_lleguen_datos_de_acceso(): void
    {
        $this->nuevo($this->admin(), ['cargo' => 'tecnico'])->assertHasNoErrors();

        $this->assertNull(Empleado::where('cedula', '1713579132')->value('user_id'));
        $this->assertSame(0, User::where('cedula', '1713579132')->count());
    }

    public function test_reglas_de_los_datos(): void
    {
        foreach ([['nombres', 'Andrea 2'], ['apellidos', 'M@na'], ['cedula', '1713579133'], ['cedula', '171357913'], ['cedula', '1710000009'], ['telefono', '09a1112222'], ['cargo', 'mecanico'], ['sede_id', '999']] as [$campo, $valor]) {
            $this->nuevo($this->admin(), [$campo => $valor])->assertHasErrors("form.{$campo}");
        }
    }

    public function test_editar_sin_contrasena_la_conserva_y_cambiar_la_cedula_cambia_el_usuario(): void
    {
        $user = $this->asesor();
        $hash = $user->password;

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $user->empleado->id)
            ->assertSet('tieneUsuario', true)->assertSet('acceso.rol', 'asesor')
            ->set('form.cedula', '1713579132')->set('acceso.rol', 'administrador')->call('guardar')->assertHasNoErrors();

        $user->refresh();
        $this->assertSame(['1713579132', $hash], [$user->cedula, $user->password]);
        $this->assertTrue($user->hasRole('administrador'));
        $this->assertSame(1, $user->roles()->count());
    }

    public function test_un_administrador_no_crea_ni_asigna_superadmin(): void
    {
        $this->nuevo($this->admin(), ['cargo' => 'admin'], ['rol' => 'superadmin'])->assertHasErrors('acceso.rol');

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $this->asesor()->empleado->id)
            ->set('acceso.rol', 'superadmin')->call('guardar')->assertHasErrors('acceso.rol');
        $this->assertFalse($this->asesor()->hasRole('superadmin'));

        Livewire::actingAs($this->admin())->test(Listado::class)->call('nuevo')->assertDontSeeHtml('value="superadmin" wire:key="rol-');
    }

    public function test_un_superadmin_si_crea_superadmin(): void
    {
        $this->nuevo($this->super(), ['cargo' => 'admin'], ['rol' => 'superadmin'])->assertHasNoErrors();
        $this->assertTrue($this->usuario('1713579132')->hasRole('superadmin'));
    }

    public function test_un_administrador_ve_las_filas_de_superadmin_sin_acciones_y_recibe_403(): void
    {
        $filaSuper = $this->super()->empleado;

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->assertSee($filaSuper->cedula)->assertDontSeeHtml("editar({$filaSuper->id})")->assertDontSeeHtml("alternarActivo({$filaSuper->id})")
            ->call('editar', $filaSuper->id)->assertForbidden();
        Livewire::actingAs($this->admin())->test(Listado::class)->call('alternarActivo', $filaSuper->id)->assertForbidden();
        $this->assertTrue($filaSuper->fresh()->activo);
    }

    public function test_nadie_se_desactiva_ni_se_cambia_el_rol_a_si_mismo(): void
    {
        $yo = $this->admin();
        $lw = fn () => Livewire::actingAs($yo)->test(Listado::class)->call('editar', $yo->empleado->id);

        $lw()->set('form.activo', false)->call('guardar')->assertHasErrors('form.activo');
        $lw()->set('acceso.rol', 'asesor')->call('guardar')->assertHasErrors('acceso.rol');
        $lw()->set('form.cargo', 'tecnico')->call('guardar')->assertHasErrors('form.cargo');
        Livewire::actingAs($yo)->test(Listado::class)->call('alternarActivo', $yo->empleado->id)->assertDispatched('toast', tipo: 'error');

        $this->assertTrue($yo->empleado->fresh()->activo);
        $this->assertTrue($yo->fresh()->hasRole('administrador'));
        $this->assertNull($yo->fresh()->bloqueado_at);
    }

    public function test_desactivar_bloquea_el_acceso_y_cierra_sus_sesiones_y_activar_lo_devuelve(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->asesor();
        DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'ip_address' => '10.0.0.5', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        $lw = Livewire::actingAs($this->admin())->test(Listado::class)->call('alternarActivo', $user->empleado->id);
        $this->assertFalse($user->empleado->fresh()->activo);
        $this->assertNotNull($user->fresh()->bloqueado_at);
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);

        Volt::test('auth.login')->set('cedula', $user->cedula)->set('password', $user->cedula)->call('login')->assertHasErrors('cedula');

        $lw->call('alternarActivo', $user->empleado->id);
        $this->assertNull($user->fresh()->bloqueado_at);
        $this->assertSame(['bloqueado', 'desbloqueado'], Auditoria::whereIn('accion', ['bloqueado', 'desbloqueado'])->orderBy('id')->pluck('accion')->all());
    }

    public function test_siempre_queda_un_superadmin_activo(): void
    {
        $otro = $this->usuario('1721708608');
        Livewire::actingAs($this->super())->test(Listado::class)->call('alternarActivo', $otro->empleado->id);
        $this->assertNotNull($otro->fresh()->bloqueado_at);

        // El último: no puede perder el rol ni desactivarse.
        Livewire::actingAs($this->super())->test(Listado::class)->call('editar', $this->super()->empleado->id)
            ->set('acceso.rol', 'administrador')->call('guardar')->assertHasErrors('acceso.rol');
        $this->assertTrue($this->super()->hasRole('superadmin'));
    }

    public function test_pasar_a_tecnico_quita_el_acceso_y_volver_a_asesor_reutiliza_la_cuenta(): void
    {
        $user = $this->asesor();
        $empleado = $user->empleado;

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $empleado->id)->set('form.cargo', 'tecnico')->call('guardar')->assertHasNoErrors();
        $this->assertNull($empleado->fresh()->user_id);
        $this->assertNotNull($user->fresh()->bloqueado_at);
        $this->assertSame(0, $user->fresh()->roles()->count());

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $empleado->id)->set('form.cargo', 'asesor')
            ->set('acceso.rol', 'asesor')->set('acceso.password', 'clave-larga-2')->set('acceso.password_confirmation', 'clave-larga-2')
            ->call('guardar')->assertHasNoErrors();
        $this->assertSame($user->id, $empleado->fresh()->user_id);
        $this->assertNull($user->fresh()->bloqueado_at);
    }

    public function test_filtros_y_busqueda(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Listado::class);
        $cedulas = fn () => $lw->viewData('empleados')->pluck('cedula')->sort()->values()->all();

        $lw->set('filtroRol', 'sin_acceso');
        $this->assertSame(['1711112225', '1723456784', '1804567897'], $cedulas());
        $lw->set('filtroRol', 'asesor');
        $this->assertSame(['1712345675'], $cedulas());
        $lw->set('filtroRol', '')->set('filtroCargo', 'tecnico')->set('buscar', 'pila');
        $this->assertSame(['1711112225'], $cedulas());
        $lw->set('filtroCargo', '')->set('buscar', '17100');
        $this->assertSame(['1710000009'], $cedulas());
        $lw->set('buscar', '')->set('filtroEstado', 'inactivos');
        $this->assertSame([], $cedulas());
        $lw->assertSee(__('panel.sin_registros'));
    }

    public function test_el_asesor_no_entra_por_url_ni_monta_el_componente(): void
    {
        $this->actingAs($this->asesor())->get('/panel/empleados')->assertForbidden();
        Livewire::actingAs($this->asesor())->test(Listado::class)->assertForbidden();
    }
}
