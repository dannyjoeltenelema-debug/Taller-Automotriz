<?php

namespace App\Livewire\Sistema;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\RegistroError;
use App\Models\User;
use App\Support\RegistroErrores;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sistema > Registro de errores (solo superadmin): qué pasó, a quién, en qué pantalla, componente y
 * acción, con su traza. Los errores los escribe App\Support\RegistroErrores (agrupados por huella).
 * El visor de archivos de storage/logs sigue en Sistema > Logs (pestaña "Archivos de log").
 */
#[Layout('components.layouts.panel')]
#[Title('Registro de errores')]
class Errores extends Component
{
    use AvisaRegistroInexistente, SoloSuperadmin, WithPagination;

    private const FILTROS = ['tipo', 'nivel', 'usuario', 'desde', 'hasta', 'estado', 'buscar'];

    #[Url(except: '')]
    public string $tipo = '';

    #[Url(except: '')]
    public string $nivel = '';

    #[Url(except: '')]
    public string $usuario = '';

    #[Url(except: '')]
    public string $desde = '';

    #[Url(except: '')]
    public string $hasta = '';

    /** abiertos | resueltos | todos */
    #[Url(except: 'abiertos')]
    public string $estado = 'abiertos';

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    /** Registro abierto en el panel de detalle (solo se carga ese, con su traza). */
    public ?int $detalleId = null;

    public function updated(string $prop): void
    {
        if (in_array($prop, self::FILTROS, true)) {
            $this->resetPage();
        }
    }

    public function limpiarFiltros(): void
    {
        $this->reset(self::FILTROS);
        $this->resetPage();
    }

    public function verDetalle(int $id): void
    {
        $this->detalleId = $id;
        unset($this->detalle);
        if (! $this->detalle) {
            $this->detalleId = null;
            $this->avisarInexistente();
        }
    }

    public function cerrarDetalle(): void
    {
        $this->detalleId = null;
    }

    public function resolver(int $id): void
    {
        $r = RegistroError::find($id);
        if (! $r) {
            $this->avisarInexistente();

            return;
        }
        if (! $r->estaResuelto()) {
            $r->update(['resuelto_at' => now(), 'resuelto_por' => auth()->id(), 'huella_abierta' => null]);
            Auditoria::registrar('error_resuelto', $r, ['resuelto' => false], ['resuelto' => true, 'codigo' => $r->codigo]);
            RegistroErrores::olvidarContador();
        }
        unset($this->detalle);
        $this->dispatch('toast', mensaje: "Error {$r->codigo} marcado como resuelto.");
    }

    public function reabrir(int $id): void
    {
        $r = RegistroError::find($id);
        if (! $r) {
            $this->avisarInexistente();

            return;
        }
        if ($r->estaResuelto()) {
            // Si el error volvió a ocurrir después de resolverse, ya tiene una fila abierta nueva (misma huella).
            try {
                $r->update(['resuelto_at' => null, 'resuelto_por' => null, 'huella_abierta' => $r->huella]);
            } catch (UniqueConstraintViolationException) {
                $this->dispatch('toast', mensaje: "El error {$r->codigo} volvió a ocurrir y ya tiene un registro abierto: revise ese.", tipo: 'error');

                return;
            }
            Auditoria::registrar('error_reabierto', $r, ['resuelto' => true], ['resuelto' => false, 'codigo' => $r->codigo]);
            RegistroErrores::olvidarContador();
        }
        unset($this->detalle);
        $this->dispatch('toast', mensaje: "Error {$r->codigo} reabierto.");
    }

    /** Exporta a PDF lo filtrado (descarga desde la acción Livewire: sin recargar la página). */
    public function exportarPdf(): StreamedResponse
    {
        $filtros = $this->filtros();
        $tope = (int) config('taller.errores.max_filas_pdf');
        $registros = RegistroError::query()->filtrar($filtros)->with('user:id,name,cedula')
            ->latest('ultima_vez')->limit($tope)
            ->get(['id', 'nivel', 'tipo', 'codigo_http', 'mensaje', 'componente_livewire', 'accion_livewire', 'ruta_nombre', 'url', 'ocurrencias', 'ultima_vez', 'user_id', 'huella', 'resuelto_at']);

        Auditoria::registrar('exportado', null, null, ['tipo' => 'errores_pdf', 'filas' => $registros->count()] + array_filter($filtros));

        $pdf = Pdf::loadView('pdf.errores', [
            'registros' => $registros,
            'filtros' => $filtros,
            'usuarios' => $this->usuarios->keyBy('id'),
            'empresa' => Empresa::actual(),
            'tope' => $tope,
        ])->setPaper('a4', 'landscape');

        return response()->streamDownload(fn () => print ($pdf->output()), 'errores-'.now()->format('Ymd-His').'.pdf');
    }

    #[Computed]
    public function usuarios()
    {
        return User::orderBy('name')->get(['id', 'name', 'cedula']);
    }

    #[Computed]
    public function detalle(): ?RegistroError
    {
        return $this->detalleId
            ? RegistroError::with(['user:id,name,cedula', 'resueltoPor:id,name'])->find($this->detalleId)
            : null;
    }

    /**
     * Traza en bloques: las líneas del proyecto se resaltan y las de vendor se pliegan.
     *
     * @return list<array{tipo: string, lineas: list<string>}>
     */
    public static function bloquesDeTraza(?string $traza): array
    {
        $bloques = [];
        foreach (preg_split('/\R/', (string) $traza) ?: [] as $linea) {
            if ($linea === '') {
                continue;
            }
            $tipo = str_contains($linea, 'vendor/') ? 'vendor' : (preg_match('#^(?:\#\d+|En) (app|routes|resources|bootstrap|database|config|tests)/#', $linea) ? 'propia' : 'otra');
            if ($bloques && end($bloques)['tipo'] === $tipo) {
                $bloques[array_key_last($bloques)]['lineas'][] = $linea;
            } else {
                $bloques[] = ['tipo' => $tipo, 'lineas' => [$linea]];
            }
        }

        return $bloques;
    }

    /** Texto plano del detalle para "Copiar detalle" (se pega en un chat o correo). */
    public static function textoDe(RegistroError $r): string
    {
        $l = fn ($k, $v) => $v === null || $v === '' ? null : str_pad($k.':', 14).$v;

        return implode("\n", array_filter([
            $r->codigo.' · '.(RegistroError::NIVELES[$r->nivel] ?? $r->nivel).' · '.(RegistroError::TIPOS[$r->tipo] ?? $r->tipo),
            $l('Mensaje', $r->mensaje),
            $l('Excepción', $r->clase_excepcion),
            $l('Archivo', $r->archivo ? $r->archivo.':'.$r->linea : null),
            $l('Petición', trim(($r->metodo ?? '').' '.($r->url ?? ''))),
            $l('Ruta', $r->ruta_nombre),
            $l('Componente', $r->componente_livewire ? $r->componente_livewire.' → '.$r->accion_livewire : null),
            $l('Usuario', $r->user ? $r->user->name.' ('.$r->user->cedula.')' : null),
            $l('IP', $r->ip),
            $l('Ocurrencias', $r->ocurrencias.' (primera '.$r->primera_vez?->format('d/m/Y H:i:s').', última '.$r->ultima_vez?->format('d/m/Y H:i:s').')'),
            $l('Estado', $r->estaResuelto() ? 'Resuelto el '.$r->resuelto_at->format('d/m/Y H:i') : 'Abierto'),
            $r->traza ? "Traza:\n".$r->traza : null,
        ]));
    }

    private function filtros(): array
    {
        $this->validate([
            'tipo' => ['nullable', 'in:'.implode(',', array_keys(RegistroError::TIPOS))],
            'nivel' => ['nullable', 'in:'.implode(',', array_keys(RegistroError::NIVELES))],
            'usuario' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
            'estado' => ['required', 'in:abiertos,resueltos,todos'],
            'buscar' => ['nullable', 'string', 'max:150'],
        ]);

        return $this->only(self::FILTROS);
    }

    public function render()
    {
        return view('livewire.sistema.errores', [
            'registros' => RegistroError::query()->filtrar($this->filtros())
                ->with('user:id,name,cedula')
                ->latest('ultima_vez')->latest('id')
                ->paginate(config('taller.paginacion.errores'), [
                    'id', 'nivel', 'tipo', 'codigo_http', 'mensaje', 'componente_livewire', 'accion_livewire',
                    'ruta_nombre', 'url', 'ocurrencias', 'ultima_vez', 'user_id', 'huella', 'resuelto_at',
                ]),
            'tipos' => RegistroError::TIPOS,
            'niveles' => RegistroError::NIVELES,
        ]);
    }
}
