<?php

namespace App\Http\Controllers;

use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use App\Services\FotosVehiculo;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sirve una foto privada. La ruta usa scopeBindings: una foto de otro vehículo responde 404. */
class VehiculoFotoController extends Controller
{
    public function __invoke(FotosVehiculo $fotos, Vehiculo $vehiculo, VehiculoFoto $foto, string $tamano = 'grande'): BinaryFileResponse
    {
        Gate::authorize('view', $foto);

        $ruta = $fotos->rutaAbsoluta($foto, $tamano === 'miniatura');
        abort_unless($ruta !== null, 404);

        $respuesta = response()->file($ruta, ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff']);

        return $respuesta->setPrivate()->setMaxAge(86400);
    }
}
