<?php

namespace Database\Seeders;

use App\Support\Permisos;
use Illuminate\Database\Seeder;

/** Roles y permisos finales (superadmin y administrador): definidos en App\Support\Permisos. */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        Permisos::sincronizar();
    }
}
