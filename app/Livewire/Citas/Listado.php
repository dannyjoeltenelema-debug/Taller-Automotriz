<?php

namespace App\Livewire\Citas;

use App\Exceptions\FranjaCitaLlena;
use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\DisponibilidadCitas;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Cita;
use App\Models\Vehiculo;
use App\Rules\PlacaEcuador;
use App\Services\AgendaCitas;
use App\Support\Catalogos;
use App\Support\Placa;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.panel')]
#[Title('Citas / Solicitudes')]
class Listado extends Component
{
    use AvisaRegistroInexistente, DisponibilidadCitas, ExigePermiso, WithPagination;

    #[Url(except: 'abiertas')]
    public string $estado = 'abiertas';

    #[Url(except: '')]
    public string $fecha = '';

    // Alta desde recepción
    public bool $modal = false;

    public array $form = [];

    protected function permisoRequerido(): string
    {
        return 'citas.ver';
    }

    /** Agenda que muestra el selector de la nueva cita: la de la sede elegida (o la principal). */
    protected function sedeAgenda(): ?int
    {
        return (int) ($this->form['sede_id'] ?? 0) ?: Catalogos::sedePrincipal()?->id;
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function updatedFecha(): void
    {
        $this->resetPage();
    }

    public function confirmar(int $id): void
    {
        Cita::whereKey($id)->where('estado', 'pendiente')->update(['estado' => 'confirmada']);
        $this->dispatch('toast', mensaje: 'Cita confirmada.');
    }

    public function cancelar(int $id): void
    {
        Cita::whereKey($id)->whereIn('estado', ['pendiente', 'confirmada'])->update(['estado' => 'cancelada']);
        $this->dispatch('toast', mensaje: 'Cita cancelada.');
    }

    /** Abre el formulario de OT precargado; al guardarse la OT se enlaza orden_id y la cita pasa a "atendida". */
    public function convertir(int $id)
    {
        $cita = Cita::find($id);
        if (! $cita) {
            $this->avisarInexistente();

            return null;
        }
        if ($cita->orden_id) {
            return $this->redirectRoute('ordenes.edit', $cita->orden_id, navigate: true);
        }

        return $this->redirectRoute('ordenes.create', ['cita' => $cita->id], navigate: true);
    }

    public function nueva(): void
    {
        $this->resetValidation();
        $this->form = [
            'sede_id' => auth()->user()->empleado?->sede_id ?? Catalogos::sedePrincipal()?->id,
            'placa' => '', 'cliente_nombre' => '', 'cliente_telefono' => '',
            'fecha_deseada' => '', 'hora_inicio' => '',
            'motivo' => '', 'observacion' => '',
        ];
        $this->modal = true;
        $this->dispatch('citas-disponibilidad'); // si el selector ya estaba montado, refresca la ocupación
    }

    /** Al escribir la placa, si el vehículo existe se completan nombre y teléfono. */
    public function updatedFormPlaca(): void
    {
        if ($v = Vehiculo::with('cliente')->where('placa', Placa::normalizar($this->form['placa']))->first()) {
            $this->form['cliente_nombre'] = $v->cliente->nombres;
            $this->form['cliente_telefono'] = $v->cliente->telefono;
        }
    }

    public function guardar(): void
    {
        $this->validate([
            'form.sede_id' => ['required', 'exists:sedes,id'],
            'form.placa' => ['required', new PlacaEcuador],
            'form.cliente_nombre' => ['required', 'string', 'max:150'],
            'form.cliente_telefono' => ['required', 'regex:/^\+?\d{9,13}$/'],
            'form.motivo' => ['required', 'string', 'max:150'],
            'form.observacion' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'form.placa' => 'placa', 'form.cliente_nombre' => 'nombre', 'form.cliente_telefono' => 'teléfono',
            'form.motivo' => 'motivo',
        ]);

        // Día permitido (sábado o domingo), dentro de la anticipación y franja que no empezó (AgendaCitas).
        foreach (AgendaCitas::errores($this->form['fecha_deseada'] ?? null, $this->form['hora_inicio'] ?? null) as $campo => $mensaje) {
            $this->addError($campo === 'fecha' ? 'form.fecha_deseada' : 'form.hora_inicio', $mensaje);

            return;
        }

        try {
            // Cupo: solo inserta si la franja tiene lugar, con bloqueo (sin sobreventa).
            $cita = AgendaCitas::reservar($this->form + [
                'vehiculo_id' => Vehiculo::porPlaca($this->form['placa'])?->id,
                'origen' => 'recepcion',
                'estado' => 'confirmada',
            ]);
        } catch (FranjaCitaLlena $e) {
            $this->form['hora_inicio'] = '';
            $this->addError('form.hora_inicio', $e->getMessage());
            $this->dispatch('citas-disponibilidad');

            return;
        }

        $this->modal = false;
        $this->dispatch('toast', mensaje: 'Cita registrada.');
        $this->dispatch('fila-nueva', id: 'cita-'.$cita->id);
    }

    public function render()
    {
        $citas = Cita::query()
            ->with([
                'vehiculo:id,marca_id,modelo', 'vehiculo.marca:id,nombre',
                'orden:id,codigo', 'sede:id,nombre',
            ])
            ->when($this->estado === 'abiertas', fn ($q) => $q->whereIn('estado', ['pendiente', 'confirmada']))
            ->when(! in_array($this->estado, ['abiertas', 'todas']), fn ($q) => $q->where('estado', $this->estado))
            ->when($this->fecha, fn ($q) => $q->delDia($this->fecha))
            ->orderBy('fecha_deseada')->orderBy('hora_inicio')
            ->paginate(config('taller.paginacion.citas'));

        return view('livewire.citas.listado', [
            'citas' => $citas,
            'sedes' => Catalogos::sedesActivas(),
        ]);
    }
}
