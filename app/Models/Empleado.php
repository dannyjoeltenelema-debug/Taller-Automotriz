<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\InvalidaCatalogos;
use App\Support\Permisos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Personal del taller. El cargo decide el acceso: Técnico sin usuario; Administrador y Superadmin con usuario = cédula
 * y el rol Spatie del mismo nombre (ROL_POR_CARGO). `activo = false` es una marca INTERNA: el empleado se "eliminó" pero
 * tiene historial (OT), así que queda oculto en la tabla y en los selects, y las OT antiguas siguen mostrando su nombre.
 */
class Empleado extends Model
{
    use Auditable, InvalidaCatalogos; // la lista de técnicos activos está en la caché de catálogos

    public const TECNICO = 'tecnico';

    public const ADMINISTRADOR = 'admin';

    public const SUPERADMIN = 'superadmin';

    public const CARGOS = [
        self::TECNICO => 'Técnico',
        self::ADMINISTRADOR => 'Administrador',
        self::SUPERADMIN => 'Superadmin',
    ];

    /** Cargo → rol de acceso. Un cargo que no está aquí (técnico) no tiene usuario. */
    public const ROL_POR_CARGO = [
        self::ADMINISTRADOR => Permisos::ADMINISTRADOR,
        self::SUPERADMIN => Permisos::SUPERADMIN,
    ];

    /** Cargos que tienen usuario (los técnicos no inician sesión). */
    public const CARGOS_CON_ACCESO = [self::ADMINISTRADOR, self::SUPERADMIN];

    protected $fillable = [
        'sede_id', 'user_id', 'nombres', 'apellidos', 'cedula', 'telefono', 'cargo', 'especialidad', 'activo',
    ];

    protected $casts = ['activo' => 'boolean'];

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function ordenesAsesor(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class, 'asesor_id');
    }

    public function ordenesTecnico(): HasMany
    {
        return $this->hasMany(OrdenTrabajo::class, 'tecnico_id');
    }

    /** Cambios de estado de OT que registró (historial). */
    public function cambiosEstado(): HasMany
    {
        return $this->hasMany(OtEstado::class);
    }

    /** Rol de acceso que da un cargo, o null si el cargo no tiene acceso. */
    public static function rolDeCargo(?string $cargo): ?string
    {
        return self::ROL_POR_CARGO[$cargo] ?? null;
    }

    /** Superadmin por cargo o por rol (si el usuario ya está cargado). Solo otro superadmin lo gestiona. */
    public function esSuperadmin(): bool
    {
        return $this->cargo === self::SUPERADMIN
            || ($this->relationLoaded('user') && $this->user?->hasRole(Permisos::SUPERADMIN));
    }

    /** Empleados visibles (no "eliminados" con historial). */
    public function scopeVisibles(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    /** Empleados activos que pueden ser técnicos de una OT (cargos en config/taller.php → ordenes.cargos_tecnico). */
    public function scopeTecnicosActivos(Builder $q): Builder
    {
        return $q->whereIn('cargo', config('taller.ordenes.cargos_tecnico'))->where('activo', true);
    }

    /** Empleados activos que pueden registrarse como asesor de una OT (ordenes.cargos_asesor). */
    public function scopeAsesoresActivos(Builder $q): Builder
    {
        return $q->whereIn('cargo', config('taller.ordenes.cargos_asesor'))->where('activo', true);
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim($this->nombres.' '.$this->apellidos);
    }
}
