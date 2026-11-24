<?php

namespace App\Livewire\Configuracion;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\ChecklistItem;
use App\Models\Servicio;
use App\Support\NombreNormalizado;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Servicios (por categoría, con destacados) y checklist de recepción. Las marcas se alimentan solas. */
#[Layout('components.layouts.panel')]
#[Title('Catálogos')]
class Catalogos extends Component
{
    use AvisaRegistroInexistente, ExigePermiso;

    #[Url(except: 'servicios')]
    public string $tab = 'servicios';

    // Servicio (modal)
    public bool $modalServicio = false;

    #[Locked]
    public ?int $servicioId = null;

    public array $servicio = ['nombre' => '', 'descripcion' => '', 'categoria' => '', 'precio_referencial' => '', 'orden' => '', 'activo' => true, 'destacado' => false];

    // Checklist
    public string $c_nombre = '';

    /** Ítem que se renombra (abre el modal). */
    public ?int $renombrandoId = null;

    public string $c_renombrar = '';

    protected function permisoRequerido(): string
    {
        return 'catalogos.ver';
    }

    // ───────────── Servicios ─────────────

    public function nuevoServicio(): void
    {
        $this->resetValidation();
        $this->reset(['servicioId', 'servicio']);
        $this->servicio['orden'] = (string) ((int) Servicio::max('orden') + 1);
        $this->modalServicio = true;
    }

    public function editarServicio(int $id): void
    {
        $s = Servicio::find($id);
        if (! $s) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->servicioId = $s->id;
        $this->servicio = [
            'nombre' => $s->nombre, 'descripcion' => (string) $s->descripcion, 'categoria' => (string) $s->categoria,
            'precio_referencial' => (string) $s->precio_referencial, 'orden' => (string) $s->orden,
            'activo' => $s->activo, 'destacado' => $s->destacado,
        ];
        $this->modalServicio = true;
    }

    public function guardarServicio(): void
    {
        $this->authorize($this->servicioId ? 'catalogos.editar' : 'catalogos.crear');
        foreach (['nombre', 'descripcion', 'categoria'] as $campo) {
            $this->servicio[$campo] = NombreNormalizado::limpio((string) ($this->servicio[$campo] ?? ''));
        }

        $datos = $this->validate([
            'servicio.nombre' => ['required', 'string', 'max:120', function (string $a, $valor, \Closure $falla) {
                $clave = NombreNormalizado::de($valor);
                if (Servicio::whereKeyNot($this->servicioId ?? 0)->pluck('nombre')->contains(fn ($n) => NombreNormalizado::de($n) === $clave)) {
                    $falla(__('catalogos.errores.servicio_repetido'));
                }
            }],
            'servicio.descripcion' => ['nullable', 'string', 'max:255'],
            'servicio.categoria' => ['nullable', 'string', 'max:60'],
            'servicio.precio_referencial' => ['required', 'numeric', 'min:0', 'max:99999'],
            'servicio.orden' => ['required', 'integer', 'min:0', 'max:9999'],
            'servicio.activo' => ['boolean'],
            'servicio.destacado' => ['boolean', function (string $a, $valor, \Closure $falla) {
                if ($valor && $this->destacadosLlenos()) {
                    $falla(__('catalogos.errores.destacados', ['max' => config('taller.ordenes.destacados_max')]));
                }
            }],
        ], [], __('catalogos.atributos'))['servicio'];

        $datos['descripcion'] = $datos['descripcion'] ?: null;
        $datos['categoria'] = $datos['categoria'] ?: null;

        $servicio = $this->servicioId ? Servicio::find($this->servicioId) : new Servicio;
        if (! $servicio) {
            $this->avisarInexistente();

            return;
        }
        $servicio->fill($datos)->save();

        $this->modalServicio = false;
        $this->dispatch('toast', mensaje: 'Servicio guardado.');
        $this->dispatch('fila-nueva', id: 'srv-'.$servicio->id);
    }

    private function destacadosLlenos(): bool
    {
        return Servicio::where('destacado', true)->whereKeyNot($this->servicioId ?? 0)->count() >= config('taller.ordenes.destacados_max');
    }

    public function toggleServicio(int $id): void
    {
        $this->authorize('catalogos.editar');
        $s = Servicio::find($id);
        if (! $s) {
            $this->avisarInexistente();

            return;
        }
        $s->update(['activo' => ! $s->activo]);
    }

    /** Un servicio usado en órdenes no se borra (se perdería el vínculo): se desactiva. */
    public function eliminarServicio(int $id): void
    {
        $this->authorize('catalogos.eliminar');
        $s = Servicio::withExists('items')->find($id);
        if (! $s) {
            $this->avisarInexistente();

            return;
        }
        if ($s->items_exists) {
            $this->dispatch('toast', tipo: 'error', mensaje: __('catalogos.errores.servicio_usado', ['nombre' => $s->nombre]));

            return;
        }
        $s->delete();
        $this->dispatch('toast', mensaje: 'Servicio eliminado.');
    }

    // ───────────── Checklist de recepción ─────────────

    public function agregarChecklist(): void
    {
        $this->authorize('catalogos.crear');
        $this->c_nombre = ChecklistItem::nombreLimpio($this->c_nombre);
        $this->validate(['c_nombre' => $this->reglasChecklist()], [], ['c_nombre' => 'ítem']);
        ChecklistItem::create(['nombre' => $this->c_nombre, 'orden' => (int) ChecklistItem::max('orden') + 1]);
        $this->reset('c_nombre');
    }

    public function renombrarChecklist(int $id): void
    {
        $c = ChecklistItem::find($id);
        if (! $c) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->renombrandoId = $c->id;
        $this->c_renombrar = $c->nombre;
    }

    public function guardarNombreChecklist(): void
    {
        $this->authorize('catalogos.editar');
        $c = ChecklistItem::find($this->renombrandoId);
        if (! $c) {
            $this->renombrandoId = null;
            $this->avisarInexistente();

            return;
        }
        $this->c_renombrar = ChecklistItem::nombreLimpio($this->c_renombrar);
        $this->validate(['c_renombrar' => $this->reglasChecklist($c->id)], [], ['c_renombrar' => 'ítem']);
        $c->update(['nombre' => $this->c_renombrar]);
        $this->renombrandoId = null;
        $this->dispatch('toast', mensaje: 'Ítem renombrado.');
    }

    private function reglasChecklist(?int $ignorar = null): array
    {
        return ['bail', 'required', 'string', 'max:'.config('taller.ordenes.checklist.nombre_max'), 'not_regex:/[<>]/',
            function (string $a, $valor, \Closure $falla) use ($ignorar) {
                $otro = ChecklistItem::porNombre($valor);
                if ($otro && $otro->id !== $ignorar) {
                    $falla(__('catalogos.errores.checklist_repetido'));
                }
            }];
    }

    public function toggleChecklist(int $id): void
    {
        $this->authorize('catalogos.editar');
        $c = ChecklistItem::find($id);
        if (! $c) {
            $this->avisarInexistente();

            return;
        }
        $c->update(['activo' => ! $c->activo]);
    }

    /** Un ítem marcado en alguna orden no se elimina: se desactiva. */
    public function eliminarChecklist(int $id): void
    {
        $this->authorize('catalogos.eliminar');
        $c = ChecklistItem::find($id);
        if (! $c) {
            $this->avisarInexistente();

            return;
        }
        if ($c->usadoEnOrdenes()) {
            $this->dispatch('toast', tipo: 'error', mensaje: __('catalogos.errores.checklist_usado', ['nombre' => $c->nombre]));

            return;
        }
        $c->delete();
        $this->dispatch('toast', mensaje: 'Ítem eliminado.');
    }

    public function moverChecklist(int $id, int $dir): void
    {
        $this->authorize('catalogos.editar');
        $items = ChecklistItem::orderBy('orden')->orderBy('id')->get()->values();
        $i = $items->search(fn ($c) => $c->id === $id);
        $j = $i + $dir;
        if ($i === false || $j < 0 || $j >= $items->count()) {
            return;
        }
        [$a, $b] = [$items[$i], $items[$j]];
        $items->each(fn ($c, $k) => $c->orden = $k + 1);
        [$a->orden, $b->orden] = [$b->orden, $a->orden];
        $items->each->save();
    }

    public function render()
    {
        // Solo se consulta la pestaña visible (la otra no se dibuja).
        $servicios = $this->tab === 'servicios'
            ? Servicio::orderBy('categoria')->orderBy('orden')->orderBy('nombre')->get()
            : collect();

        return view('livewire.configuracion.catalogos', [
            'grupos' => $servicios->groupBy(fn ($s) => $s->categoria ?? __('ordenes.presupuesto.sin_categoria')),
            'categorias' => $servicios->pluck('categoria')->filter()->unique()->sort()->values(),
            'destacados' => $servicios->where('destacado', true)->count(),
            'checklist' => $this->tab === 'checklist' ? ChecklistItem::orderBy('orden')->orderBy('id')->get() : collect(),
        ]);
    }
}
