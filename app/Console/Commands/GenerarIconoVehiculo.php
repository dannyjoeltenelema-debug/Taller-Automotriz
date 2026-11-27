<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Versiones optimizadas del ícono de vehículo (public/images/vehiculo_icono.png, que no se toca):
 * vehiculo_icono-{32,64,128}.webp y .png de respaldo. Se re-codifican con GD conservando la transparencia.
 * Uso: php artisan taller:icono-vehiculo (solo hace falta si cambia el original; los archivos van en el repo).
 */
class GenerarIconoVehiculo extends Command
{
    public const TAMANOS = [32, 64, 128];

    protected $signature = 'taller:icono-vehiculo';

    protected $description = 'Genera las versiones WebP y PNG (32, 64 y 128 px) del ícono de vehículo';

    public function handle(): int
    {
        $origen = public_path('images/vehiculo_icono.png');
        $original = is_file($origen) ? @imagecreatefrompng($origen) : false;
        if (! $original) {
            $this->error("No se pudo leer {$origen}.");

            return self::FAILURE;
        }

        foreach (self::TAMANOS as $lado) {
            $lienzo = imagecreatetruecolor($lado, $lado);
            imagealphablending($lienzo, false);
            imagesavealpha($lienzo, true);
            imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
            imagecopyresampled($lienzo, $original, 0, 0, 0, 0, $lado, $lado, imagesx($original), imagesy($original));

            $base = public_path("images/vehiculo_icono-{$lado}");
            imagewebp($lienzo, "{$base}.webp", 90);
            imagepng($lienzo, "{$base}.png", 9);
            imagedestroy($lienzo);
            $this->line("vehiculo_icono-{$lado}: ".filesize("{$base}.webp").' B (webp) · '.filesize("{$base}.png").' B (png)');
        }
        imagedestroy($original);

        return self::SUCCESS;
    }
}
