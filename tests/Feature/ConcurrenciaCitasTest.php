<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Services\AgendaCitas;
use App\Support\Catalogos;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Concurrencia REAL de la agenda: varios procesos PHP reservan la misma franja a la vez contra MySQL. Con 2 cupos por
 * franja, solo 2 reservas entran (sin sobreventa) y ninguna falla por deadlock.
 * Solo corre con phpunit.mysql.xml (SQLite no tiene bloqueos de fila ni conexiones paralelas).
 *
 * No usa RefreshDatabase: los procesos hijos necesitan ver datos confirmados. Deja la BD
 * de tests migrada desde cero y marca el estado para que el siguiente test vuelva a migrar.
 */
#[Group('mysql')]
class ConcurrenciaCitasTest extends TestCase
{
    private const PROCESOS = 5;

    private const INTENTOS_POR_PROCESO = 2;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Solo MySQL (php artisan test --configuration=phpunit.mysql.xml).');
        }

        $this->artisan('migrate:fresh', ['--seed' => true, '--force' => true]);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false; // los datos de este test quedaron confirmados
        parent::tearDown();
    }

    public function test_reservas_en_paralelo_no_sobrevenden_la_franja(): void
    {
        $sede = Catalogos::sedePrincipal()->id;
        $fecha = now()->next(Carbon::SATURDAY)->addWeek()->toDateString();
        $hora = '10:00';

        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => config('database.connections.mysql.host'),
            'DB_PORT' => (string) config('database.connections.mysql.port'),
            'DB_DATABASE' => config('database.connections.mysql.database'),
            'DB_USERNAME' => config('database.connections.mysql.username'),
            'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
            'CACHE_STORE' => 'array',
        ]);

        $procesos = [];
        for ($p = 0; $p < self::PROCESOS; $p++) {
            $cmd = [PHP_BINARY, base_path('tests/Concurrencia/reservar_citas.php'), (string) self::INTENTOS_POR_PROCESO, (string) $sede, $fecha, $hora, (string) $p];
            $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($proc);
            $procesos[] = [$proc, $pipes];
        }

        $resultados = [];
        $errores = [];
        foreach ($procesos as [$proc, $pipes]) {
            $salida = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $codigoSalida = proc_close($proc);
            if ($codigoSalida !== 0 || trim($error) !== '') {
                $errores[] = "salida {$codigoSalida}: ".trim($error);
            }
            array_push($resultados, ...array_filter(array_map('trim', explode("\n", $salida))));
        }

        $this->assertSame([], $errores, "Algún proceso falló (¿deadlock?):\n".implode("\n", $errores));
        $this->assertCount(self::PROCESOS * self::INTENTOS_POR_PROCESO, $resultados);
        $this->assertSame(AgendaCitas::capacidad(), count(array_keys($resultados, 'ok', true)));
        $this->assertSame(AgendaCitas::capacidad(), Cita::where('sede_id', $sede)->delDia($fecha)->where('hora_inicio', $hora)->count());
    }
}
