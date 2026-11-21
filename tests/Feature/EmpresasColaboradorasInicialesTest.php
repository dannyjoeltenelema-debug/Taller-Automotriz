<?php

namespace Tests\Feature;

use App\Livewire\Convenios\Listado;
use App\Models\Cliente;
use App\Models\EmpresaColaboradora;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\CalculadorDescuento;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Migración de datos 2026_11_24_000001_insertar_empresas_colaboradoras_iniciales:
 * las 13 empresas reales existen tras migrar, nunca se duplican y nunca pisan lo que el admin cambió.
 * Solo DML (sin DDL): corre igual en SQLite y en MySQL dentro de la transacción de RefreshDatabase.
 */
class EmpresasColaboradorasInicialesTest extends TestCase
{
    use RefreshDatabase;

    private const NOMBRES = [
        'Avianca', 'Colegio Fernandez Madrid', 'ALAMBREC', 'Canada School LIEDNEL', 'AGRIPAC',
        'Foot Print LIEDNEL', 'DEPRATI', 'QUIFATEX', 'PICHINCHA', 'LEVAPAN', 'Amable Arauz', 'Hauwei', 'CFN',
    ];

    private function migracion(): object
    {
        return require database_path('migrations/2026_11_24_000001_insertar_empresas_colaboradoras_iniciales.php');
    }

    private function contar(string $nombre): int
    {
        return DB::table('empresas_colaboradoras')->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($nombre)])->count();
    }

    public function test_tras_migrar_en_limpio_existen_las_13_en_cero_sin_duplicados(): void
    {
        $filas = DB::table('empresas_colaboradoras')->get(['nombre', 'porcentaje_descuento', 'deleted_at']);

        $this->assertCount(13, $filas);
        $this->assertEqualsCanonicalizing(self::NOMBRES, $filas->pluck('nombre')->all()); // ortografía exacta
        $this->assertTrue($filas->every(fn ($f) => (float) $f->porcentaje_descuento === 0.0 && $f->deleted_at === null));
        $this->assertCount(13, Catalogos::convenios());
    }

    public function test_ejecutar_up_dos_veces_no_duplica(): void
    {
        $this->migracion()->up();
        $this->migracion()->up();

        $this->assertSame(13, DB::table('empresas_colaboradoras')->count());
    }

    public function test_si_ya_existia_con_otro_porcentaje_no_se_cambia(): void
    {
        DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->update(['porcentaje_descuento' => 10]);

        $this->migracion()->up();

        $this->assertSame(1, $this->contar('Avianca'));
        $this->assertSame('10.00', (string) EmpresaColaboradora::where('nombre', 'Avianca')->value('porcentaje_descuento'));
    }

    public function test_si_ya_existia_con_otra_capitalizacion_o_espacios_no_se_crea_otra(): void
    {
        DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->update(['nombre' => '  avianca ']);

        $this->migracion()->up();

        $this->assertSame(1, $this->contar('Avianca'));
        $this->assertSame(0, DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->count());
    }

    public function test_si_estaba_eliminada_sigue_eliminada_y_no_se_crea_otra(): void
    {
        EmpresaColaboradora::where('nombre', 'Hauwei')->firstOrFail()->delete();

        $this->migracion()->up();

        $this->assertSame(1, $this->contar('Hauwei'));
        $this->assertNotNull(DB::table('empresas_colaboradoras')->where('nombre', 'Hauwei')->value('deleted_at'));
        $this->assertFalse(Catalogos::convenios()->contains('nombre', 'Hauwei'));
    }

    public function test_down_no_borra_las_que_tienen_clientes_porcentaje_o_cambios(): void
    {
        $this->seed(); // clientes de demo en Avianca, PICHINCHA y DEPRATI
        EmpresaColaboradora::where('nombre', 'CFN')->firstOrFail()->update(['porcentaje_descuento' => 5]);
        EmpresaColaboradora::where('nombre', 'LEVAPAN')->firstOrFail()->update(['contacto' => 'Recursos Humanos']);
        $this->assertGreaterThan(0, Cliente::whereHas('empresaColaboradora', fn ($q) => $q->where('nombre', 'Avianca'))->count());

        $this->migracion()->down();

        $quedan = DB::table('empresas_colaboradoras')->pluck('nombre')->all();
        $this->assertEqualsCanonicalizing(['Avianca', 'PICHINCHA', 'DEPRATI', 'CFN', 'LEVAPAN'], $quedan);
        $this->assertSame('5.00', (string) EmpresaColaboradora::where('nombre', 'CFN')->value('porcentaje_descuento'));
        // Volver a correr up() aquí ya no aplica: desde 2026_11_25_000001 la columna nombre_normalizado es
        // NOT NULL y esta migración (que no se edita) inserta sin ella. El recorrido real
        // (rollback de ambas y migrate) está en NombreNormalizadoMigracionTest.
    }

    public function test_admin_y_superadmin_editan_el_porcentaje_y_aplica_solo_a_ot_nuevas(): void
    {
        $this->seed();
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();
        $cliente = Cliente::where('empresa_colaboradora_id', $avianca->id)->firstOrFail();
        $emitidas = OrdenTrabajo::where('cliente_id', $cliente->id)->pluck('total', 'id')->all();
        $this->assertNotEmpty($emitidas);

        foreach (['1710000009' => '12.5', '1729057412' => '8'] as $cedula => $porcentaje) {
            Livewire::actingAs(User::where('cedula', $cedula)->firstOrFail())->test(Listado::class)
                ->call('editar', $avianca->id)
                ->set('porcentaje_descuento', $porcentaje)
                ->call('guardar')
                ->assertHasNoErrors();

            $this->assertSame((float) $porcentaje, (float) $avianca->fresh()->porcentaje_descuento);
            $this->assertSame((float) $porcentaje, (float) Catalogos::convenios()->firstWhere('id', $avianca->id)->porcentaje_descuento);
        }

        // OT nueva: 100.00 − 8 % = 92.00 (+ IVA del taller)
        $totales = app(CalculadorDescuento::class)->calcular([['cantidad' => 1, 'precio_unitario' => '100.00']], $cliente->fresh());
        $this->assertSame('8.00', $totales['descuento']);
        $this->assertSame(8.0, $totales['porcentaje_descuento']);

        // Las OT ya emitidas no cambian.
        $this->assertSame($emitidas, OrdenTrabajo::where('cliente_id', $cliente->id)->pluck('total', 'id')->all());
    }
}
