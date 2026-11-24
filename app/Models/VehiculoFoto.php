<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\FotosVehiculo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto de un vehículo. Los archivos están en el disco privado y se sirven solo por la ruta vehiculos.fotos.show. */
class VehiculoFoto extends Model
{
    use Auditable;

    protected $fillable = ['vehiculo_id', 'ruta', 'ruta_miniatura', 'ancho', 'alto', 'bytes', 'subido_por'];

    protected static function booted(): void
    {
        static::deleted(fn (self $foto) => app(FotosVehiculo::class)->borrarArchivos($foto));
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
