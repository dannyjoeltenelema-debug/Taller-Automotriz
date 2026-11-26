<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Services\ServiciosDestacados;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Servicio del catálogo: nombre, descripción y precio referencial. Sin categoría ni estado: eliminar es definitivo
 * (las líneas de OT conservan su descripción y precio; la FK es nullOnDelete). "Destacado" se calcula por uso
 * (App\Services\ServiciosDestacados), no se guarda.
 */
class Servicio extends Model
{
    use Auditable, InvalidaCatalogos;

    protected $fillable = ['nombre', 'descripcion', 'precio_referencial'];

    protected $casts = ['precio_referencial' => 'decimal:2'];

    protected static function booted(): void
    {
        static::saved(fn () => ServiciosDestacados::olvidar());
        static::deleted(fn () => ServiciosDestacados::olvidar());
    }

    public function items(): HasMany
    {
        return $this->hasMany(OtItem::class);
    }
}
