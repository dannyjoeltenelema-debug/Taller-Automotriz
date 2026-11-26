<?php

namespace Database\Seeders;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\EmpresaColaboradora;
use App\Models\User;
use App\Support\Catalogos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OrganizacionSeeder extends Seeder
{
    /** Única empresa colaboradora con la que arranca el taller. */
    private const EMPRESA_COLABORADORA = 'Avianca';

    public function run(): void
    {
        $empresa = Empresa::create([
            'razon_social' => 'Mecánica Automotriz Andina S.A.',
            'ruc' => '1791357924001',
            'iva_porcentaje' => 15,
            'telefono' => '0998765432',
            'email' => 'contacto@mecanicaandina.ec',
            'direccion' => 'Av. 10 de Agosto N45-120 y Río Palora, Quito',
        ]);

        $matriz = $empresa->sedes()->create([
            'nombre' => 'Matriz', 'codigo' => 'MTZ', 'direccion' => 'Av. 10 de Agosto N45-120 y Río Palora, Quito',
            'telefono' => '022456789', 'horario' => 'Lun–Vie 08:00–17:00, Sáb 08:00–13:00', 'es_principal' => true,
        ]);

        // Login por cédula. Todo usuario tiene su empleado y el rol sale del cargo (Empleado::ROL_POR_CARGO).
        // Contraseña inicial = cédula (igual que al crear un empleado desde la pantalla): cada uno la cambia en Mi cuenta.
        foreach ([
            ['Super', 'Administrador Uno', '1729057412', Empleado::SUPERADMIN, null, null],
            ['Super', 'Administrador Dos', '1721708608', Empleado::SUPERADMIN, null, null],
            ['María Fernanda', 'López Cevallos', '1710000009', Empleado::ADMINISTRADOR, '0992223344', 'admin@taller.ec'],
            ['Diego', 'Salazar Mena', '1712345675', Empleado::ADMINISTRADOR, '0991112233', null],
        ] as [$nombres, $apellidos, $cedula, $cargo, $telefono, $email]) {
            $rol = Empleado::rolDeCargo($cargo);
            $user = User::create([
                'name' => $nombres.' '.$apellidos, 'cedula' => $cedula, 'email' => $email,
                'password' => Hash::make($cedula), 'email_verified_at' => $email ? now() : null,
            ]);
            $user->assignRole($rol);
            Empleado::create([
                'sede_id' => $matriz->id, 'user_id' => $user->id, 'nombres' => $nombres, 'apellidos' => $apellidos,
                'cedula' => $cedula, 'telefono' => $telefono, 'cargo' => $cargo,
            ]);
        }

        // Técnicos SIN usuario
        foreach ([
            ['Carlos', 'Guamán Quishpe', '1723456784', 'Motor y lubricación'],
            ['Luis', 'Pilataxi Tipán', '1711112225', 'Frenos y suspensión'],
            ['Jorge', 'Chicaiza Toapanta', '1804567897', 'Electricidad automotriz'],
        ] as [$nombres, $apellidos, $cedula, $especialidad]) {
            Empleado::create([
                'sede_id' => $matriz->id, 'nombres' => $nombres, 'apellidos' => $apellidos, 'cedula' => $cedula,
                'telefono' => '09'.substr($cedula, 2, 8), 'cargo' => 'tecnico', 'especialidad' => $especialidad,
            ]);
        }

        $this->dejarSoloAvianca();
    }

    /**
     * La migración 2026_11_24_000001 inserta 13 empresas; el taller arranca solo con Avianca. Las demás se borran de
     * verdad (no soft delete) si nadie las usa: así una BD recién sembrada no las muestra ni en "Registros eliminados".
     */
    private function dejarSoloAvianca(): void
    {
        EmpresaColaboradora::withTrashed()->where('nombre', '!=', self::EMPRESA_COLABORADORA)->doesntHave('clientes')->forceDelete();
        EmpresaColaboradora::firstOrCreate(['nombre' => self::EMPRESA_COLABORADORA]);
        Catalogos::olvidar(); // el borrado masivo no dispara eventos de modelo
    }
}
