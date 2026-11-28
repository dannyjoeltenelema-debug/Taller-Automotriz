<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\Empleado;
use App\Models\OrdenTrabajo;
use App\Models\Sede;
use App\Models\User;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/**
 * Migración de datos 2026_12_03_000003: solo la sede Matriz y solo los empleados de los dos superadmin. Se arma la BD
 * como estaba la local (dos sucursales sobrantes, una de ellas principal, técnicos y administradores de prueba) y se corre la migración.
 */
class LimpiezaDatosPruebaTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private Sede $norte;

    private Sede $sur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->comoLaBdLocal();
    }

    private function migrar(): object
    {
        $migracion = require database_path('migrations/2026_12_03_000003_limpia_sedes_y_empleados_de_prueba.php');
        $migracion->up();

        return $migracion;
    }

    private function comoLaBdLocal(): void
    {
        $empresa = DB::table('empresa')->value('id');
        Sede::query()->update(['es_principal' => false, 'direccion' => 'Av. 10 de Agosto N45-120, Quito']);
        $this->norte = Sede::create(['empresa_id' => $empresa, 'nombre' => 'Sucursal Norte', 'codigo' => 'SN', 'direccion' => 'Av. 10 de Agosto N45-120, Quito', 'es_principal' => true]);
        $this->sur = Sede::create(['empresa_id' => $empresa, 'nombre' => 'Sucursal Sur', 'codigo' => 'SS', 'direccion' => 'Av. Maldonado S12-45, Quito']);

        // Personal de prueba en las sedes sobrantes, con usuario, rol y sesión.
        $maria = $this->administrador();
        $diego = $this->segundoAdministrador();
        [$carlos, $luis, $jorge] = $this->tecnicos();
        Empleado::whereKey([$maria->empleado->id, $carlos->id, $luis->id])->update(['sede_id' => $this->norte->id]);
        Empleado::whereKey([$diego->empleado->id, $jorge->id])->update(['sede_id' => $this->sur->id]);
        Empleado::where('cedula', '1729057412')->update(['sede_id' => $this->norte->id]);
        DB::table('sessions')->insert(['id' => 'sesion-maria', 'user_id' => $maria->id, 'ip_address' => '10.0.0.5', 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);

        // OT y citas en las otras sedes, con técnicos y asesores de prueba.
        $ots = OrdenTrabajo::orderBy('id')->get();
        $ots[0]->update(['sede_id' => $this->norte->id, 'tecnico_id' => $carlos->id, 'asesor_id' => $maria->empleado->id]);
        $ots[1]->update(['sede_id' => $this->sur->id, 'tecnico_id' => $jorge->id, 'asesor_id' => $diego->empleado->id]);
        $ots[2]->update(['sede_id' => $this->norte->id, 'tecnico_id' => $luis->id]);
        Cita::query()->update(['sede_id' => $this->sur->id]);

        // Inventario por sede (solo datos): un producto con stock en Matriz y en la sucursal norte, otro solo en la sur.
        $matriz = Sede::where('nombre', 'Matriz')->value('id');
        $p1 = DB::table('productos')->insertGetId(['codigo' => 'P-1', 'nombre' => 'Aceite', 'created_at' => now(), 'updated_at' => now()]);
        $p2 = DB::table('productos')->insertGetId(['codigo' => 'P-2', 'nombre' => 'Filtro', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('inventarios')->insert([
            ['producto_id' => $p1, 'sede_id' => $matriz, 'stock' => 5],
            ['producto_id' => $p1, 'sede_id' => $this->norte->id, 'stock' => 3],
            ['producto_id' => $p2, 'sede_id' => $this->sur->id, 'stock' => 7],
        ]);
    }

    public function test_queda_una_sola_sede_matriz_principal_con_todo_reasignado(): void
    {
        $citas = Cita::count();
        $migracion = $this->migrar();

        $this->assertSame(['Matriz'], Sede::pluck('nombre')->all());
        $matriz = Sede::firstOrFail();
        $this->assertTrue((bool) $matriz->es_principal);
        $this->assertSame('Av. 10 de Agosto N45-120 y Río Palora, Quito', $matriz->direccion);
        $this->assertSame($matriz->id, Catalogos::sedePrincipal()->id);

        $this->assertSame(0, OrdenTrabajo::where('sede_id', '!=', $matriz->id)->count());
        $this->assertSame($citas, Cita::where('sede_id', $matriz->id)->count());
        $this->assertSame(0, Empleado::where('sede_id', '!=', $matriz->id)->count());

        // Inventario: se suman las cantidades del producto que ya estaba en Matriz y se mueve el otro.
        $this->assertSame([['producto' => 'P-1', 'stock' => 8.0], ['producto' => 'P-2', 'stock' => 7.0]], DB::table('inventarios')
            ->join('productos', 'productos.id', '=', 'inventarios.producto_id')->where('inventarios.sede_id', $matriz->id)
            ->orderBy('productos.codigo')->get(['productos.codigo', 'inventarios.stock'])
            ->map(fn ($f) => ['producto' => $f->codigo, 'stock' => (float) $f->stock])->all());
        $this->assertSame(2, DB::table('inventarios')->count());
        $this->assertSame(1, $migracion->resumen['inventarios_sumadas']);
        $this->assertSame(1, $migracion->resumen['inventarios_movidas']);
        $this->assertSame('Sucursal Norte, Sucursal Sur', $migracion->resumen['sedes_eliminadas']);
    }

    public function test_solo_quedan_los_empleados_de_los_dos_superadmin_y_las_ot_siguen_abriendo(): void
    {
        $maria = $this->administrador();
        $ots = OrdenTrabajo::orderBy('id')->take(3)->get();
        $migracion = $this->migrar();

        $super1 = Empleado::where('cedula', '1729057412')->firstOrFail();
        $this->assertSame(['1721708608', '1729057412'], Empleado::orderBy('cedula')->pluck('cedula')->all());
        $this->assertSame(['1721708608', '1729057412'], User::orderBy('cedula')->pluck('cedula')->all());
        $this->assertSame(0, DB::table('model_has_roles')->whereIn('model_id', [$maria->id])->where('model_type', User::class)->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'sesion-maria']);
        $this->assertSame(['empleados_eliminados' => 5, 'usuarios_eliminados' => 2, 'ot_sin_tecnico' => 3, 'ot_asesor_reasignado' => 2],
            array_intersect_key($migracion->resumen, array_flip(['empleados_eliminados', 'usuarios_eliminados', 'ot_sin_tecnico', 'ot_asesor_reasignado'])));

        // Las OT: sin técnico ("—") y el asesor de prueba pasó al Super Administrador 1.
        $this->assertSame(0, OrdenTrabajo::whereNotNull('tecnico_id')->count());
        $this->assertSame([$super1->id], OrdenTrabajo::distinct()->pluck('asesor_id')->all());
        $this->assertGreaterThan(0, DB::table('auditorias')->where('accion', 'reasignado')->count());
        $this->assertSame(5, DB::table('auditorias')->where('accion', 'eliminado')->where('auditable_type', Empleado::class)->count());

        $super = User::where('cedula', '1729057412')->firstOrFail();
        foreach ($ots as $ot) {
            $this->actingAs($super)->get(route('ordenes.edit', $ot))->assertOk()->assertSee($ot->codigo);
        }
        $this->actingAs($super)->get(route('ordenes.index', ['estado' => 'todas']))->assertOk()
            ->assertSee('<div class="truncate" title="—">—</div>', false);
        $this->actingAs($super)->get(route('empleados.index'))->assertOk()->assertDontSee('Guamán')->assertDontSee('María Fernanda');
    }

    public function test_es_idempotente_y_no_hace_nada_sin_datos(): void
    {
        $this->migrar();
        $antes = [Sede::count(), Empleado::count(), User::count(), DB::table('auditorias')->count()];
        $segunda = $this->migrar();

        $this->assertSame($antes, [Sede::count(), Empleado::count(), User::count(), DB::table('auditorias')->count()]);
        $this->assertSame(0, $segunda->resumen['empleados_eliminados']);
        $this->assertSame('—', $segunda->resumen['sedes_eliminadas']);
    }
}
