<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;

/** Marca de vehículo. Se alimenta sola desde el combobox (registro rápido y formulario de vehículo). */
class Marca extends Model
{
    use Auditable, InvalidaCatalogos;

    protected $fillable = ['nombre'];

    public function vehiculos(): HasMany
    {
        return $this->hasMany(Vehiculo::class);
    }

    /** La marca con ese nombre (sin distinguir mayúsculas, tildes ni espacios); si no existe, la crea. */
    public static function resolver(string $nombre): self
    {
        $limpio = NombreNormalizado::limpio($nombre);
        $clave = NombreNormalizado::de($limpio);
        $buscar = fn () => self::get(['id', 'nombre'])->first(fn (self $m) => NombreNormalizado::de($m->nombre) === $clave);

        try {
            return $buscar() ?? self::create(['nombre' => self::conMayuscula($limpio)]);
        } catch (UniqueConstraintViolationException $e) {
            return $buscar() ?? throw $e; // otro usuario la creó entre la lectura y el INSERT
        }
    }

    /** "toyota" → "Toyota"; lo que ya trae mayúsculas se respeta ("BMW", "BYD"). */
    private static function conMayuscula(string $nombre): string
    {
        return $nombre === mb_strtolower($nombre) ? mb_convert_case($nombre, MB_CASE_TITLE) : $nombre;
    }
}
