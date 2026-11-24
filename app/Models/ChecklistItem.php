<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Ítem del checklist de recepción. Lo alimentan los usuarios desde la OT: el nombre es único sin distinguir
 * mayúsculas, tildes ni espacios (nombre_normalizado, calculado al guardar).
 */
class ChecklistItem extends Model
{
    use Auditable;
    use InvalidaCatalogos;

    protected $fillable = ['nombre', 'activo', 'orden'];

    protected $casts = ['activo' => 'boolean'];

    /** Derivado de `nombre`: no se registra en auditoría. */
    protected array $auditarExcluir = ['nombre_normalizado'];

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $item->nombre = self::nombreLimpio($item->nombre);
            $item->nombre_normalizado = NombreNormalizado::de($item->nombre);
        });
    }

    /** Trim, espacios colapsados y primera letra en mayúscula: "  llanta  de emergencia" → "Llanta de emergencia". */
    public static function nombreLimpio(?string $nombre): string
    {
        $limpio = NombreNormalizado::limpio($nombre);

        return mb_strtoupper(mb_substr($limpio, 0, 1)).mb_substr($limpio, 1);
    }

    public static function porNombre(?string $nombre): ?self
    {
        return self::where('nombre_normalizado', NombreNormalizado::de($nombre))->first();
    }

    /** El ítem con ese nombre (sin distinguir mayúsculas); si no existe, lo crea al final de la lista. */
    public static function resolver(string $nombre): self
    {
        try {
            return self::porNombre($nombre)
                ?? self::create(['nombre' => $nombre, 'activo' => true, 'orden' => (int) self::max('orden') + 1]);
        } catch (UniqueConstraintViolationException) {
            return self::porNombre($nombre); // otro usuario lo creó entre la lectura y el INSERT
        }
    }

    /** ¿Alguna orden lo tiene marcado? (las órdenes guardan el checklist por nombre, en JSON). */
    public function usadoEnOrdenes(): bool
    {
        return OrdenTrabajo::query()->conChecklistMarcado($this->nombre)->exists();
    }
}
