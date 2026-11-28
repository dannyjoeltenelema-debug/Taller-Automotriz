<?php

namespace Tests\Concerns;

use App\Models\Empleado;
use App\Models\User;
use App\Support\Permisos;
use Database\Factories\EmpleadoFactory;

/**
 * Personal de prueba creado dentro de cada test con factories: los seeders solo siembran a los dos superadmin
 * (1729057412 y 1721708608). Cada método es idempotente (si la cédula ya existe, devuelve el mismo registro).
 * La contraseña de los usuarios es su cédula, como al crearlos desde la pantalla de Empleados.
 */
trait PersonalDePrueba
{
    /** Administradora con empleado vinculado (María Fernanda López, 1710000009). */
    protected function administrador(): User
    {
        return $this->usuarioAdministrador('1710000009', 'María Fernanda', 'López Cevallos', 'admin@taller.ec', '0992223344');
    }

    /** Segundo administrador con empleado vinculado (Diego Salazar Mena, 1712345675). */
    protected function segundoAdministrador(): User
    {
        return $this->usuarioAdministrador('1712345675', 'Diego', 'Salazar Mena', null, '0991112233');
    }

    /** Técnico sin usuario (por defecto Carlos Guamán Quishpe, 1723456784). */
    protected function tecnico(string $cedula = '1723456784', string $nombres = 'Carlos', string $apellidos = 'Guamán Quishpe', ?string $especialidad = 'Motor y lubricación'): Empleado
    {
        return Empleado::where('cedula', $cedula)->first()
            ?? EmpleadoFactory::new()->create(['nombres' => $nombres, 'apellidos' => $apellidos, 'cedula' => $cedula, 'especialidad' => $especialidad]);
    }

    /** @return list<Empleado> los tres técnicos de prueba (Carlos, Luis y Jorge). */
    protected function tecnicos(): array
    {
        return [
            $this->tecnico(),
            $this->tecnico('1711112225', 'Luis', 'Pilataxi Tipán', 'Frenos y suspensión'),
            $this->tecnico('1804567897', 'Jorge', 'Chicaiza Toapanta', 'Electricidad automotriz'),
        ];
    }

    private function usuarioAdministrador(string $cedula, string $nombres, string $apellidos, ?string $email, ?string $telefono): User
    {
        if ($user = User::where('cedula', $cedula)->first()) {
            return $user;
        }

        $user = User::factory()->create([
            'name' => $nombres.' '.$apellidos, 'cedula' => $cedula, 'email' => $email,
            'password' => $cedula, 'email_verified_at' => $email ? now() : null,
        ]);
        $user->assignRole(Permisos::ADMINISTRADOR);
        EmpleadoFactory::new()->administrador()->create([
            'user_id' => $user->id, 'nombres' => $nombres, 'apellidos' => $apellidos, 'cedula' => $cedula, 'telefono' => $telefono,
        ]);

        return $user->fresh();
    }
}
