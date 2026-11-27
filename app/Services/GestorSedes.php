<?php

namespace App\Services;

use App\Models\Sede;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sedes del taller. Reglas:
 *  - siempre hay exactamente UNA sede principal: marcar otra desmarca la anterior en la misma transacción, la única
 *    principal no se puede desmarcar y la principal no se elimina;
 *  - una sede se elimina solo si no tiene empleados, órdenes de trabajo, citas ni registros de inventario o facturas
 *    (inventario y facturas se LEEN con el query builder: este servicio no toca su código).
 * La caché de catálogos (sedes) se invalida sola al guardar o borrar (trait InvalidaCatalogos de Sede).
 */
class GestorSedes
{
    /** Tablas que impiden borrar una sede → clave del texto en lang/es/sedes.php (registros.*). */
    private const DEPENDENCIAS = [
        'empleados' => 'empleados',
        'ordenes_trabajo' => 'ordenes',
        'citas' => 'citas',
        'inventarios' => 'inventarios',
        'movimientos_inventario' => 'movimientos',
        'facturas' => 'facturas',
    ];

    /**
     * Crea o actualiza una sede.
     *
     * @param  array{nombre: string, direccion: string, telefono: ?string, es_principal: bool}  $datos
     */
    public function guardar(?Sede $sede, array $datos): Sede
    {
        return DB::transaction(function () use ($sede, $datos) {
            $principal = (bool) $datos['es_principal'];
            $sede ??= new Sede(['empresa_id' => DB::table('empresa')->value('id'), 'activa' => true, 'codigo' => $this->codigoLibre($datos['nombre'])]);

            // Desmarcar la única principal dejaría al taller sin ella.
            if ($sede->exists && $sede->es_principal && ! $principal) {
                throw ValidationException::withMessages(['form.es_principal' => __('sedes.errores.desmarcar_principal')]);
            }
            // La primera sede del taller es la principal aunque no se marque.
            $principal = $principal || ! Sede::query()->where('es_principal', true)->whereKeyNot($sede->id ?? 0)->exists();

            $sede->fill([
                'nombre' => $datos['nombre'],
                'direccion' => $datos['direccion'],
                'telefono' => $datos['telefono'] ?: null,
            ]);
            $sede->save();

            if ($principal) {
                $this->hacerPrincipal($sede);
            }

            return $sede;
        });
    }

    /** Marca la sede como principal y desmarca la anterior (en transacción, con la fila de la anterior bloqueada). */
    public function marcarPrincipal(Sede $sede): void
    {
        DB::transaction(fn () => $this->hacerPrincipal($sede));
    }

    /**
     * Cuántos registros dependen de la sede, solo los que hay.
     *
     * @return array<string, int> clave de lang/es/sedes.php (registros.*) => cantidad
     */
    public function registros(Sede $sede): array
    {
        $conteo = [];
        foreach (self::DEPENDENCIAS as $tabla => $clave) {
            $n = DB::table($tabla)->where('sede_id', $sede->id)->count();
            if ($n > 0) {
                $conteo[$clave] = $n;
            }
        }

        return $conteo;
    }

    /** @throws ValidationException si es la principal o tiene registros (el mensaje dice cuáles y cuántos). */
    public function eliminar(Sede $sede): void
    {
        DB::transaction(function () use ($sede) {
            $sede = Sede::query()->lockForUpdate()->find($sede->id) ?? $sede;
            if ($sede->es_principal) {
                throw ValidationException::withMessages(['sede' => __('sedes.errores.eliminar_principal')]);
            }
            $registros = $this->registros($sede);
            if ($registros) {
                throw ValidationException::withMessages(['sede' => __('sedes.errores.con_registros', [
                    'nombre' => $sede->nombre, 'detalle' => $this->detalle($registros),
                ])]);
            }
            $sede->delete();
        });
    }

    /** "3 empleados, 12 órdenes de trabajo y 1 cita". */
    public function detalle(array $registros): string
    {
        $partes = array_map(fn ($clave, $n) => trans_choice('sedes.registros.'.$clave, $n, ['n' => $n]), array_keys($registros), $registros);

        return count($partes) > 1 ? implode(', ', array_slice($partes, 0, -1)).' y '.end($partes) : ($partes[0] ?? '');
    }

    private function hacerPrincipal(Sede $sede): void
    {
        Sede::query()->where('es_principal', true)->whereKeyNot($sede->id)->lockForUpdate()->get()
            ->each(fn (Sede $otra) => $otra->update(['es_principal' => false]));
        if (! $sede->es_principal) {
            $sede->update(['es_principal' => true]);
        }
    }

    /** Código interno único (columna NOT NULL UNIQUE de 10 caracteres): iniciales del nombre y, si choca, un número. */
    private function codigoLibre(string $nombre): string
    {
        $base = Str::upper(Str::substr(collect(preg_split('/\s+/', Str::ascii(trim($nombre))))
            ->filter()->map(fn ($p) => Str::substr(preg_replace('/[^A-Za-z0-9]/', '', $p), 0, 1))->join(''), 0, 6)) ?: 'SEDE';
        $usados = Sede::query()->where('codigo', 'like', $base.'%')->pluck('codigo')->all();
        $codigo = $base;
        for ($i = 2; in_array($codigo, $usados, true); $i++) {
            $codigo = Str::substr($base, 0, 10 - strlen((string) $i)).$i;
        }

        return $codigo;
    }
}
