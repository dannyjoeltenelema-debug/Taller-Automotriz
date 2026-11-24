<?php

namespace App\Livewire\Clientes;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\Cliente;
use App\Support\Catalogos;
use App\Support\ReglasCliente;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Clientes. Campos, normalización y reglas: App\Support\ReglasCliente (las mismas del registro rápido de la OT). */
#[Layout('components.layouts.panel')]
#[Title('Clientes')]
class Listado extends Component
{
    use AvisaRegistroInexistente, ExigePermiso, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $buscar = '';

    public bool $modal = false;

    #[Locked]
    public ?int $editandoId = null;

    public string $tipo_documento = 'cedula';

    public string $numero_documento = '';

    public string $nombres = '';

    public string $telefono = '';

    public string $email = '';

    public string $direccion = '';

    public $empresa_colaboradora_id = '';

    protected function permisoRequerido(): string
    {
        return 'clientes.ver';
    }

    /** ?editar=ID abre el modal de edición (enlace desde el registro rápido de la OT). */
    public function mount(): void
    {
        if ($id = request()->integer('editar')) {
            $this->editar($id);
        }
    }

    public function updatedBuscar(): void
    {
        $this->resetPage();
    }

    public function nuevo(): void
    {
        $this->resetValidation();
        $this->editandoId = null;
        $this->fill(ReglasCliente::vacio());
        $this->modal = true;
    }

    public function editar(int $id): void
    {
        $c = Cliente::find($id);
        if (! $c) {
            $this->avisarInexistente();

            return;
        }
        $this->resetValidation();
        $this->editandoId = $c->id;
        $this->fill(ReglasCliente::desde($c));
        $this->modal = true;
    }

    public function guardar(): void
    {
        $this->authorize($this->editandoId ? 'clientes.editar' : 'clientes.crear');

        $datos = ReglasCliente::normalizar($this->only(ReglasCliente::CAMPOS));
        $this->fill($datos);
        $this->validate(ReglasCliente::reglas($datos, $this->editandoId), ReglasCliente::mensajes($datos), ReglasCliente::atributos());

        $cliente = $this->editandoId ? Cliente::find($this->editandoId) : new Cliente;
        if (! $cliente) {
            $this->avisarInexistente();

            return;
        }
        $cliente->fill(ReglasCliente::paraGuardar($datos))->save();
        if ($cliente->wasRecentlyCreated) {
            $this->dispatch('fila-nueva', id: 'cli-'.$cliente->id);
        }

        $this->modal = false;
        $this->dispatch('toast', mensaje: 'Cliente guardado.');
    }

    public function render()
    {
        $clientes = Cliente::buscar($this->buscar)
            ->select(['id', 'tipo_documento', 'numero_documento', 'nombres', 'telefono', 'email', 'empresa_colaboradora_id'])
            ->with('vehiculos:id,cliente_id,placa')
            ->withCount('ordenes')
            ->orderBy('nombres')
            ->paginate(config('taller.paginacion.clientes'));
        Catalogos::asignarConvenios($clientes->getCollection()); // empresa desde la caché: sin consulta extra

        return view('livewire.clientes.listado', [
            'clientes' => $clientes,
            'convenios' => Catalogos::convenios(),
        ]);
    }
}
