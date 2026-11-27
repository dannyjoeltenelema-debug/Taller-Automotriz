<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Support\Catalogos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** El taller (una sola fila). */
class Empresa extends Model
{
    use Auditable, InvalidaCatalogos;

    protected $table = 'empresa';

    protected $fillable = ['razon_social', 'ruc', 'logo', 'favicon', 'apple_touch_icon', 'iva_porcentaje', 'telefono', 'email', 'direccion'];

    protected $casts = ['iva_porcentaje' => 'decimal:2'];

    public function sedes(): HasMany
    {
        return $this->hasMany(Sede::class);
    }

    /** Datos del taller (caché de catálogos; se invalida al guardar). */
    public static function actual(): ?self
    {
        return Catalogos::empresa();
    }

    /** IVA vigente desde empresa.iva_porcentaje; respaldo en config/taller.php si aún no hay fila. */
    public static function ivaPorcentaje(): float
    {
        return (float) (static::actual()?->iva_porcentaje ?? config('taller.iva_por_defecto'));
    }

    /** URL pública del logo de la barra (con ?v= para no usar una copia vieja en caché), o null si no hay. */
    public function logoUrl(): ?string
    {
        return $this->urlPublica($this->logo);
    }

    public function faviconUrl(): ?string
    {
        return $this->urlPublica($this->favicon);
    }

    public function appleTouchIconUrl(): ?string
    {
        return $this->urlPublica($this->apple_touch_icon);
    }

    /**
     * Logo como data URI para los PDF (dompdf) y la etiqueta imprimible: no dependen de que el servidor se pida a sí
     * mismo por HTTP. Null si no hay logo o el archivo no está.
     */
    public function logoDataUri(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return rescue(function () {
            $disco = Storage::disk(config('taller.logo.disco'));

            return $disco->exists($this->logo) ? 'data:image/png;base64,'.base64_encode($disco->get($this->logo)) : null;
        }, null, false);
    }

    /** Relativa al host de la petición (asset): funciona aunque APP_URL no coincida con el puerto de Apache. */
    private function urlPublica(?string $ruta): ?string
    {
        return $ruta ? asset('storage/'.$ruta).'?v='.($this->updated_at?->getTimestamp() ?? 0) : null;
    }

    /** Teléfono en formato internacional para wa.me (593XXXXXXXXX). */
    public function telefonoWhatsapp(): string
    {
        $t = preg_replace('/\D/', '', (string) $this->telefono);
        if (str_starts_with($t, '0')) {
            $t = '593'.substr($t, 1);
        }

        return $t;
    }
}
