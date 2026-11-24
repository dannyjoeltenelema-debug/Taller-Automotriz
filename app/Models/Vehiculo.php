<?php

namespace App\Models;

use App\Enums\TipoCombustible;
use App\Models\Concerns\Auditable;
use App\Support\Placa;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehiculo extends Model
{
    use Auditable;

    public const TRANSMISIONES = ['manual' => 'Manual', 'automatica' => 'Automática'];

    protected $fillable = [
        'placa', 'cliente_id', 'marca_id', 'modelo', 'anio', 'color', 'vin', 'numero_motor',
        'tipo_combustible', 'transmision', 'intervalo_mantenimiento_km', 'kilometraje_actual', 'activo',
    ];

    protected $casts = ['activo' => 'boolean', 'tipo_combustible' => TipoCombustible::class];

    /** Defaults en memoria (iguales a los de la migración) para instancias recién creadas. */
    protected $attributes = [
        'tipo_combustible' => 'gasolina',
        'transmision' => 'manual',
        'activo' => true,
    ];

    /** Kilómetros entre mantenimientos: el propio del vehículo o el de config/taller.php. */
    public function intervaloKm(): int
    {
        return (int) ($this->intervalo_mantenimiento_km ?? config('taller.intervalo_mantenimiento_km'));
    }

    /** Siempre se guarda normalizada: PBA4521. */
    protected function placa(): Attribute
    {
        return Attribute::make(set: fn (?string $v) => Placa::normalizar($v));
    }

    public function getPlacaFormateadaAttribute(): string
    {
        return Placa::formatear($this->placa);
    }

    /** "Marca Modelo". Requiere marca cargada con eager loading (no consulta dentro de bucles). */
    public function getMarcaModeloAttribute(): string
    {
        return trim(($this->marca?->nombre ?? '').' '.$this->modelo);
    }

    /** "Marca Modelo Año". */
    public function getDescripcionAttribute(): string
    {
        return trim($this->marca_modelo.' '.$this->anio);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function marca(): BelongsTo
    {
        return $this->belongsTo(Marca::class);
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(VehiculoFoto::class)->orderBy('id');
    }

    public function ordenes(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class);
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class);
    }

    /** Última OT no cancelada (para próximo mantenimiento). */
    public function ultimaOrden(): ?OrdenTrabajo
    {
        return $this->ordenes()->where('estado', '!=', 'cancelado')->latest('fecha_ingreso')->first();
    }

    public function proximoKilometraje(): ?int
    {
        return $this->proximoKilometrajeDesde($this->ultimaOrden());
    }

    /** Igual que proximoKilometraje() pero con la última OT ya cargada (evita otra consulta). */
    public function proximoKilometrajeDesde(?OrdenTrabajo $ultima): ?int
    {
        if ($ultima?->proximo_kilometraje) {
            return (int) $ultima->proximo_kilometraje;
        }

        return $this->kilometraje_actual ? $this->kilometraje_actual + $this->intervaloKm() : null;
    }

    /**
     * Ficha del portal público: vehículo + marca + propietario en UNA consulta (JOIN).
     * Devuelve el vehículo con las relaciones marca y cliente ya asignadas (solo las columnas
     * que muestra el portal), así la vista no dispara consultas adicionales.
     *
     * @throws ModelNotFoundException
     */
    public static function paraPortal(string $token): self
    {
        $v = static::query()
            ->join('marcas', 'marcas.id', '=', 'vehiculos.marca_id')
            ->join('clientes', 'clientes.id', '=', 'vehiculos.cliente_id')
            ->where('vehiculos.qr_token', $token)
            ->where('vehiculos.activo', true)
            ->select([
                'vehiculos.*',
                'marcas.nombre as _marca_nombre',
                'clientes.nombres as _cliente_nombres', 'clientes.numero_documento as _cliente_documento',
            ])
            ->firstOrFail();

        $a = $v->getAttributes();
        $v->setRawAttributes(array_filter($a, fn ($k) => ! str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY), true);

        $marca = (new Marca)->newFromBuilder(['id' => $v->marca_id, 'nombre' => $a['_marca_nombre']]);
        $cliente = (new Cliente)->newFromBuilder([
            'id' => $v->cliente_id, 'nombres' => $a['_cliente_nombres'], 'numero_documento' => $a['_cliente_documento'],
        ]);

        return $v->setRelation('marca', $marca)->setRelation('cliente', $cliente);
    }

    public static function porPlaca(?string $placa): ?self
    {
        return static::where('placa', Placa::normalizar($placa))->first();
    }
}
