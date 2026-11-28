<?php

namespace Tests\Feature;

use App\Console\Commands\GenerarIconoVehiculo;
use App\Livewire\Publico\Inicio;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Portal del cliente rediseñado: búsqueda con segmentado, tarjeta del vehículo, stepper, línea de tiempo y vacíos. */
class PortalRedisenoTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_inicio_muestra_el_hero_el_segmentado_y_el_icono_de_vehiculo(): void
    {
        $this->get('/')->assertOk()
            ->assertSee(__('portal.hero_titulo'))
            ->assertSee('data-segmentado="tipo"', false)
            ->assertSee('role="radiogroup"', false)
            ->assertSee('images/vehiculo_icono-32.webp', false)
            ->assertSee('btn btn-acento', false)
            ->assertSee(__('portal.qr'));
    }

    public function test_consulta_por_placa_lleva_a_la_ficha_y_por_cedula_lista_tarjetas(): void
    {
        $v = Vehiculo::porPlaca('PBA4521');
        Livewire::test(Inicio::class)->set('valor', 'pba-4521')->call('consultar')
            ->assertRedirect(route('publico.vehiculo', $v->qr_token));

        Livewire::test(Inicio::class)->set('tipo', 'cedula')->set('valor', '1791234567001')->call('consultar')
            ->assertSee(__('portal.seleccione'))->assertSee('opcion-vehiculo', false)->assertSee('PDE-5678')->assertSee('PDE-5679');
    }

    public function test_sin_resultados_muestra_el_estado_vacio_amable(): void
    {
        Livewire::test(Inicio::class)->set('valor', 'ZZZ9999')->call('consultar')
            ->assertHasErrors('valor')->assertSet('noEncontrado', true)
            ->assertSee('estado-vacio', false)->assertSee(__('portal.no_placa'));

        Livewire::test(Inicio::class)->set('tipo', 'cedula')->set('valor', '1710034065')->call('consultar')
            ->assertSet('noEncontrado', true)->assertSee(__('portal.no_documento'));

        // Un error de formato sigue bajo el campo, sin el estado vacío.
        Livewire::test(Inicio::class)->set('valor', 'XX')->call('consultar')
            ->assertHasErrors('valor')->assertSet('noEncontrado', false)->assertDontSee('estado-vacio', false);
    }

    public function test_la_ficha_muestra_tarjeta_stepper_y_linea_de_tiempo(): void
    {
        $v = Vehiculo::porPlaca('PBA4521');
        $ordenes = OrdenTrabajo::where('vehiculo_id', $v->id)->orderBy('fecha_ingreso')->get();
        $this->assertGreaterThanOrEqual(2, $ordenes->count());
        OrdenTrabajo::whereKey($ordenes->first()->id)->update(['estado' => 'entregado']);
        OrdenTrabajo::whereKey($ordenes->last()->id)->update(['estado' => 'en_proceso']);
        OrdenTrabajo::whereKey($ordenes->slice(1, -1)->pluck('id'))->update(['estado' => 'entregado']);

        $html = $this->get(route('publico.vehiculo', $v->qr_token))->assertOk()
            ->assertSee('placa-grande', false)->assertSee('PBA-4521')
            ->assertSee($v->tipo_combustible->etiqueta())
            ->assertSee('data-stepper', false)->assertSee('aria-current="step"', false)
            ->assertSee('data-linea-tiempo', false)->assertSee($ordenes->first()->codigo)
            ->assertSee(__('portal.agendar'))->assertSee('barra-cta-movil', false)
            ->getContent();

        // En proceso es el 2.º paso: Recibido queda completo y el actual va resaltado.
        $this->assertSame(1, substr_count($html, 'paso paso-completo'));
        $this->assertStringContainsString('paso paso-actual', $html);
        // Privacidad: sin precios ni fotos.
        $this->assertStringNotContainsString('$ ', strip_tags(substr($html, strpos($html, 'data-linea-tiempo'))));
        $this->assertStringNotContainsString('/fotos/', $html);
    }

    public function test_vehiculo_sin_ordenes_muestra_los_vacios(): void
    {
        $v = Vehiculo::where('activo', true)->whereDoesntHave('ordenes')->firstOrFail();

        $this->get(route('publico.vehiculo', $v->qr_token))->assertOk()
            ->assertSee(__('portal.sin_orden'))->assertSee(__('portal.sin_historial'))
            ->assertDontSee('data-stepper', false)->assertDontSee('data-linea-tiempo', false);
    }

    public function test_el_pie_muestra_la_sede_principal(): void
    {
        $principal = \App\Support\Catalogos::sedePrincipal();
        $this->get('/')->assertOk()->assertSee($principal->direccion);
    }

    public function test_iconos_de_vehiculo_optimizados_existen_y_se_referencian(): void
    {
        foreach (GenerarIconoVehiculo::TAMANOS as $lado) {
            foreach (['webp', 'png'] as $ext) {
                $ruta = public_path("images/vehiculo_icono-{$lado}.{$ext}");
                $this->assertFileExists($ruta);
                [$ancho, $alto] = getimagesize($ruta);
                $this->assertSame([$lado, $lado], [$ancho, $alto], basename($ruta));
                $this->assertLessThan(filesize(public_path('images/vehiculo_icono.png')), filesize($ruta));
            }
        }

        $admin = $this->administrador();
        $this->actingAs($admin)->get(route('vehiculos.create'))->assertOk()->assertSee('vehiculo_icono-32.webp', false)->assertSee('alt=""', false);
        $this->actingAs($admin)->get(route('ordenes.index'))->assertOk()->assertSee('vehiculo_icono-32.webp', false);
        $this->actingAs($admin)->get(route('vehiculos.show', Vehiculo::first()))->assertOk()->assertSee('vehiculo_icono-32.webp', false);
    }
}
