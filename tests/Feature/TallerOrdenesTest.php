<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\Listado;
use App\Livewire\Ordenes\RegistroRapido;
use App\Models\Empresa;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

class TallerOrdenesTest extends TestCase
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

    public function test_invitado_es_redirigido_al_login(): void
    {
        $this->get('/panel/ordenes')->assertRedirect('/login');
    }

    public function test_usuario_sin_rol_no_entra_al_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/panel/ordenes')->assertForbidden();
    }

    public function test_listado_muestra_kpis_y_busca_por_placa_cedula_y_nombre(): void
    {
        $this->actingAs($this->admin())->get('/panel/ordenes')->assertOk()->assertSee('OT-'.now()->year.'-0004');

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->set('buscar', 'pcd-1234')->assertSee('PCD-1234')->assertDontSee('PDE-5679')
            ->set('buscar', '0912345675')->assertSee('Ana Lucía')
            ->set('estado', 'todas')->set('buscar', 'Transportes')->assertSee('PDE-5678');
    }

    public function test_cambio_de_estado_inline_registra_trazabilidad(): void
    {
        $orden = OrdenTrabajo::where('estado', 'recibido')->first();
        $antes = $orden->historialEstados()->count();

        Livewire::actingAs($this->admin())->test(Listado::class)->call('cambiarEstado', $orden->id, 'en_proceso');

        $this->assertSame('en_proceso', $orden->fresh()->estado);
        $ultimo = $orden->historialEstados()->get()->last();
        $this->assertSame($antes + 1, $orden->historialEstados()->count());
        $this->assertSame('recibido', $ultimo->estado_anterior);
        $this->assertSame($this->admin()->empleado->id, $ultimo->empleado_id);
    }

    public function test_crea_ot_con_registro_rapido_y_descuento_por_orden(): void
    {
        $empresa = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();
        $aceite = Servicio::where('nombre', 'Cambio de aceite de motor')->firstOrFail();
        $aceite->update(['precio_referencial' => 35]);

        Livewire::actingAs($this->admin())->test(RegistroRapido::class)
            ->call('abrir')
            ->set('cliente.nombres', 'Pedro Paredes')
            ->set('cliente.tipo_documento', 'cedula')
            ->set('cliente.numero_documento', '1001234564')
            ->set('cliente.telefono', '0991112222')
            ->set('cliente.empresa_colaboradora_id', (string) $empresa->id)
            ->set('vehiculo.placa', 'pdx 0101')
            ->set('vehiculo.marca', 'Chevrolet')
            ->set('vehiculo.modelo', 'Onix')
            ->set('vehiculo.anio', '2023')
            ->set('vehiculo.color', 'Negro')
            ->call('guardar')
            ->assertHasNoErrors();

        $v = Vehiculo::porPlaca('PDX-0101');
        $this->assertNotNull($v->qr_token);
        $this->assertNull($v->intervalo_mantenimiento_km, 'Usa el de config/taller.php.');

        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->call('clienteRegistrado', $v->cliente_id, $v->id)
            ->set('kilometraje_ingreso', 15000)
            ->assertSet('proximo_kilometraje', 20000)
            ->call('agregarServicio', $aceite->id)
            ->call('agregarLibre')
            ->set('items.1.descripcion', 'Filtro de aire')
            ->set('items.1.cantidad', '2')
            ->set('items.1.precio_unitario', '7.34')
            ->set('descuento_tipo', 'porcentaje')->set('descuento_porcentaje', '10')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertRedirect();

        $orden = OrdenTrabajo::where('vehiculo_id', $v->id)->firstOrFail();

        // 35.00 + 2 × 7.34 = 49.68 ; desc 10% = 4.97 ; base 44.71 ; IVA 15% = 6.71 ; total 51.42
        $this->assertSame('49.68', (string) $orden->subtotal);
        $this->assertSame('4.97', (string) $orden->descuento);
        $this->assertSame('6.71', (string) $orden->iva);
        $this->assertSame('51.42', (string) $orden->total);
        $this->assertMatchesRegularExpression('/^OT-\d{4}-0007$/', $orden->codigo);
        $this->assertSame(15000, $v->fresh()->kilometraje_actual);
    }

    public function test_cedula_invalida_es_rechazada(): void
    {
        Livewire::actingAs($this->admin())->test(RegistroRapido::class)
            ->call('abrir')
            ->set('cliente.tipo_documento', 'cedula')
            ->set('cliente.numero_documento', '1712345678')
            ->call('guardar')
            ->assertHasErrors(['cliente.numero_documento']);
    }

    public function test_sede_y_fecha_las_pone_el_sistema(): void
    {
        $this->travelTo(now()->setTime(10, 25, 0));
        $v = Vehiculo::firstOrFail();

        // Una sola sede: texto, no selector.
        $html = $this->actingAs($this->admin())->get(route('ordenes.create'))->assertOk()->getContent();
        $this->assertStringContainsString('Sede: Matriz — Av. 10 de Agosto N45-120 y Río Palora, Quito', $html);
        $this->assertStringNotContainsString('wire:model="sede_id"', $html);

        Livewire::actingAs($this->admin())->test(Formulario::class)
            ->call('seleccionarCliente', $v->cliente_id, $v->id)->set('kilometraje_ingreso', 1)->call('guardar')->assertHasNoErrors();
        $orden = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame(now()->format('Y-m-d H:i'), $orden->fecha_ingreso->format('Y-m-d H:i'));
        $this->assertSame($this->admin()->empleado->sede_id, $orden->sede_id);

        // Editar no cambia la fecha de ingreso.
        $this->travel(3)->hours();
        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $orden])->set('observaciones_recepcion', 'x')->call('guardar')->assertHasNoErrors();
        $this->assertTrue($orden->fecha_ingreso->equalTo($orden->fresh()->fecha_ingreso));
    }

    public function test_con_varias_sedes_aparece_el_selector_con_la_del_usuario(): void
    {
        $otra = Sede::create(['empresa_id' => Empresa::value('id'), 'nombre' => 'Norte', 'codigo' => 'NOR', 'activa' => true]);
        $this->admin()->empleado->update(['sede_id' => $otra->id]);

        Livewire::actingAs($this->admin())->test(Formulario::class)->assertSet('sede_id', $otra->id)->assertSeeHtml('wire:model="sede_id"');

        // Sin empleado: la principal.
        $this->admin()->empleado->update(['user_id' => null]);
        Livewire::actingAs($this->admin())->test(Formulario::class)->assertSet('sede_id', Sede::where('es_principal', true)->value('id'));
    }

    public function test_pdf_y_etiqueta_qr(): void
    {
        $orden = OrdenTrabajo::first();
        $this->actingAs($this->admin());

        $this->get(route('ordenes.edit', $orden))->assertOk()->assertSee($orden->codigo);
        $pdf = $this->get(route('ordenes.pdf', $orden))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $this->get(route('vehiculos.etiqueta', $orden->vehiculo_id))
            ->assertOk()->assertSee('<svg', false)->assertSee($orden->vehiculo->placa_formateada);
    }
}
