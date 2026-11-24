<?php

namespace App\Livewire\Concerns;

use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Fotos por subir de un vehículo (archivos temporales de Livewire). El navegador ya las envía comprimidas
 * (Alpine fotosVehiculo); aquí se validan y App\Services\FotosVehiculo las recodifica y guarda.
 */
trait ManejaFotos
{
    use WithFileUploads;

    /** @var array<int, TemporaryUploadedFile> */
    public array $fotos = [];

    protected function reglasFotos(int $existentes = 0): array
    {
        return [
            'fotos' => ['array', 'max:'.max(0, config('taller.fotos_max_por_vehiculo') - $existentes)],
            'fotos.*' => ['bail', 'image', 'mimes:jpeg,jpg,png,webp', 'max:'.config('taller.fotos.max_kb')],
        ];
    }

    protected function mensajesFotos(): array
    {
        return [
            'fotos.max' => __('vehiculos.fotos.lleno', ['max' => config('taller.fotos_max_por_vehiculo')]),
            'fotos.*.image' => __('vehiculos.fotos.invalida'),
            'fotos.*.mimes' => __('vehiculos.fotos.invalida'),
            'fotos.*.max' => __('vehiculos.fotos.grande', ['mb' => round(config('taller.fotos.max_kb') / 1024, 1)]),
        ];
    }

    /** Vacía las fotos por subir y avisa al navegador para que limpie sus miniaturas. */
    protected function limpiarFotos(): void
    {
        $this->fotos = [];
        $this->dispatch('fotos-limpiar');
    }
}
