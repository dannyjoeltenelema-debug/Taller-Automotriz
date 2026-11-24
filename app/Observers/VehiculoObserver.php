<?php

namespace App\Observers;

use App\Models\Vehiculo;
use Illuminate\Support\Str;

class VehiculoObserver
{
    public function creating(Vehiculo $vehiculo): void
    {
        $vehiculo->qr_token ??= (string) Str::uuid();
    }

    /**
     * Al borrar un vehículo se borran sus fotos una por una: el cascade de la BD no elimina los archivos.
     * (Vehiculo no usa soft delete; si algún día lo usa, esto debe pasar a forceDeleting.)
     */
    public function deleting(Vehiculo $vehiculo): void
    {
        $vehiculo->fotos()->get()->each->delete();
    }
}
