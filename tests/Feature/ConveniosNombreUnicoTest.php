<?php

namespace Tests\Feature;

use App\Livewire\Convenios\Listado;
use App\Livewire\Sistema\Eliminados;
use App\Models\Auditoria;
use App\Models\EmpresaColaboradora;
use App\Models\User;
use App\Services\GestorConvenios;
use App\Support\NombreNormalizado;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/**
 * Nombre único de empresa colaboradora: normalizado (mayúsculas, tildes, espacios) e incluye eliminadas.
 * Solo DML: corre igual en SQLite y MySQL dentro de la transacción de RefreshDatabase.
 */
class ConveniosNombreUnicoTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // Los seeders dejan solo Avianca.
        foreach (['Colegio Fernandez Madrid', 'CFN', 'Hauwei'] as $nombre) {
            EmpresaColaboradora::create(['nombre' => $nombre]);
        }
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function crear(string $nombre)
    {
        return Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('nuevo')
            ->set('nombre', $nombre)
            ->call('guardar');
    }

    public function test_normaliza_mayusculas_tildes_y_espacios(): void
    {
        $this->assertSame('COLEGIO FERNANDEZ MADRID', NombreNormalizado::de('  Colegio   Fernández Madrid '));
        $this->assertSame('Colegio Fernández Madrid', NombreNormalizado::limpio("  Colegio \t  Fernández Madrid "));
        $this->assertSame('PENA Y NUNEZ', NombreNormalizado::de('peña y núñez'));
    }

    public static function variantesDeAvianca(): array
    {
        return [['avianca'], [' AVIANCA '], ['Avianca  '], ['  aVIÁNCA']];
    }

    #[DataProvider('variantesDeAvianca')]
    public function test_no_se_puede_crear_una_variante_de_un_nombre_existente(string $nombre): void
    {
        $this->crear($nombre)
            ->assertHasErrors('nombre')
            ->assertSee(__('convenios.nombre_duplicado'))
            ->assertSet('modal', true);

        $this->assertSame(1, EmpresaColaboradora::withTrashed()->where('nombre_normalizado', 'AVIANCA')->count());
    }

    public function test_el_nombre_con_tilde_choca_con_el_mismo_sin_tilde(): void
    {
        $this->crear('Colegio Fernández Madrid')->assertHasErrors('nombre');
        $this->crear('  colegio   fernandez MADRID ')->assertHasErrors('nombre');
    }

    public function test_crear_un_nombre_nuevo_guarda_limpio_y_normalizado(): void
    {
        $this->crear('  Banco   del Austro ')->assertHasNoErrors();

        $e = EmpresaColaboradora::where('nombre_normalizado', 'BANCO DEL AUSTRO')->firstOrFail();
        $this->assertSame('Banco del Austro', $e->nombre);
        // nombre_normalizado es derivado: no se audita.
        $auditoria = Auditoria::where('accion', 'creado')->where('auditable_type', EmpresaColaboradora::class)
            ->where('auditable_id', $e->id)->firstOrFail();
        $this->assertSame('Banco del Austro', $auditoria->valores_despues['nombre']);
        $this->assertArrayNotHasKey('nombre_normalizado', $auditoria->valores_despues);
    }

    public function test_editar_sin_cambiar_el_nombre_no_da_error_y_se_puede_corregir_mayusculas(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->firstOrFail();

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('editar', $avianca->id)
            ->set('contacto', 'Recepción')
            ->call('guardar')
            ->assertHasNoErrors()
            ->call('editar', $avianca->id)
            ->set('nombre', 'AVIANCA')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertSame('AVIANCA', $avianca->fresh()->nombre);
        $this->assertSame('Recepción', $avianca->fresh()->contacto);
    }

    public function test_editar_a_un_nombre_de_otra_empresa_da_error(): void
    {
        $cfn = EmpresaColaboradora::where('nombre', 'CFN')->firstOrFail();

        Livewire::actingAs($this->admin())->test(Listado::class)
            ->call('editar', $cfn->id)
            ->set('nombre', 'colegio FERNÁNDEZ madrid')
            ->call('guardar')
            ->assertHasErrors('nombre');

        $this->assertSame('CFN', $cfn->fresh()->nombre);
    }

    public function test_crear_un_nombre_que_existe_eliminado_pide_restaurar(): void
    {
        app(GestorConvenios::class)->eliminar(EmpresaColaboradora::where('nombre', 'Hauwei')->firstOrFail());

        $this->crear('HAUWEI')
            ->assertHasErrors('nombre')
            ->assertSee(__('convenios.nombre_eliminado'));

        $this->assertSame(1, EmpresaColaboradora::withTrashed()->where('nombre_normalizado', 'HAUWEI')->count());
    }

    public function test_restaurar_desde_sistema_no_rompe_la_unicidad(): void
    {
        $hauwei = EmpresaColaboradora::where('nombre', 'Hauwei')->firstOrFail();
        app(GestorConvenios::class)->eliminar($hauwei);
        $this->crear('Hauwei')->assertHasErrors('nombre'); // no se puede recrear mientras está eliminada

        Livewire::actingAs(User::where('cedula', '1729057412')->firstOrFail())->test(Eliminados::class)
            ->call('confirmarRestaurar', $hauwei->id)
            ->call('restaurar')
            ->assertDispatched('toast');

        $this->assertNotSoftDeleted($hauwei);
        $this->assertSame(1, EmpresaColaboradora::withTrashed()->where('nombre_normalizado', 'HAUWEI')->count());
    }

    public function test_el_indice_unique_rechaza_dos_filas_con_el_mismo_nombre_normalizado(): void
    {
        $this->expectException(QueryException::class);

        DB::table('empresas_colaboradoras')->insert([
            'nombre' => 'avianca', 'nombre_normalizado' => 'AVIANCA',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_carrera_entre_dos_guardados_da_error_de_validacion_y_no_500(): void
    {
        // Simula a otro usuario que guarda el mismo nombre justo después de nuestra validación.
        EmpresaColaboradora::creating(function (EmpresaColaboradora $e) {
            DB::table('empresas_colaboradoras')->insert([
                'nombre' => 'Banco Rival', 'nombre_normalizado' => $e->nombre_normalizado,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        $this->crear('banco rival')
            ->assertHasErrors('nombre')
            ->assertSee(__('convenios.nombre_duplicado'))
            ->assertSet('modal', true);

        // Nuestro INSERT no entró. (La fila "rival" la revierte el savepoint de createOrFirst porque el
        // test corre dentro de la transacción de RefreshDatabase; sin transacción externa se queda.)
        $this->assertDatabaseMissing('empresas_colaboradoras', ['nombre' => 'banco rival']);
        $this->assertSame(0, DB::table('auditorias')->where('accion', 'creado')->where('valores_despues', 'like', '%banco rival%')->count());
    }
}
