<?php

namespace App\Console\Commands;

use App\Models\RegistroError;
use Illuminate\Console\Command;

/**
 * Retención del registro de errores (programado a diario en routes/console.php):
 *  - resueltos con más de taller.errores.dias_resueltos días desde que se resolvieron;
 *  - cualquiera (resuelto o no) que no se repite hace más de taller.errores.dias_retencion días.
 * Borra en lotes para no bloquear la tabla. --simular solo cuenta.
 */
class PurgarErrores extends Command
{
    protected $signature = 'errores:purgar {--simular : Solo muestra cuántos se borrarían}';

    protected $description = 'Purga del registro de errores los resueltos y los viejos (días en config/taller.php)';

    public function handle(): int
    {
        $resueltos = now()->subDays((int) config('taller.errores.dias_resueltos'));
        $viejos = now()->subDays((int) config('taller.errores.dias_retencion'));

        $consulta = fn () => RegistroError::query()->where(fn ($q) => $q
            ->where('resuelto_at', '<', $resueltos)
            ->orWhere('ultima_vez', '<', $viejos));

        $total = $consulta()->count();
        if ($this->option('simular')) {
            $this->info("Se borrarían {$total} registros de error.");

            return self::SUCCESS;
        }

        $borrados = 0;
        do {
            $ids = $consulta()->limit(500)->pluck('id');
            $borrados += $ids->isEmpty() ? 0 : RegistroError::whereKey($ids)->delete();
        } while ($ids->isNotEmpty());

        $this->info("Registros de error borrados: {$borrados}.");

        return self::SUCCESS;
    }
}
