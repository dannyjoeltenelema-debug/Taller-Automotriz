<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Support\NombreNormalizado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Convenio corporativo: sus clientes reciben porcentaje_descuento.
 * Se elimina con soft delete (no hay "activo"): ver App\Services\GestorConvenios.
 *
 * Nombre único: `nombre_normalizado` (UNIQUE, incluye eliminadas) se calcula aquí al guardar con
 * App\Support\NombreNormalizado. No se muestra en pantallas ni se audita (es derivado de `nombre`).
 */
class EmpresaColaboradora extends Model
{
    use Auditable, InvalidaCatalogos, SoftDeletes;

    protected $table = 'empresas_colaboradoras';

    protected $fillable = ['nombre', 'ruc', 'porcentaje_descuento', 'contacto', 'telefono'];

    protected $casts = ['porcentaje_descuento' => 'decimal:2'];

    /** Derivado de `nombre`: no se registra en auditoría. */
    protected array $auditarExcluir = ['nombre_normalizado'];

    protected static function booted(): void
    {
        static::saving(function (self $e) {
            $e->nombre = NombreNormalizado::limpio($e->nombre);
            $e->nombre_normalizado = NombreNormalizado::de($e->nombre);
        });
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }
}
