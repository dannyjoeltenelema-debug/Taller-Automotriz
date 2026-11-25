<?php

use App\Support\Permisos;
use Illuminate\Database\Migrations\Migration;

/**
 * Borrar un cliente o un vehículo pasa a ser definitivo: clientes.eliminar y vehiculos.eliminar quedan solo para el
 * administrador (y el superadmin). Re-sincroniza los roles con App\Support\Permisos (idempotente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Permisos::sincronizar();
    }

    /** Sin vuelta atrás automática: el reparto anterior daba esos permisos también al asesor. */
    public function down(): void {}
};
