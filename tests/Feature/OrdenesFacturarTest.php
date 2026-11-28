<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\Listado;
use App\Models\ChecklistItem;
use App\Models\Empleado;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Botón "Facturar" del listado de OT: solo avisa que llegará pronto; sin rutas ni lógica de facturación. */
class OrdenesFacturarTest extends TestCase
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

    /** Administrador cuyo rol perdió el permiso de eliminar en catálogos (puede crear órdenes, no borrar del catálogo). */
    private function sinCatalogos(): User
    {
        Role::findByName('administrador', 'web')->revokePermissionTo('catalogos.eliminar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->segundoAdministrador()->fresh();
    }

    // ───────────── B.5 Facturar ─────────────

    public function test_facturar_aparece_en_cada_fila_en_su_orden_y_sin_rutas_de_facturacion(): void
    {
        $html = $this->actingAs($this->admin())->get(route('ordenes.index', ['estado' => 'todas']))->assertOk()->getContent();
        $filas = OrdenTrabajo::count();
        $porPagina = min($filas, (int) config('taller.paginacion.ordenes'));

        $this->assertSame($porPagina, substr_count($html, ' data-facturar'));
        $this->assertStringContainsString(e(__('ordenes.acciones.facturacion_proximamente')), $html);
        // Orden de las acciones: Facturar · Ver / Editar · Etiqueta QR.
        $celda = substr($html, strpos($html, 'data-facturar'));
        $this->assertLessThan(strpos($celda, __('ordenes.acciones.ver_editar')), 0);
        $this->assertLessThan(strpos($celda, __('vehiculos.etiqueta.boton')), strpos($celda, __('ordenes.acciones.ver_editar')));

        foreach (Route::getRoutes() as $ruta) {
            $this->assertStringNotContainsString('factur', strtolower($ruta->uri().' '.$ruta->getName()));
        }

        // El botón no va al servidor: el listado no tiene acción de facturar.
        $this->assertFalse(method_exists(Listado::class, 'facturar'));
    }
}
