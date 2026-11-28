<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Sedes\Listado;
use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\Sede;
use App\Models\User;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Administración › Sedes: CRUD, una sola sede principal, borrado protegido y permisos sedes.*. */
class SedesTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function lw()
    {
        return Livewire::actingAs($this->admin())->test(Listado::class);
    }

    private function principales(): array
    {
        return Sede::where('es_principal', true)->pluck('nombre')->all();
    }

    private function sedeVacia(string $nombre = 'Cumbayá'): Sede
    {
        $this->lw()->call('nueva')->set('form.nombre', $nombre)->set('form.direccion', 'Av. Interoceánica km 12')->call('guardar')->assertHasNoErrors();

        return Sede::where('nombre', $nombre)->firstOrFail();
    }

    public function test_la_pantalla_lista_las_sedes_con_sus_columnas_y_esta_en_el_menu(): void
    {
        $this->sedeVacia();
        $html = $this->actingAs($this->admin())->get(route('sedes.index'))->assertOk()
            ->assertSee(__('sedes.columnas.principal'))->assertSee(__('sedes.columnas.empleados'))
            ->assertSee(__('sedes.acciones.marcar_principal'))
            ->getContent();

        foreach (Sede::all() as $s) {
            $this->assertStringContainsString(e($s->nombre), $html);
        }
        $this->assertStringContainsString('href="'.route('sedes.index').'" wire:navigate class="nav-link"', $html);
        $this->assertSame(1, substr_count($html, 'data-sede-principal'));
    }

    public function test_crear_editar_y_eliminar_una_sede(): void
    {
        $sede = $this->sedeVacia();
        $this->assertSame(['Av. Interoceánica km 12', null, false, true], [$sede->direccion, $sede->telefono, $sede->es_principal, $sede->activa]);
        $this->assertNotEmpty($sede->codigo);
        $this->assertTrue(Catalogos::sedes()->contains('id', $sede->id), 'La caché de catálogos se invalida al guardar.');

        $this->lw()->call('editar', $sede->id)->assertSet('form.nombre', 'Cumbayá')
            ->set('form.telefono', '022 345 678')->set('form.nombre', 'Cumbayá Norte')->call('guardar')->assertHasNoErrors();
        $this->assertSame(['Cumbayá Norte', '022345678'], [$sede->fresh()->nombre, $sede->fresh()->telefono]);

        $this->lw()->call('confirmarEliminar', $sede->id)->assertSet('eliminandoId', $sede->id)->call('eliminar')
            ->assertDispatched('toast', mensaje: __('sedes.eliminada'));
        $this->assertModelMissing($sede);
        $this->assertFalse(Catalogos::sedes()->contains('id', $sede->id));
        $this->assertTrue(Auditoria::where('auditable_type', Sede::class)->where('auditable_id', $sede->id)->where('accion', 'eliminado')->exists());
    }

    public function test_validacion_del_formulario(): void
    {
        $existente = Sede::firstOrFail();
        $this->lw()->call('nueva')->set('form.nombre', '')->set('form.direccion', '')->call('guardar')
            ->assertHasErrors(['form.nombre' => 'required', 'form.direccion' => 'required']);
        $this->lw()->call('nueva')->set('form.nombre', mb_strtoupper(' '.$existente->nombre.' '))->set('form.direccion', 'X')->call('guardar')
            ->assertHasErrors('form.nombre');
        $this->lw()->call('nueva')->set('form.nombre', 'Otra')->set('form.direccion', 'X')->set('form.telefono', '09-ABC')->call('guardar')
            ->assertHasErrors('form.telefono');
    }

    public function test_siempre_hay_exactamente_una_principal(): void
    {
        $this->assertCount(1, $this->principales());
        $nueva = $this->sedeVacia();

        // Marcar otra como principal desmarca la anterior.
        $this->lw()->call('marcarPrincipal', $nueva->id)->assertHasNoErrors();
        $this->assertSame(['Cumbayá'], $this->principales());
        $this->assertSame($nueva->id, Catalogos::sedePrincipal()->id);

        // Crear una nueva marcada como principal también desmarca la anterior.
        $this->lw()->call('nueva')->set('form.nombre', 'Tumbaco')->set('form.direccion', 'Calle Gonzalo Pizarro')->set('form.es_principal', true)->call('guardar')->assertHasNoErrors();
        $this->assertSame(['Tumbaco'], $this->principales());

        // No se puede desmarcar la única principal.
        $tumbaco = Sede::where('nombre', 'Tumbaco')->firstOrFail();
        $this->lw()->call('editar', $tumbaco->id)->set('form.es_principal', false)->call('guardar')->assertHasErrors('form.es_principal');
        $this->assertSame(['Tumbaco'], $this->principales());
    }

    public function test_la_principal_no_se_elimina(): void
    {
        $principal = Sede::where('es_principal', true)->firstOrFail();

        $this->lw()->set('eliminandoId', $principal->id)->call('eliminar')
            ->assertDispatched('toast', tipo: 'error', mensaje: __('sedes.errores.eliminar_principal'));
        $this->assertModelExists($principal);
    }

    public function test_una_sede_con_registros_no_se_elimina_y_el_mensaje_dice_cuales(): void
    {
        $sede = $this->sedeVacia();
        $empleado = $this->tecnico();
        $empleado->update(['sede_id' => $sede->id]);
        Cita::firstOrFail()->update(['sede_id' => $sede->id]);
        DB::table('ordenes_trabajo')->limit(2)->update(['sede_id' => $sede->id]);

        $esperado = __('sedes.errores.con_registros', ['nombre' => 'Cumbayá', 'detalle' => '1 empleado, 2 órdenes de trabajo y 1 cita']);
        $this->lw()->set('eliminandoId', $sede->id)->call('eliminar')->assertDispatched('toast', tipo: 'error', mensaje: $esperado);
        $this->assertModelExists($sede);
    }

    public function test_registros_de_inventario_tambien_impiden_borrar(): void
    {
        $sede = $this->sedeVacia();
        $gestor = app(\App\Services\GestorSedes::class);
        $this->assertSame([], $gestor->registros($sede));

        // Solo se lee el conteo de inventario (no se usa su código): basta una fila en la tabla.
        $producto = DB::table('productos')->insertGetId(['codigo' => 'PRUEBA-1', 'nombre' => 'Aceite 5W-30', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventarios')->insert(['producto_id' => $producto, 'sede_id' => $sede->id, 'stock' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame(['inventarios' => 1], $gestor->registros($sede));
        $this->lw()->set('eliminandoId', $sede->id)->call('eliminar')
            ->assertDispatched('toast', tipo: 'error', mensaje: __('sedes.errores.con_registros', ['nombre' => 'Cumbayá', 'detalle' => '1 registro de stock']));
        $this->assertModelExists($sede);
    }

    public function test_un_rol_sin_permiso_recibe_403(): void
    {
        $sede = $this->sedeVacia();
        Role::findByName('administrador', 'web')->revokePermissionTo(['sedes.ver', 'sedes.crear', 'sedes.editar', 'sedes.eliminar']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = $this->admin()->fresh();

        $this->actingAs($admin)->get(route('sedes.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('ordenes.index'))->assertOk()->assertDontSee('href="'.route('sedes.index').'"', false);
        $this->assertModelExists($sede);
    }

    public function test_acciones_sin_permiso_de_escritura_dan_403(): void
    {
        $sede = $this->sedeVacia();
        Role::findByName('administrador', 'web')->revokePermissionTo(['sedes.crear', 'sedes.editar', 'sedes.eliminar']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $lw = fn () => Livewire::actingAs($this->admin()->fresh())->test(Listado::class);

        $lw()->call('marcarPrincipal', $sede->id)->assertForbidden();
        $lw()->set('eliminandoId', $sede->id)->call('eliminar')->assertForbidden();
        $lw()->call('nueva')->set('form.nombre', 'Otra')->set('form.direccion', 'X')->call('guardar')->assertForbidden();
        $this->assertModelExists($sede);
        $this->assertFalse($sede->fresh()->es_principal);
    }

    public function test_la_ot_muestra_el_selector_solo_con_varias_sedes(): void
    {
        // Con más de una sede: selector con la del usuario preseleccionada.
        $this->sedeVacia();
        $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()->assertSee('wire:model="sede_id"', false);

        // Con una sola: solo el texto.
        $principal = Sede::where('es_principal', true)->firstOrFail();
        DB::table('empleados')->update(['sede_id' => $principal->id]);
        DB::table('ordenes_trabajo')->update(['sede_id' => $principal->id]);
        DB::table('citas')->update(['sede_id' => $principal->id]);
        Sede::whereKeyNot($principal->id)->get()->each->delete();
        $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()
            ->assertDontSee('wire:model="sede_id"', false)->assertSee('data-sede', false);
    }

    public function test_migracion_deja_a_matriz_como_principal(): void
    {
        // Como la BD local antes de la migración: sin "Matriz" y con otra sede principal.
        Sede::where('nombre', 'Matriz')->update(['nombre' => 'Sucursal antigua', 'codigo' => 'SA', 'es_principal' => true]);
        $migracion = require database_path('migrations/2026_12_02_000002_sede_matriz_principal.php');
        $migracion->up();

        $this->assertSame(['Matriz'], $this->principales());
        $matriz = Sede::where('nombre', 'Matriz')->firstOrFail();
        $this->assertSame('Av. 10 de Agosto N45-120 y Río Palora, Quito', $matriz->direccion);

        // Idempotente: si ya existe (con otra escritura), solo se marca; no se duplica.
        $matriz->update(['nombre' => '  MATRIZ ', 'es_principal' => false]);
        Sede::whereKeyNot($matriz->id)->first()->update(['es_principal' => true]);
        $migracion->up();
        $this->assertSame(1, Sede::all()->filter(fn ($s) => trim(mb_strtolower($s->nombre)) === 'matriz')->count());
        $this->assertSame([$matriz->id], Sede::where('es_principal', true)->pluck('id')->all());
    }
}
