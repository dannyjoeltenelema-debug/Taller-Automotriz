<?php

namespace Tests\Feature;

use App\Livewire\Convenios\Listado;
use App\Models\Auditoria;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Empresas colaboradoras: columnas de la tabla y acción "Agregar" (asignar y quitar clientes). */
class EmpresasAgregarClientesTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private EmpresaColaboradora $avianca;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function clienteLibre(string $doc = '1713175071', string $nombre = 'Rosa Pazmiño'): Cliente
    {
        return Cliente::create(['tipo_documento' => 'cedula', 'numero_documento' => $doc, 'nombres' => $nombre, 'telefono' => '0991234567']);
    }

    private function clientesDe(): int
    {
        return Livewire::actingAs($this->admin())->test(Listado::class)->viewData('empresas')->firstWhere('id', $this->avianca->id)->clientes_count;
    }

    public function test_la_tabla_tiene_exactamente_empresa_ruc_contacto_clientes_y_acciones(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/empresas-colaboradoras')->assertOk()->getContent();
        preg_match('/<thead>(.*?)<\/thead>/s', $html, $m);
        preg_match_all('/<th[^>]*>(.*?)<\/th>/s', $m[1], $th);
        $this->assertSame(['Empresa', 'RUC', 'Contacto', 'Clientes', 'Acciones'], array_map('trim', $th[1]));
        $this->assertStringNotContainsString('Vehículos', $m[1]);
        $this->assertStringContainsString('abrirAgregar('.$this->avianca->id.')', $html);
    }

    public function test_solo_queda_avianca(): void
    {
        $this->assertSame(['Avianca'], EmpresaColaboradora::withTrashed()->pluck('nombre')->all());
    }

    public function test_agregar_asigna_el_cliente_y_quitar_lo_libera_y_el_contador_cambia(): void
    {
        $cliente = $this->clienteLibre();
        $antes = $this->clientesDe();

        $lw = Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('abrirAgregar', $this->avianca->id)->assertSet('agregandoId', $this->avianca->id)
            ->assertSee('Agregar clientes a Avianca')
            ->set('buscarCliente', 'Pazmiño')->assertSee('Rosa Pazmiño');

        $lw->call('agregarCliente', $cliente->id)->assertDispatched('toast');
        $this->assertSame($this->avianca->id, $cliente->fresh()->empresa_colaboradora_id);
        $this->assertSame($antes + 1, $this->clientesDe());
        // Sale de los resultados y aparece en la lista de la empresa.
        $this->assertFalse($lw->instance()->resultados->contains('id', $cliente->id));
        $this->assertTrue($lw->instance()->clientesEmpresa->contains('id', $cliente->id));
        $this->assertTrue(Auditoria::where('auditable_type', Cliente::class)->where('auditable_id', $cliente->id)->where('accion', 'actualizado')->exists());

        $lw->call('quitarCliente', $cliente->id)->assertDispatched('toast');
        $this->assertNull($cliente->fresh()->empresa_colaboradora_id);
        $this->assertSame($antes, $this->clientesDe());
    }

    public function test_un_cliente_de_otra_empresa_se_muestra_con_su_empresa_y_se_puede_reasignar(): void
    {
        $otra = EmpresaColaboradora::create(['nombre' => 'Andinatel']);
        $cliente = $this->clienteLibre();
        $cliente->update(['empresa_colaboradora_id' => $otra->id]);

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('abrirAgregar', $this->avianca->id)->set('buscarCliente', '1713175071')
            ->assertSee('Hoy en Andinatel')
            ->call('agregarCliente', $cliente->id);

        $this->assertSame($this->avianca->id, $cliente->fresh()->empresa_colaboradora_id);
    }

    public function test_el_buscador_hace_una_consulta_y_devuelve_maximo_diez(): void
    {
        foreach (range(1, 12) as $i) {
            Cliente::create(['tipo_documento' => 'pasaporte', 'numero_documento' => 'PAS'.str_pad((string) $i, 4, '0', STR_PAD_LEFT), 'nombres' => 'Cliente Lote '.$i, 'telefono' => '0990000000']);
        }
        $lw = Livewire::actingAs($this->admin())->test(Listado::class)->call('abrirAgregar', $this->avianca->id)->set('buscarCliente', 'Lote');

        DB::enableQueryLog();
        $resultados = $lw->instance()->resultados();
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertCount(config('taller.convenios.buscador_max'), $resultados);
        $this->assertFalse($resultados->contains('empresa_colaboradora_id', $this->avianca->id));
    }

    public function test_quitar_un_cliente_de_otra_empresa_no_hace_nada(): void
    {
        $otra = EmpresaColaboradora::create(['nombre' => 'Andinatel']);
        $cliente = $this->clienteLibre();
        $cliente->update(['empresa_colaboradora_id' => $otra->id]);

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('abrirAgregar', $this->avianca->id)->call('quitarCliente', $cliente->id)->assertDispatched('toast');
        $this->assertSame($otra->id, $cliente->fresh()->empresa_colaboradora_id);
    }

    public function test_sin_permiso_de_empresas_no_agrega(): void
    {
        $sinPermiso = User::factory()->create(['cedula' => '1700000001']);
        Livewire::actingAs($sinPermiso)->test(Listado::class)->assertForbidden();
    }

    public function test_eliminar_con_clientes_sigue_bloqueado_con_la_cantidad(): void
    {
        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('confirmarEliminar', $this->avianca->id)->assertSet('eliminandoId', null)
            ->assertDispatched('toast', tipo: 'error');
    }
}
