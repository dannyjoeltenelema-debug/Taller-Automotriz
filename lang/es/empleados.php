<?php

// Textos de Empleados (datos + acceso al sistema).
return [
    'roles' => ['superadmin' => 'Superadmin', 'administrador' => 'Administrador', 'asesor' => 'Asesor'],
    'sin_acceso' => 'Sin acceso',
    'guardado' => 'Empleado guardado.',
    'activado' => ':nombre quedó activo.',
    'desactivado' => ':nombre quedó inactivo. Si tenía acceso, ya no puede iniciar sesión y sus sesiones se cerraron.',
    'confirmar_desactivar' => '¿Desactivar a :nombre? Si tiene acceso al sistema, no podrá iniciar sesión y se cerrarán sus sesiones.',
    'acceso' => [
        'titulo' => 'Acceso al sistema',
        'usuario' => 'Usuario (cédula)',
        'rol' => 'Rol',
        'correo' => 'Correo (opcional, recuperar contraseña)',
        'contrasena' => 'Contraseña',
        'contrasena_editar' => 'Nueva contraseña (vacío = no cambia)',
        'confirmacion' => 'Confirmar contraseña',
        'tecnico' => 'Los técnicos se registran sin usuario: no inician sesión.',
    ],
    'errores' => [
        'letras' => ':campo solo pueden tener letras y espacios.',
        'telefono' => 'El teléfono debe tener solo dígitos (7 a 10).',
        'cedula_repetida' => 'Ya existe un empleado o usuario con esa cédula.',
        'confirmacion' => 'La confirmación no coincide con la contraseña.',
        'a_si_mismo' => 'No puede desactivarse ni quitarse el rol a sí mismo.',
        'ultimo_superadmin' => 'Debe quedar al menos un superadmin activo.',
    ],
    'atributos' => [
        'form.nombres' => 'nombres', 'form.apellidos' => 'apellidos', 'form.cedula' => 'cédula', 'form.telefono' => 'teléfono',
        'form.cargo' => 'cargo', 'form.sede_id' => 'sede', 'form.especialidad' => 'especialidad',
        'acceso.rol' => 'rol', 'acceso.email' => 'correo', 'acceso.password' => 'contraseña',
    ],
];
