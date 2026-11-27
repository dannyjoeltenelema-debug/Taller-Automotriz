<?php

use App\Support\Permisos;
use Illuminate\Database\Migrations\Migration;

/**
 * Pantalla Administración › Sedes: permisos sedes.ver/crear/editar/eliminar para el administrador (y el superadmin).
 * Re-sincroniza los roles con App\Support\Permisos (idempotente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Permisos::sincronizar();
    }

    /** Sin vuelta atrás automática: quitar el módulo de Permisos y volver a sincronizar. */
    public function down(): void {}
};
