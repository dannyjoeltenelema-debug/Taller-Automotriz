<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Migración 2026_11_25_000001_add_nombre_normalizado_to_empresas_colaboradoras.
 * Usa DatabaseMigrations (migrate:fresh real + rollback al final) porque prueba DDL,
 * que en MySQL no cabe en la transacción de RefreshDatabase.
 */
class NombreNormalizadoMigracionTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRACION = '2026_11_25_000001_add_nombre_normalizado_to_empresas_colaboradoras.php';

    /**
     * Pasos de rollback para deshacer hasta esta migración (incluida), contando las que vinieron después
     * (p. ej. 2026_11_26_000001_create_registros_error_table): el test no depende de ser la última.
     */
    private function pasosHasta(string $migracion): int
    {
        return count(array_filter(glob(database_path('migrations/*.php')), fn ($f) => basename($f) >= $migracion));
    }

    private function normalizados(): array
    {
        return DB::table('empresas_colaboradoras')->orderBy('nombre_normalizado')->pluck('nombre_normalizado')->all();
    }

    public function test_bd_nueva_deja_avianca_con_nombre_normalizado_y_el_rollback_funciona(): void
    {
        // Las 13 se insertan, se rellena nombre_normalizado y 2026_12_01_000001 deja solo Avianca.
        $esperados = ['AVIANCA'];

        // migrate:fresh
        $this->assertSame($esperados, $this->normalizados());

        // down() de esta migración y de la de datos; y de nuevo up(): mismo resultado.
        $this->artisan('migrate:rollback', ['--step' => $this->pasosHasta('2026_11_24_000001_insertar_empresas_colaboradoras_iniciales.php')])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('empresas_colaboradoras', 'nombre_normalizado'));
        $this->assertSame(0, DB::table('empresas_colaboradoras')->count());

        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame($esperados, $this->normalizados());
    }

    public function test_se_detiene_con_mensaje_claro_si_hay_duplicados_previos_sin_tocar_el_esquema(): void
    {
        $this->artisan('migrate:rollback', ['--step' => $this->pasosHasta(self::MIGRACION)])->assertSuccessful();
        $ahora = now();
        $antes = DB::table('empresas_colaboradoras')->max('id');
        DB::table('empresas_colaboradoras')->insert([
            ['nombre' => ' avianca ', 'porcentaje_descuento' => 0, 'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => $ahora],
            ['nombre' => 'Colegio Fernández Madrid', 'porcentaje_descuento' => 0, 'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => null],
            ['nombre' => 'COLEGIO FERNANDEZ  MADRID', 'porcentaje_descuento' => 0, 'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => null],
        ]);

        try {
            (require database_path('migrations/'.self::MIGRACION))->up();
            $this->fail('La migración debía detenerse por duplicados.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('hay nombres duplicados', $e->getMessage());
            $this->assertStringContainsString('«AVIANCA»', $e->getMessage());
            $this->assertStringContainsString('" avianca " (eliminada)', $e->getMessage());
            $this->assertStringContainsString('«COLEGIO FERNANDEZ MADRID»', $e->getMessage());
        }

        // Se verificó antes de cualquier ALTER: el esquema quedó intacto y se puede reintentar.
        $this->assertFalse(Schema::hasColumn('empresas_colaboradoras', 'nombre_normalizado'));

        // Por id: MySQL compara nombres sin tildes ni mayúsculas y borraría también las reales.
        DB::table('empresas_colaboradoras')->where('id', '>', $antes)->delete();
        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame(['AVIANCA'], $this->normalizados());
    }
}
