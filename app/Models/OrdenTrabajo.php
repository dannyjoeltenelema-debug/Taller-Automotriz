<?php

namespace App\Models;

use App\Enums\TipoDescuento;
use App\Models\Concerns\Auditable;
use App\Models\Inventario\MovimientoInventario;
use App\Support\Dinero;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenTrabajo extends Model
{
    use Auditable;

    protected $table = 'ordenes_trabajo';

    public const ESTADOS = [
        'recibido' => 'Recibido',
        'en_proceso' => 'En proceso',
        'listo_entrega' => 'Listo para entrega',
        'entregado' => 'Entregado',
        'cancelado' => 'Cancelado',
    ];

    public const ESTADOS_ACTIVOS = ['recibido', 'en_proceso', 'listo_entrega'];

    /** Estados de cobro (etiquetas en lang/es/ordenes.php → cobro.estados). Solo 'pagado' lleva forma de cobro. */
    public const ESTADOS_COBRO = ['pendiente', 'pagado'];

    public const COBRO_PAGADO = 'pagado';

    public const NIVELES_COMBUSTIBLE = ['reserva' => 'Reserva', '1/4' => '1/4', '1/2' => '1/2', '3/4' => '3/4', 'lleno' => 'Lleno'];

    /**
     * Formas de cobro que se pueden elegir hoy (etiquetas en lang/es/ordenes.php → formas_cobro). La columna de la BD
     * también admite 'tarjeta' (OT antiguas): se sigue mostrando, pero ya no se ofrece. Ver etiquetaFormaCobro().
     */
    public const FORMAS_COBRO = ['efectivo', 'transferencia'];

    protected $fillable = [
        'codigo', 'sede_id', 'vehiculo_id', 'cliente_id', 'asesor_id', 'tecnico_id',
        'fecha_ingreso', 'fecha_entrega', 'kilometraje_ingreso', 'proximo_kilometraje', 'nivel_combustible',
        'observaciones_recepcion', 'checklist', 'diagnostico', 'estado',
        'subtotal', 'descuento_tipo', 'descuento_porcentaje', 'descuento', 'iva', 'iva_porcentaje', 'incluye_iva', 'total', 'estado_cobro', 'forma_cobro',
    ];

    /** Defaults en memoria (iguales a los de la migración) para instancias recién creadas. */
    protected $attributes = ['descuento_tipo' => 'ninguno', 'descuento_porcentaje' => 0];

    /** Etiqueta de una forma de cobro (también las antiguas que ya no se ofrecen, como 'tarjeta'). */
    public static function etiquetaFormaCobro(?string $forma): ?string
    {
        if ($forma === null || $forma === '') {
            return null;
        }
        $clave = "ordenes.formas_cobro.{$forma}";

        return __($clave) === $clave ? $forma : __($clave);
    }

    protected $casts = [
        'fecha_ingreso' => 'datetime',
        'fecha_entrega' => 'datetime',
        'checklist' => 'array',
        'subtotal' => 'decimal:2',
        'descuento_tipo' => TipoDescuento::class,
        'descuento_porcentaje' => 'decimal:2',
        'descuento' => 'decimal:2',
        'iva' => 'decimal:2',
        'iva_porcentaje' => 'decimal:2',
        'incluye_iva' => 'boolean',
        'total' => 'decimal:2',
    ];

    /** Nota opcional que el observer guarda junto al cambio de estado (no es columna). */
    public ?string $notaCambioEstado = null;

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'asesor_id');
    }

    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'tecnico_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OtItem::class, 'orden_id');
    }

    public function historialEstados(): HasMany
    {
        return $this->hasMany(OtEstado::class, 'orden_id')->orderBy('created_at')->orderBy('id');
    }

    public function cita(): HasOne
    {
        return $this->hasOne(Cita::class, 'orden_id');
    }

    public function factura(): HasOne
    {
        return $this->hasOne(Factura::class, 'orden_id');
    }

    /** Salidas de stock asociadas (módulo Inventario). */
    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'orden_id');
    }

    public function scopeActivas(Builder $q): Builder
    {
        return $q->whereIn('estado', self::ESTADOS_ACTIVOS);
    }

    /** OT que tienen marcado ese ítem del checklist de recepción (JSON, por nombre). */
    public function scopeConChecklistMarcado(Builder $q, string $nombre): Builder
    {
        if ($q->getConnection()->getDriverName() === 'sqlite') {
            return $q->whereRaw(
                "EXISTS (SELECT 1 FROM json_each(ordenes_trabajo.checklist) AS c WHERE json_extract(c.value, '$.nombre') = ? AND json_extract(c.value, '$.ok') = 1)",
                [$nombre]
            );
        }

        return $q->whereJsonContains('checklist', ['nombre' => $nombre, 'ok' => true]);
    }

    /** Texto de la línea de descuento del resumen ("Descuento ROL", "Descuento 10%"); null si no hay descuento. */
    public function etiquetaDescuento(): ?string
    {
        return match ($this->descuento_tipo) {
            TipoDescuento::Rol => __('ordenes.descuento.linea_rol'),
            TipoDescuento::Porcentaje => __('ordenes.descuento.linea_porcentaje', ['porcentaje' => Dinero::porcentajeLegible($this->descuento_porcentaje)]),
            default => null,
        };
    }

    // ───────────── Transiciones de estado (config/taller.php → ordenes.transiciones) ─────────────

    /** Estado con el que nace toda OT: el primero del catálogo ESTADOS (hoy "Recibido"). No se elige en el formulario. */
    public static function estadoInicial(): string
    {
        return array_key_first(self::ESTADOS);
    }

    /** @return list<string> */
    public static function transicionesDesde(string $estado): array
    {
        return config("taller.ordenes.transiciones.{$estado}", []);
    }

    /** Estado final (entregado, cancelado): sin transiciones configuradas. */
    public static function esEstadoFinal(string $estado): bool
    {
        return array_key_exists($estado, self::ESTADOS) && self::transicionesDesde($estado) === [];
    }

    /**
     * Estados a los que $user puede pasar esta OT (sin incluir el actual). Una OT nueva parte del estado inicial.
     * Desde un estado final solo el superadmin puede reabrirla (al estado ordenes.reabrir_a).
     *
     * @return list<string>
     */
    public function estadosSiguientes(?User $user): array
    {
        $actual = $this->exists ? $this->getRawOriginal('estado') : self::estadoInicial();

        if (self::esEstadoFinal($actual)) {
            return $user?->hasRole('superadmin') ? [config('taller.ordenes.reabrir_a')] : [];
        }

        return self::transicionesDesde($actual);
    }

    /** @return list<string> estado actual + siguientes (opciones de un selector). */
    public function estadosElegibles(?User $user): array
    {
        $actual = $this->exists ? $this->getRawOriginal('estado') : self::estadoInicial();

        return array_values(array_unique([$actual, ...$this->estadosSiguientes($user)]));
    }

    public function puedePasarA(string $nuevo, ?User $user): bool
    {
        return in_array($nuevo, $this->estadosElegibles($user), true);
    }

    public function getEstadoLabelAttribute(): string
    {
        return self::ESTADOS[$this->estado] ?? $this->estado;
    }
}
