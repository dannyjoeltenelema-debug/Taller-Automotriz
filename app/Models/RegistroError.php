<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un error agrupado por huella (ver la migración create_registros_error_table).
 *
 * No usa el trait Auditable: es un registro técnico que se escribe con un upsert (sin eventos de
 * Eloquent) y auditar cada error duplicaría la escritura. Lo que hace una persona sobre él (marcar
 * resuelto, reabrir, exportar) sí se audita con Auditoria::registrar().
 */
class RegistroError extends Model
{
    public $timestamps = false;

    protected $table = 'registros_error';

    protected $guarded = ['id'];

    protected $casts = [
        'primera_vez' => 'datetime', 'ultima_vez' => 'datetime', 'resuelto_at' => 'datetime',
        'ocurrencias' => 'integer', 'linea' => 'integer', 'codigo_http' => 'integer',
    ];

    public const TIPOS = [
        'excepcion' => 'Excepción', 'livewire' => 'Livewire', 'http_404' => 'HTTP 404', 'http_403' => 'HTTP 403',
        'http_419' => 'HTTP 419', 'http_500' => 'HTTP 500',
    ];

    public const NIVELES = ['critical' => 'Crítico', 'error' => 'Error', 'warning' => 'Aviso'];

    /** Prefijo visible del código de referencia: ERR-7F3A9C. */
    public const PREFIJO = 'ERR-';

    /** Largo del código (caracteres hex de la huella). */
    public const LARGO_CODIGO = 6;

    public static function codigoDe(string $huella): string
    {
        return self::PREFIJO.strtoupper(substr($huella, 0, self::LARGO_CODIGO));
    }

    public function getCodigoAttribute(): string
    {
        return self::codigoDe($this->huella);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function resueltoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resuelto_por');
    }

    public function estaResuelto(): bool
    {
        return $this->resuelto_at !== null;
    }

    /**
     * Filtros de la pantalla (y del PDF): tipo, nivel, usuario, desde/hasta (última vez), estado y búsqueda
     * por mensaje, URL, componente, ruta o código ERR.
     */
    public function scopeFiltrar(Builder $q, array $f): Builder
    {
        return $q
            ->when($f['tipo'] ?? null, fn ($q, $v) => $q->where('tipo', $v))
            ->when($f['nivel'] ?? null, fn ($q, $v) => $q->where('nivel', $v))
            ->when($f['usuario'] ?? null, fn ($q, $v) => $q->where('user_id', $v))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('ultima_vez', '>=', $v.' 00:00:00'))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->where('ultima_vez', '<=', $v.' 23:59:59'))
            ->when(($f['estado'] ?? '') === 'abiertos', fn ($q) => $q->whereNull('resuelto_at'))
            ->when(($f['estado'] ?? '') === 'resueltos', fn ($q) => $q->whereNotNull('resuelto_at'))
            ->when(trim((string) ($f['buscar'] ?? '')) !== '', function ($q) use ($f) {
                $t = trim($f['buscar']);
                // "ERR-7F3A9C" (o "7f3a9c") → prefijo de la huella, con su índice.
                if (preg_match('/^(?:'.preg_quote(self::PREFIJO, '/').')?([0-9a-f]{4,64})$/i', $t, $m)) {
                    return $q->where('huella', 'like', strtolower($m[1]).'%');
                }

                return $q->where(fn ($q) => $q->where('mensaje', 'like', "%{$t}%")->orWhere('url', 'like', "%{$t}%")
                    ->orWhere('componente_livewire', 'like', "%{$t}%")->orWhere('ruta_nombre', 'like', "%{$t}%"));
            });
    }
}
