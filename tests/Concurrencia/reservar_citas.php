<?php

/**
 * Proceso hijo del test de concurrencia de la agenda (ConcurrenciaCitasTest, grupo "mysql").
 * Intenta reservar N citas en la misma sede, fecha y franja con AgendaCitas::reservar(), con pausas aleatorias para
 * que los procesos se intercalen. Imprime "ok" o "llena" por intento.
 *
 * Uso (lo lanza el test, no se ejecuta a mano):
 *   php tests/Concurrencia/reservar_citas.php <n> <sede_id> <fecha Y-m-d> <hora HH:MM> <proceso>
 */

use App\Exceptions\FranjaCitaLlena;
use App\Services\AgendaCitas;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $n, $sede, $fecha, $hora, $proceso] = $argv;

try {
    for ($i = 0; $i < (int) $n; $i++) {
        usleep(random_int(0, 8000));
        try {
            AgendaCitas::reservar([
                'sede_id' => (int) $sede, 'placa' => sprintf('PCC%02d%02d', (int) $proceso, $i), 'cliente_nombre' => 'Concurrencia',
                'cliente_telefono' => '0990000000', 'fecha_deseada' => $fecha, 'hora_inicio' => $hora, 'motivo' => 'x',
                'origen' => 'recepcion', 'estado' => 'confirmada',
            ]);
            echo 'ok', PHP_EOL;
        } catch (FranjaCitaLlena) {
            echo 'llena', PHP_EOL;
        }
    }
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage().PHP_EOL);
    exit(1);
}
