<?php

namespace App\Services;

use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Fotos de vehículos en el disco PRIVADO (config taller.fotos). Cada archivo subido se abre con GD y se vuelve a guardar
 * como WebP: lo que no es imagen no pasa y los metadatos EXIF (ubicación GPS) se pierden. El nombre original nunca se usa.
 */
class FotosVehiculo
{
    /**
     * @param  iterable<UploadedFile>  $archivos  ya validados por el componente
     */
    public function guardar(Vehiculo $vehiculo, iterable $archivos, ?int $usuarioId): void
    {
        $escritos = [];
        try {
            foreach ($archivos as $archivo) {
                $imagen = $this->abrir($archivo);
                $grande = $this->reducir($imagen, (int) config('taller.fotos.lado_max_px'));
                $mini = $this->reducir($grande, (int) config('taller.fotos.miniatura_px'));
                $bytes = $this->webp($grande);

                $uuid = (string) Str::uuid();
                $ruta = "vehiculos/{$vehiculo->id}/{$uuid}.webp";
                $rutaMini = "vehiculos/{$vehiculo->id}/thumbs/{$uuid}.webp";
                array_push($escritos, $ruta, $rutaMini);
                $this->disco()->put($ruta, $bytes);
                $this->disco()->put($rutaMini, $this->webp($mini));

                $vehiculo->fotos()->create([
                    'ruta' => $ruta,
                    'ruta_miniatura' => $rutaMini,
                    'ancho' => imagesx($grande),
                    'alto' => imagesy($grande),
                    'bytes' => strlen($bytes),
                    'subido_por' => $usuarioId,
                ]);
            }
        } catch (Throwable $e) {
            $this->disco()->delete($escritos); // la transacción revierte las filas; los archivos se borran aquí
            throw $e;
        }
    }

    public function borrarArchivos(VehiculoFoto $foto): void
    {
        $this->disco()->delete([$foto->ruta, $foto->ruta_miniatura]);
    }

    /**
     * Borra archivos ya sin registro (después del commit de un borrado definitivo). Si el disco falla, no lanza:
     * los registros ya no existen y lo único que queda es basura en el disco, que se anota en el log.
     *
     * @param  list<string|null>  $rutas
     */
    public function borrarRutas(array $rutas): void
    {
        $rutas = array_values(array_filter($rutas));
        if ($rutas === []) {
            return;
        }
        $error = null;
        try {
            $ok = $this->disco()->delete($rutas);
        } catch (Throwable $e) {
            $ok = false;
            $error = $e->getMessage();
        }
        if (! $ok) {
            Log::error('No se pudieron borrar archivos de fotos de vehículo.', ['rutas' => $rutas, 'error' => $error]);
        }
    }

    /** Ruta absoluta del archivo a servir; null si no existe en el disco. */
    public function rutaAbsoluta(VehiculoFoto $foto, bool $miniatura = false): ?string
    {
        $ruta = $miniatura ? $foto->ruta_miniatura : $foto->ruta;

        return $this->disco()->exists($ruta) ? $this->disco()->path($ruta) : null;
    }

    private function disco(): Filesystem
    {
        return Storage::disk(config('taller.fotos.disco'));
    }

    private function abrir(UploadedFile $archivo): GdImage
    {
        $ruta = $archivo->getRealPath();
        $info = $ruta ? @getimagesize($ruta) : false;
        $ladoMax = (int) config('taller.fotos.entrada_max_px');

        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] > $ladoMax || $info[1] > $ladoMax
            || (int) config('taller.fotos.entrada_max_mpx') * 1_000_000 < $info[0] * $info[1]) {
            $this->rechazar();
        }

        $imagen = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($ruta),
            IMAGETYPE_PNG => @imagecreatefrompng($ruta),
            IMAGETYPE_WEBP => @imagecreatefromwebp($ruta),
            default => false,
        };
        if (! $imagen) {
            $this->rechazar();
        }
        imagepalettetotruecolor($imagen);

        return $info[2] === IMAGETYPE_JPEG ? $this->enderezar($imagen, $ruta) : $imagen;
    }

    /** Aplica la orientación EXIF antes de perderla (foto de celular que no pasó por el canvas del navegador). */
    private function enderezar(GdImage $imagen, string $ruta): GdImage
    {
        $exif = function_exists('exif_read_data') ? @exif_read_data($ruta) : false;
        $grados = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return $grados !== 0 ? (imagerotate($imagen, $grados, 0) ?: $imagen) : $imagen;
    }

    private function reducir(GdImage $origen, int $ladoMax): GdImage
    {
        [$w, $h] = [imagesx($origen), imagesy($origen)];
        $escala = min(1, $ladoMax / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $escala)), max(1, (int) round($h * $escala))];

        $destino = imagecreatetruecolor($nw, $nh);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $destino;
    }

    private function webp(GdImage $imagen): string
    {
        ob_start();
        imagewebp($imagen, null, (int) config('taller.fotos.calidad'));

        return (string) ob_get_clean();
    }

    private function rechazar(): never
    {
        throw ValidationException::withMessages(['fotos' => __('vehiculos.fotos.invalida')]);
    }
}
