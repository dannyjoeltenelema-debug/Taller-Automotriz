<?php

namespace App\Services;

use App\Models\Empresa;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Logo del taller: se re-codifica con GD (descarta lo que no sea imagen y quita metadatos) y se generan tres PNG en el
 * disco "public" (el logo se ve en el portal público):
 *  - logo de la barra: alto fijo (config taller.logo.alto_barra), ancho proporcional;
 *  - favicon cuadrado (taller.logo.favicon) con fondo transparente;
 *  - apple-touch-icon cuadrado (taller.logo.apple) con fondo blanco (iOS pinta de negro la transparencia).
 * Acepta PNG, JPG, WEBP e ICO. SVG no (puede llevar scripts). Las rutas se guardan en `empresa`.
 */
class LogoEmpresa
{
    private const CARPETA = 'empresa';

    /** @throws ValidationException (clave "logo") si el archivo no es una imagen válida */
    public function guardar(Empresa $empresa, UploadedFile $archivo): void
    {
        $origen = $this->abrir((string) file_get_contents($archivo->getRealPath()));
        $disco = Storage::disk(config('taller.logo.disco'));

        try {
            $alto = (int) config('taller.logo.alto_barra');
            $ancho = max(1, min((int) round(imagesx($origen) * $alto / imagesy($origen)), (int) config('taller.logo.ancho_max')));
            $rutas = [
                'logo' => self::CARPETA.'/logo.png',
                'favicon' => self::CARPETA.'/favicon-32.png',
                'apple_touch_icon' => self::CARPETA.'/apple-touch-icon.png',
            ];
            $disco->put($rutas['logo'], $this->png($this->escalar($origen, $ancho, $alto, null)));
            $lado = (int) config('taller.logo.favicon');
            $disco->put($rutas['favicon'], $this->png($this->cuadrado($origen, $lado, null)));
            $lado = (int) config('taller.logo.apple');
            $disco->put($rutas['apple_touch_icon'], $this->png($this->cuadrado($origen, $lado, [255, 255, 255])));
        } finally {
            imagedestroy($origen);
        }

        // touch: updated_at cambia aunque las rutas sean las mismas, así la URL (?v=) cambia y el navegador no usa la caché vieja.
        $empresa->fill($rutas)->touch();
    }

    public function quitar(Empresa $empresa): void
    {
        $disco = Storage::disk(config('taller.logo.disco'));
        $disco->delete(array_filter([$empresa->logo, $empresa->favicon, $empresa->apple_touch_icon]));
        $empresa->fill(['logo' => null, 'favicon' => null, 'apple_touch_icon' => null])->save();
    }

    // ───────────── GD ─────────────

    private function abrir(string $bytes): GdImage
    {
        if (str_starts_with($bytes, "\x00\x00\x01\x00")) {
            $bytes = $this->imagenDeIco($bytes);
        }
        $info = @getimagesizefromstring($bytes);
        $tipos = [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_BMP];
        $max = (int) config('taller.logo.entrada_max_px');
        if (! $info || ! in_array($info[2], $tipos, true)) {
            throw ValidationException::withMessages(['logo' => __('configuracion.logo.no_es_imagen')]);
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] > $max || $info[1] > $max) {
            throw ValidationException::withMessages(['logo' => __('configuracion.logo.muy_grande', ['max' => $max])]);
        }
        $img = @imagecreatefromstring($bytes);
        if (! $img) {
            throw ValidationException::withMessages(['logo' => __('configuracion.logo.no_es_imagen')]);
        }
        imagepalettetotruecolor($img);

        return $img;
    }

    /**
     * ICO: toma la imagen más grande del contenedor. Si es PNG se usa tal cual; si es un DIB (BMP sin cabecera de
     * archivo, con el alto duplicado por la máscara AND) se le arma la cabecera BMP para que GD la lea.
     */
    private function imagenDeIco(string $ico): string
    {
        $n = unpack('v', substr($ico, 4, 2))[1] ?? 0;
        $mejor = null;
        for ($i = 0; $i < min($n, 64); $i++) {
            $e = substr($ico, 6 + $i * 16, 16);
            if (strlen($e) < 16) {
                break;
            }
            $d = unpack('Cw/Ch/Cc/Cr/vplanes/vbits/Vtam/Voff', $e);
            $area = ($d['w'] ?: 256) * ($d['h'] ?: 256);
            if (! $mejor || $area > $mejor['area']) {
                $mejor = ['area' => $area, 'tam' => $d['tam'], 'off' => $d['off']];
            }
        }
        $datos = $mejor ? substr($ico, $mejor['off'], $mejor['tam']) : '';
        if ($datos === '' || strlen($datos) < 40) {
            throw ValidationException::withMessages(['logo' => __('configuracion.logo.no_es_imagen')]);
        }
        if (str_starts_with($datos, "\x89PNG")) {
            return $datos;
        }

        // DIB: BITMAPINFOHEADER con alto = 2 × alto real (imagen + máscara). Se corrige el alto y se antepone "BM".
        $cab = unpack('Vtam/lancho/lalto/vplanos/vbits/Vcompresion/Vbytes/lx/ly/Vcolores', substr($datos, 0, 40));
        $alto = intdiv(abs($cab['alto']), 2);
        $paleta = $cab['bits'] <= 8 ? ($cab['colores'] ?: 1 << $cab['bits']) * 4 : 0;
        $datos = substr_replace($datos, pack('l', $alto), 8, 4);
        $offset = 14 + $cab['tam'] + $paleta;

        return 'BM'.pack('V', 14 + strlen($datos)).pack('v', 0).pack('v', 0).pack('V', $offset).$datos;
    }

    /** @param  array{int,int,int}|null  $fondo  null = transparente */
    private function lienzo(int $ancho, int $alto, ?array $fondo): GdImage
    {
        $img = imagecreatetruecolor($ancho, $alto);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, $fondo ? imagecolorallocate($img, ...$fondo) : imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        return $img;
    }

    private function escalar(GdImage $origen, int $ancho, int $alto, ?array $fondo): GdImage
    {
        $img = $this->lienzo($ancho, $alto, $fondo);
        imagecopyresampled($img, $origen, 0, 0, 0, 0, $ancho, $alto, imagesx($origen), imagesy($origen));

        return $img;
    }

    /** La imagen completa dentro de un cuadrado (sin recortar), centrada. */
    private function cuadrado(GdImage $origen, int $lado, ?array $fondo): GdImage
    {
        [$w, $h] = [imagesx($origen), imagesy($origen)];
        $escala = $lado / max($w, $h);
        [$nw, $nh] = [max(1, (int) round($w * $escala)), max(1, (int) round($h * $escala))];
        $img = $this->lienzo($lado, $lado, $fondo);
        imagecopyresampled($img, $origen, intdiv($lado - $nw, 2), intdiv($lado - $nh, 2), 0, 0, $nw, $nh, $w, $h);

        return $img;
    }

    private function png(GdImage $img): string
    {
        imagesavealpha($img, true);
        ob_start();
        imagepng($img, null, 9);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
