<?php

namespace App\Livewire\Configuracion;

use App\Livewire\Concerns\ExigePermiso;
use App\Models\Empresa;
use App\Rules\CedulaRucEcuador;
use App\Services\LogoEmpresa;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Datos del taller (administrador y superadmin) y logo. El IVA ya no se edita aquí: el cálculo sigue usando
 * empresa.iva_porcentaje. El logo se procesa al elegir el archivo (App\Services\LogoEmpresa).
 */
#[Layout('components.layouts.panel')]
#[Title('Datos del taller')]
class DatosEmpresa extends Component
{
    use ExigePermiso, WithFileUploads;

    private const CAMPOS = ['razon_social', 'ruc', 'telefono', 'email', 'direccion'];

    public array $form = [];

    /** Archivo recién elegido (temporal de Livewire). Se procesa y se descarta en updatedLogoArchivo(). */
    public ?TemporaryUploadedFile $logoArchivo = null;

    protected function permisoRequerido(): string
    {
        return 'taller.ver';
    }

    public function mount(): void
    {
        $e = Empresa::actual();
        foreach (self::CAMPOS as $campo) {
            $this->form[$campo] = (string) $e?->{$campo};
        }
    }

    public function guardar(): void
    {
        $this->authorize('taller.editar');
        $this->validate([
            'form.razon_social' => ['required', 'string', 'max:150'],
            'form.ruc' => ['required', 'digits:13', new CedulaRucEcuador('ruc')],
            'form.telefono' => ['nullable', 'regex:/^\+?\d{9,13}$/'],
            'form.email' => ['nullable', 'email'],
            'form.direccion' => ['nullable', 'string', 'max:255'],
        ], [], ['form.razon_social' => 'razón social', 'form.ruc' => 'RUC', 'form.telefono' => 'teléfono']);

        $e = Empresa::first() ?? new Empresa(['iva_porcentaje' => config('taller.iva_por_defecto')]);
        $datos = array_intersect_key($this->form, array_flip(self::CAMPOS));
        $e->fill(array_map(fn ($v) => $v === '' ? null : $v, $datos))->save();
        $this->dispatch('toast', mensaje: __('configuracion.guardado'));
    }

    /** Al elegir el archivo: valida, re-codifica y guarda logo, favicon y apple-touch-icon. */
    public function updatedLogoArchivo(LogoEmpresa $logos): void
    {
        $this->authorize('taller.editar');
        try {
            $this->validate(['logoArchivo' => ['required', 'file', 'max:'.config('taller.logo.max_kb'), 'mimes:png,jpg,jpeg,webp,ico']], [
                'logoArchivo.mimes' => __('configuracion.logo.formato'),
                'logoArchivo.max' => __('configuracion.logo.peso'),
            ], ['logoArchivo' => 'logo']);

            $empresa = Empresa::first();
            if (! $empresa) {
                $this->addError('logoArchivo', __('errores.registro_inexistente'));

                return;
            }
            $logos->guardar($empresa, $this->logoArchivo);
        } catch (ValidationException $e) {
            $this->reset('logoArchivo');
            $this->setErrorBag(['logoArchivo' => $e->validator->errors()->first() ?: $e->getMessage()]);

            return;
        }

        $this->reset('logoArchivo');
        $this->dispatch('marca-empresa-actualizada', logo: Empresa::actual()?->logoUrl());
        $this->dispatch('toast', mensaje: __('configuracion.logo.guardado'));
    }

    public function quitarLogo(LogoEmpresa $logos): void
    {
        $this->authorize('taller.editar');
        $empresa = Empresa::first();
        if ($empresa?->logo) {
            $logos->quitar($empresa);
        }
        $this->resetErrorBag('logoArchivo');
        $this->dispatch('marca-empresa-actualizada', logo: null);
        $this->dispatch('toast', mensaje: __('configuracion.logo.quitado'));
    }

    public function render()
    {
        return view('livewire.configuracion.datos-empresa', ['empresa' => Empresa::actual()]);
    }
}
