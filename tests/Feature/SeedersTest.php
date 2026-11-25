<?php

namespace Tests\Feature;

use App\Models\ChecklistItem;
use App\Models\Empleado;
use App\Models\EmpresaColaboradora;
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
        $this->assertGreaterThan(0, $empresa->vehiculos()->count());
    }

    public function test_el_checklist_arranca_vacio(): void
    {
        $this->assertSame(0, ChecklistItem::count());
    }

    public function test_catalogo_de_servicios_con_solo_tres_destacados(): void
    {
        $this->assertSame([
            'Cambio de aceite de motor' => 'Mantenimiento preventivo',
            'Lavado exterior' => 'Limpieza y estética',
            'Limpieza interior completa' => 'Limpieza y estética',
        ], Servicio::orderBy('orden')->pluck('categoria', 'nombre')->all());

        $this->assertSame(3, Servicio::where('activo', true)->where('destacado', true)->count());
        $this->assertSame(0, Servicio::where('precio_referencial', '>', 0)->count(), 'Los precios los completa el administrador.');
    }

    public function test_roles_finales_con_sus_permisos(): void
    {
        $this->assertEqualsCanonicalizing(['superadmin', 'administrador', 'asesor'], Role::pluck('name')->all());

        $asesor = Role::findByName('asesor')->permissions->pluck('name');
        $this->assertTrue($asesor->contains('ordenes.crear') && $asesor->contains('vehiculos.ver'));
        $this->assertFalse($asesor->contains('empleados.ver') || $asesor->contains('sistema.ver'));

        $administrador = Role::findByName('administrador')->permissions->pluck('name');
        $this->assertTrue($administrador->contains('empleados.ver') && $administrador->contains('taller.editar'));
        $this->assertFalse($administrador->contains('sistema.ver'));

        $this->assertCount(count(Permisos::todos()), Role::findByName('superadmin')->permissions);
    }

    public function test_cada_usuario_tiene_su_empleado_y_los_tecnicos_no_tienen_usuario(): void
    {
        $this->assertSame(0, User::doesntHave('empleado')->count());
        $this->assertSame(2, User::role('superadmin')->count());
        $this->assertSame(1, User::role('administrador')->count());
        $this->assertSame(0, Empleado::where('cargo', 'tecnico')->whereNotNull('user_id')->count());
        $this->assertSame(0, Empleado::whereNotIn('cargo', array_keys(Empleado::CARGOS))->count());
    }

    public function test_los_datos_demo_usan_el_esquema_nuevo(): void
    {
        $v = Vehiculo::with('marca')->where('placa', 'PBA4521')->firstOrFail();
        $this->assertSame('Chevrolet Sail 2019', $v->descripcion);
        $this->assertSame(5000, $v->intervaloKm());
    }
}
