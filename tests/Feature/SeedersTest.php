<?php

namespace Tests\Feature;

use App\Models\ChecklistItem;
use App\Models\Empleado;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Lo que deja `migrate:fresh --seed`. */
class SeedersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_una_sola_sede_matriz_marcada_como_principal(): void
    {
        $sede = Sede::sole();
        $this->assertSame('Matriz', $sede->nombre);
        $this->assertSame('Av. 10 de Agosto N45-120 y Río Palora, Quito', $sede->direccion);
        $this->assertTrue($sede->es_principal);
    }

    public function test_una_sola_empresa_colaboradora_avianca_con_clientes(): void
    {
        $empresa = EmpresaColaboradora::withTrashed()->sole();
        $this->assertSame('Avianca', $empresa->nombre);
        $this->assertGreaterThan(0, $empresa->clientes()->count());
    }

    public function test_el_checklist_arranca_vacio(): void
    {
        $this->assertSame(0, ChecklistItem::count());
    }

    public function test_catalogo_de_servicios_con_tres_servicios_en_cero(): void
    {
        $this->assertEqualsCanonicalizing(['Cambio de aceite de motor', 'Lavado exterior', 'Limpieza interior completa'], Servicio::pluck('nombre')->all());
        $this->assertSame(0, Servicio::where('precio_referencial', '>', 0)->count(), 'Los precios los completa el administrador.');
    }

    public function test_roles_finales_con_sus_permisos(): void
    {
        $this->assertEqualsCanonicalizing(['superadmin', 'administrador'], Role::pluck('name')->all());

        $administrador = Role::findByName('administrador')->permissions->pluck('name');
        $this->assertTrue($administrador->contains('empleados.ver') && $administrador->contains('taller.editar'));
        $this->assertFalse($administrador->contains('sistema.ver'));

        $this->assertCount(count(Permisos::todos()), Role::findByName('superadmin')->permissions);
    }

    public function test_solo_se_siembran_los_dos_superadmin_con_su_empleado_y_la_sede_matriz(): void
    {
        $this->assertSame(0, User::doesntHave('empleado')->count());
        $this->assertSame(['1721708608', '1729057412'], User::orderBy('cedula')->pluck('cedula')->all());
        $this->assertSame(2, User::role('superadmin')->count());
        $this->assertSame(0, User::role('administrador')->count());
        $this->assertSame(['1721708608', '1729057412'], Empleado::orderBy('cedula')->pluck('cedula')->all());
        $this->assertSame(0, Empleado::where('cargo', 'tecnico')->count());

        $this->assertSame(['Matriz'], Sede::pluck('nombre')->all());
        $this->assertTrue((bool) Sede::value('es_principal'));
        // Las OT de demo quedan sin técnico y las recibe el Super Administrador 1.
        $this->assertSame(0, OrdenTrabajo::whereNotNull('tecnico_id')->count());
        $this->assertSame([Empleado::where('cedula', '1729057412')->value('id')], OrdenTrabajo::distinct()->pluck('asesor_id')->all());
    }

    public function test_los_datos_demo_usan_el_esquema_nuevo(): void
    {
        $v = Vehiculo::with('marca')->where('placa', 'PBA4521')->firstOrFail();
        $this->assertSame('Chevrolet Sail 2019', $v->descripcion);
        $this->assertSame(5000, $v->intervaloKm());
    }
}
