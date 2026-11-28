<?php

namespace Tests\Feature;

use App\Livewire\Empleados\Listado;
use App\Models\Auditoria;
use App\Models\Empleado;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Empleados: tres cargos, acceso con cédula (sale del cargo), restablecer contraseña y eliminar. */
class EmpleadosAccesoTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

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
        return $this->administrador();
    }

    /** Diego: administrador (era el asesor de los seeders). */
    private function otroAdmin(): User
    {
        return $this->segundoAdministrador();
    }

    /** Jorge Chicaiza: técnico sin usuario. */
    private function jorge(): Empleado
    {
        return $this->tecnicos()[2];
    }

    private function nuevo(User $quien, array $form = []): Testable
    {
        $lw = Livewire::actingAs($quien)->test(Listado::class)->call('nuevo');
        foreach (['nombres' => 'Andrea', 'apellidos' => 'Mena', 'cedula' => '1713579132', 'cargo' => 'admin', ...$form] as $k => $v) {
            $lw->set("form.{$k}", $v);
        }

        return $lw->call('guardar');
    }

    private function sesion(User $user, string $id = 's1'): void
    {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.5', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
    }

    // ───────────── Cargos y roles ─────────────

    public function test_quedan_tres_cargos_y_el_rol_asesor_ya_no_existe(): void
    {
        $this->assertSame(['tecnico', 'admin', 'superadmin'], array_keys(Empleado::CARGOS));
        $this->assertEqualsCanonicalizing(['superadmin', 'administrador'], Role::pluck('name')->all());
        $this->assertSame(0, Empleado::where('cargo', 'asesor')->count());
        $this->assertTrue($this->otroAdmin()->hasRole('administrador'));
        $this->assertSame('superadmin', $this->super()->empleado->cargo);
    }

    public function test_crear_administrador_crea_usuario_con_contrasena_cedula_y_puede_entrar(): void
    {
        $this->nuevo($this->admin())->assertHasNoErrors()->assertSet('modal', false);

        $e = Empleado::where('cedula', '1713579132')->with('user.roles')->firstOrFail();
        $this->assertSame('1713579132', $e->user->cedula);
        $this->assertSame('Andrea Mena', $e->user->name);
        $this->assertSame(['administrador'], $e->user->getRoleNames()->all());
        $this->assertTrue(Hash::check('1713579132', $e->user->password));
        $this->assertDatabaseHas('auditorias', ['accion' => 'creado', 'auditable_type' => User::class, 'auditable_id' => $e->user_id]);

        Auth::logout();
        Volt::test('auth.login')->set('cedula', '1713579132')->set('password', '1713579132')->call('login')->assertHasNoErrors();
        $this->assertSame($e->user_id, Auth::id());
    }

    public function test_el_formulario_no_pide_contrasena_y_muestra_el_texto_de_acceso(): void
    {
        Livewire::actingAs($this->admin())->test(Listado::class)->call('nuevo')
            ->assertSee(__('empleados.acceso.informativo'))
            ->assertDontSeeHtml('type="password"')->assertDontSee('Especialidad')->assertDontSee('Empleado activo');
    }

    public function test_un_tecnico_no_tiene_usuario(): void
    {
        $this->nuevo($this->admin(), ['cargo' => 'tecnico'])->assertHasNoErrors();

        $this->assertNull(Empleado::where('cedula', '1713579132')->value('user_id'));
        $this->assertSame(0, User::where('cedula', '1713579132')->count());
    }

    public function test_reglas_de_los_datos(): void
    {
        foreach ([['nombres', 'Andrea 2'], ['apellidos', 'M@na'], ['cedula', '1713579133'], ['cedula', '171357913'], ['cedula', '1710000009'],
            ['telefono', '09a1112222'], ['telefono', '0812345678'], ['telefono', '099123456'], ['cargo', 'mecanico'], ['sede_id', '999']] as [$campo, $valor]) {
            $this->nuevo($this->admin(), [$campo => $valor])->assertHasErrors("form.{$campo}");
        }
        $this->nuevo($this->admin(), ['telefono' => '0991234567'])->assertHasNoErrors();
    }

    public function test_un_administrador_no_ve_ni_puede_crear_superadmin(): void
    {
        Livewire::actingAs($this->admin())->test(Listado::class)->call('nuevo')
            ->assertSeeHtml('value="admin" wire:key="cargo-admin"')->assertDontSeeHtml('value="superadmin" wire:key="cargo-superadmin"');

        $this->nuevo($this->admin(), ['cargo' => 'superadmin'])->assertForbidden();
        $this->assertSame(0, Empleado::where('cedula', '1713579132')->count());

        // Tampoco puede ascender a alguien a superadmin.
        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $this->otroAdmin()->empleado->id)
            ->set('form.cargo', 'superadmin')->call('guardar')->assertForbidden();
        $this->assertFalse($this->otroAdmin()->hasRole('superadmin'));
    }

    public function test_un_superadmin_si_crea_superadmin(): void
    {
        Livewire::actingAs($this->super())->test(Listado::class)->call('nuevo')->assertSeeHtml('wire:key="cargo-superadmin"');
        $this->nuevo($this->super(), ['cargo' => 'superadmin'])->assertHasNoErrors();
        $this->assertSame(['superadmin'], $this->usuario('1713579132')->getRoleNames()->all());
    }

    public function test_un_administrador_ve_las_filas_de_superadmin_sin_acciones_y_recibe_403(): void
    {
        $filaSuper = $this->super()->empleado;

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->assertSee($filaSuper->cedula)->assertDontSeeHtml("editar({$filaSuper->id})")
            ->assertDontSeeHtml("confirmarEliminar({$filaSuper->id})")->assertDontSeeHtml("confirmarRestablecer({$filaSuper->id})")
            ->call('editar', $filaSuper->id)->assertForbidden();
        Livewire::actingAs($this->admin())->test(Listado::class)->call('confirmarEliminar', $filaSuper->id)->assertForbidden();
        Livewire::actingAs($this->admin())->test(Listado::class)->call('confirmarRestablecer', $filaSuper->id)->assertForbidden();
        $this->assertTrue($filaSuper->fresh()->activo);
    }

    // ───────────── Cambios de cargo y cédula ─────────────

    public function test_cambiar_la_cedula_cambia_el_usuario_sin_tocar_la_contrasena(): void
    {
        $user = $this->otroAdmin();
        $hash = $user->password;

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $user->empleado->id)
            ->set('form.cedula', '1713579132')->call('guardar')->assertHasNoErrors();

        $user->refresh();
        $this->assertSame(['1713579132', $hash], [$user->cedula, $user->password]);
    }

    public function test_la_cedula_nueva_debe_ser_unica_tambien_en_usuarios(): void
    {
        $suelto = User::factory()->create(['cedula' => '1713579132']);
        $suelto->empleado()->create(['sede_id' => $this->admin()->empleado->sede_id, 'nombres' => 'Otro', 'apellidos' => 'Usuario', 'cedula' => '1713175071', 'cargo' => 'admin']);

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $this->otroAdmin()->empleado->id)
            ->set('form.cedula', '1713579132')->call('guardar')->assertHasErrors('form.cedula');
    }

    public function test_pasar_de_tecnico_a_administrador_crea_el_usuario_y_volver_a_tecnico_lo_elimina(): void
    {
        config(['session.driver' => 'database']);
        $tecnico = $this->jorge();

        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $tecnico->id)->set('form.cargo', 'admin')->call('guardar')->assertHasNoErrors();
        $user = $tecnico->fresh()->user;
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check($tecnico->cedula, $user->password));
        $this->assertTrue($user->hasRole('administrador'));

        $this->sesion($user);
        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $tecnico->id)->set('form.cargo', 'tecnico')->call('guardar')->assertHasNoErrors();
        $this->assertNull($tecnico->fresh()->user_id);
        $this->assertNull(User::find($user->id));
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
    }

    public function test_nadie_se_cambia_su_propio_cargo_ni_se_elimina(): void
    {
        $yo = $this->admin();

        Livewire::actingAs($yo)->test(Listado::class)->call('editar', $yo->empleado->id)
            ->set('form.cargo', 'tecnico')->call('guardar')->assertHasErrors('form.cargo');
        Livewire::actingAs($yo)->test(Listado::class)->assertDontSeeHtml("confirmarEliminar({$yo->empleado->id})")
            ->call('confirmarEliminar', $yo->empleado->id)->assertSet('eliminandoId', null)->assertDispatched('toast', tipo: 'error');

        $this->assertTrue($yo->fresh()->hasRole('administrador'));
        $this->assertSame('admin', $yo->empleado->fresh()->cargo);
    }

    // ───────────── Restablecer contraseña ─────────────

    public function test_restablecer_contrasena_vuelve_a_la_cedula_y_cierra_sesiones(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->otroAdmin();
        $user->update(['password' => 'otra-clave-123']);
        $this->sesion($user);

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->assertSeeHtml("confirmarRestablecer({$user->empleado->id})")
            ->call('confirmarRestablecer', $user->empleado->id)->assertSet('restableciendoId', $user->empleado->id)
            ->call('restablecer')->assertSet('restableciendoId', null)->assertDispatched('toast');

        $this->assertTrue(Hash::check($user->cedula, $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertDatabaseHas('auditorias', ['accion' => 'password_restablecida', 'auditable_id' => $user->id]);
    }

    public function test_restablecer_respeta_los_permisos_y_no_aplica_a_tecnicos(): void
    {
        $super = $this->super();
        $super->update(['password' => 'otra-clave-123']);

        // Un administrador no restablece la de un superadmin.
        Livewire::actingAs($this->admin())->test(Listado::class)->set('restableciendoId', $super->empleado->id)->call('restablecer')->assertForbidden();
        $this->assertTrue(Hash::check('otra-clave-123', $super->fresh()->password));

        // Un superadmin sí.
        Livewire::actingAs($this->usuario('1721708608'))->test(Listado::class)->call('confirmarRestablecer', $super->empleado->id)->call('restablecer');
        $this->assertTrue(Hash::check($super->cedula, $super->fresh()->password));

        // Técnico: sin usuario, sin botón.
        Livewire::actingAs($this->admin())->test(Listado::class)->assertDontSeeHtml("confirmarRestablecer({$this->jorge()->id})")
            ->call('confirmarRestablecer', $this->jorge()->id)->assertSet('restableciendoId', null)->assertDispatched('toast', tipo: 'error');
    }

    // ───────────── Eliminar ─────────────

    public function test_eliminar_sin_historial_borra_empleado_y_usuario(): void
    {
        $this->nuevo($this->admin())->assertHasNoErrors();
        $e = Empleado::where('cedula', '1713579132')->firstOrFail();

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $e->id)->assertSee(__('empleados.confirmar_eliminar.sin_historial', ['nombre' => 'Andrea Mena']))
            ->call('eliminar')->assertDispatched('toast');

        $this->assertNull(Empleado::find($e->id));
        $this->assertNull(User::find($e->user_id));
    }

    public function test_eliminar_con_historial_quita_el_acceso_oculta_y_las_ot_conservan_el_nombre(): void
    {
        config(['session.driver' => 'database']);
        $diego = $this->otroAdmin();
        $empleado = $diego->empleado;
        $ot = OrdenTrabajo::firstOrFail();
        $ot->update(['asesor_id' => $empleado->id]); // historial: recibió una OT
        $this->sesion($diego);

        $lw = Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $empleado->id)->assertSee(__('empleados.confirmar_eliminar.con_historial', ['nombre' => $empleado->nombre_completo]))
            ->call('eliminar')->assertDispatched('toast');

        $empleado->refresh();
        $this->assertFalse($empleado->activo);
        $this->assertNull($empleado->user_id);
        $this->assertNull(User::find($diego->id));
        $this->assertDatabaseMissing('sessions', ['id' => 's1']);
        $this->assertFalse($lw->viewData('empleados')->contains('id', $empleado->id));
        $this->assertSame('Diego Salazar Mena', $ot->fresh()->asesor->nombre_completo);

        // Ya no aparece en el selector de asesor de la OT ni se puede editar.
        $this->assertFalse(Empleado::asesoresActivos()->whereKey($empleado->id)->exists());
        Livewire::actingAs($this->admin())->test(Listado::class)->call('editar', $empleado->id)->assertSet('modal', false)->assertDispatched('toast');
    }

    public function test_un_tecnico_con_historial_sale_de_los_selectores_de_tecnico(): void
    {
        $tecnico = $this->jorge();
        OrdenTrabajo::firstOrFail()->update(['tecnico_id' => $tecnico->id]); // historial: tiene una OT

        Livewire::actingAs($this->admin())->test(Listado::class)->call('confirmarEliminar', $tecnico->id)->call('eliminar');

        $this->assertFalse($tecnico->fresh()->activo);
        $this->assertFalse(\App\Support\Catalogos::tecnicos()->contains('id', $tecnico->id));
    }

    // ───────────── Tabla ─────────────

    public function test_columnas_rol_y_filtros(): void
    {
        $this->tecnicos();
        $lw = Livewire::actingAs($this->admin())->test(Listado::class);
        $html = $lw->html();
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th[^>]*>(.*?)<\/th>/s', $m[1], $th);
        $this->assertSame(['Apellidos y nombres', 'Cédula', 'Cargo', 'Sede', 'Rol', 'Acciones'], array_map('trim', $th[1]));
        $lw->assertSee('Sin acceso')->assertSee('Superadmin')->assertDontSee('Acceso al sistema')->assertDontSee('Activos e inactivos');

        $cedulas = fn () => $lw->viewData('empleados')->pluck('cedula')->sort()->values()->all();
        $lw->set('filtroCargo', 'tecnico');
        $this->assertSame(['1711112225', '1723456784', '1804567897'], $cedulas());
        $lw->set('buscar', 'pila');
        $this->assertSame(['1711112225'], $cedulas());
        $lw->set('filtroCargo', '')->set('buscar', '17100');
        $this->assertSame(['1710000009'], $cedulas());
        $lw->set('buscar', '')->set('filtroCargo', 'superadmin');
        $this->assertSame(['1721708608', '1729057412'], $cedulas());
    }

    public function test_sin_permiso_no_entra_por_url_ni_monta_el_componente(): void
    {
        $sinRol = User::factory()->create(['cedula' => '1700000001']);
        $this->actingAs($sinRol)->get('/panel/empleados')->assertForbidden();
        Livewire::actingAs($sinRol)->test(Listado::class)->assertForbidden();
    }
}
