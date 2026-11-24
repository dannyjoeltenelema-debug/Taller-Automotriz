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
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Migración de datos 2026_11_24_000001_insertar_empresas_colaboradoras_iniciales:
 * las 13 empresas reales existen tras migrar, nunca se duplican y nunca pisan lo que el admin cambió.
 * Volver a correr la migración exige las columnas que tenía la tabla en su momento (% y teléfono): se recrean con DDL,
 * así que esas pruebas solo corren en SQLite (en MySQL el DDL hace commit implícito y rompe RefreshDatabase).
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
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Requiere DDL dentro de la transacción del test.');
        }
        if (! Schema::hasColumn('empresas_colaboradoras', 'porcentaje_descuento')) {
            (require database_path('migrations/2026_11_28_000004_quita_descuento_y_telefono_de_empresas_colaboradoras.php'))->down();
        }

        return require database_path('migrations/2026_11_24_000001_insertar_empresas_colaboradoras_iniciales.php');
    }

    private function contar(string $nombre): int
    {
        return DB::table('empresas_colaboradoras')->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower($nombre)])->count();
    }

    public function test_tras_migrar_en_limpio_existen_las_13_en_cero_sin_duplicados(): void
    {
        $filas = DB::table('empresas_colaboradoras')->get(['nombre', 'deleted_at']);

        $this->assertCount(13, $filas);
        $this->assertEqualsCanonicalizing(self::NOMBRES, $filas->pluck('nombre')->all()); // ortografía exacta
        $this->assertTrue($filas->every(fn ($f) => $f->deleted_at === null));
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
        $this->migracion(); // recrea las columnas de entonces
        DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->update(['porcentaje_descuento' => 10]);

        $this->migracion()->up();

        $this->assertSame(1, $this->contar('Avianca'));
        $this->assertEquals(10, DB::table('empresas_colaboradoras')->where('nombre', 'Avianca')->value('porcentaje_descuento'));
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
        $migracion = $this->migracion();
        Cliente::create(['tipo_documento' => 'pasaporte', 'numero_documento' => 'INI1', 'nombres' => 'Cliente', 'telefono' => '0990000000',
            'empresa_colaboradora_id' => EmpresaColaboradora::where('nombre', 'Avianca')->value('id')]);
        DB::table('empresas_colaboradoras')->where('nombre', 'CFN')->update(['porcentaje_descuento' => 5]);
        EmpresaColaboradora::where('nombre', 'LEVAPAN')->firstOrFail()->update(['contacto' => 'Recursos Humanos']);

        $migracion->down();

        $this->assertEqualsCanonicalizing(['Avianca', 'CFN', 'LEVAPAN'], DB::table('empresas_colaboradoras')->pluck('nombre')->all());
    }
}
