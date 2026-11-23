<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Catalogos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\PeticionLivewire;
use Tests\TestCase;

/**
 * Medición de Nueva OT (no es una aserción; grupo "medicion"): carga inicial (consultas, KB, ms) y cada
 * clic en un chip de servicio fijo por la ruta real de update (peticiones, KB enviados/recibidos, consultas, ms).
 * Sirve de antes/después del rediseño del formulario (docs/REPORTE_*_formulario_ot.md).
 *
 * Uso:  $env:MEDICION_ETIQUETA="antes"; php vendor/bin/phpunit --group=medicion --filter=MedicionFormularioOtTest
 * Resultado: storage/app/medicion/formulario-ot-<etiqueta>.md
 */
#[Group('medicion')]
class MedicionFormularioOtTest extends TestCase
{
    use PeticionLivewire;
    use RefreshDatabase;

    private const REPETICIONES = 7;

    private const CLICS = 5;

    public function test_medir_nueva_ot(): void
    {
        $this->seed();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->actingAs(User::where('cedula', '1729057412')->firstOrFail());

        // Carga inicial: mediana de varias cargas (la primera calienta la caché de catálogos).
        $this->get('/panel/ordenes/nueva');
        $ms = [];
        for ($i = 0; $i < self::REPETICIONES; $i++) {
            [$html, $consultasCarga, $t] = $this->medir(fn () => $this->get('/panel/ordenes/nueva')->assertOk()->getContent());
            $ms[] = $t;
        }
        sort($ms);
        $snapshot = $this->snapshotDe($html, 'ordenes.formulario');
        $carga = sprintf("| Carga inicial | %d | %.1f | %.1f | %.1f |\n", $consultasCarga, strlen($html) / 1024, strlen($snapshot) / 1024, $ms[intdiv(count($ms), 2)]);

        // Clics en chips: antes, cada uno era una petición de update (lo que el usuario esperaba para ver la fila).
        // Desde la FASE 2 el chip es Alpine: 0 peticiones; se mide en cambio Guardar con esas líneas.
        $ids = Catalogos::servicios()->pluck('id')->all();
        $filas = '';
        $porServidor = str_contains($html, 'wire:click="agregarServicio');
        if (! $porServidor) {
            $items = array_map(fn ($id) => ['tipo' => 'servicio_fijo', 'servicio_id' => $id, 'descripcion' => 'Servicio', 'cantidad' => '1', 'precio_unitario' => '10.00'],
                array_slice($ids, 0, self::CLICS));
            $updates = ['items' => $items, 'cliente_id' => 1, 'vehiculo_id' => \App\Models\Vehiculo::where('cliente_id', 1)->value('id'), 'kilometraje_ingreso' => 50000, 'asesor_id' => \App\Models\Empleado::asesoresActivos()->value('id')];
            $req = strlen(json_encode(['components' => [['snapshot' => $snapshot, 'updates' => $updates, 'calls' => [['path' => '', 'method' => 'guardar', 'params' => ['52.50']]]]]]));
            [$r, $consultas, $t] = $this->medir(fn () => $this->postLivewire($snapshot, $updates, [['guardar', ['52.50']]])->assertOk());
            $filas = sprintf("| 1 a %d | 0 (Alpine) | — | — | — | 0 | 0 |\n| Guardar con %d líneas | 1 | %.1f | %.1f | — | %d | %.1f |\n",
                self::CLICS, self::CLICS, $req / 1024, strlen($r->getContent()) / 1024, $consultas, $t);
        }
        for ($i = 0; $porServidor && $i < self::CLICS; $i++) {
            $id = $ids[$i % count($ids)];
            $req = strlen(json_encode(['components' => [['snapshot' => $snapshot, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => 'agregarServicio', 'params' => [$id]]]]]]));
            [$r, $consultas, $t] = $this->medir(fn () => $this->postLivewire($snapshot, [], [['agregarServicio', [$id]]])->assertOk());
            $snapshot = $this->snapshotNuevo($r);
            $filas .= sprintf("| %d | 1 | %.1f | %.1f | %.1f | %d | %.1f |\n", $i + 1, $req / 1024, strlen($r->getContent()) / 1024,
                strlen((string) $r->json('components.0.effects.html')) / 1024, $consultas, $t);
        }

        $etiqueta = getenv('MEDICION_ETIQUETA') ?: 'actual';
        $md = "# Nueva OT ({$etiqueta})\n\nSQLite en memoria, sin Debugbar ni arranque de PHP (solo el costo del componente).\n\n"
            ."| Pantalla | Consultas | HTML KB | Snapshot KB | ms (mediana) |\n|---|---:|---:|---:|---:|\n".$carga
            ."\n## Clic en un chip de servicio fijo\n\n| Clic | Peticiones | Request KB | Respuesta KB | HTML re-renderizado KB | Consultas | ms |\n|---:|---:|---:|---:|---:|---:|---:|\n".$filas;
        @mkdir(storage_path('app/medicion'), 0777, true);
        file_put_contents(storage_path("app/medicion/formulario-ot-{$etiqueta}.md"), $md);
        fwrite(STDOUT, "\n".$md);

        $this->assertNotSame('', $filas);
    }

    /** @return array{0: mixed, 1: int, 2: float} resultado, consultas y ms */
    private function medir(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $t = hrtime(true);
        $resultado = $fn();
        $ms = (hrtime(true) - $t) / 1e6;
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [$resultado, $consultas, $ms];
    }
}
