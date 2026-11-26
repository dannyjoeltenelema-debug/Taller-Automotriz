<?php

// Textos de Empleados (datos + acceso al sistema, que sale del cargo).
return [
    'roles' => ['superadmin' => 'Superadmin', 'administrador' => 'Administrador'],
    'sin_acceso' => 'Sin acceso',
    'guardado' => 'Empleado guardado.',
    'restablecida' => 'La contraseña de :nombre volvió a ser su cédula. Sus sesiones abiertas se cerraron.',
    'confirmar_restablecer' => 'La contraseña de :nombre volverá a ser su cédula y se cerrarán sus sesiones abiertas. ¿Continuar?',
    'confirmar_eliminar' => [
        'sin_historial' => 'Se eliminará definitivamente a :nombre y, si tiene acceso, su usuario. No figura en ninguna orden de trabajo.',
        'con_historial' => ':nombre figura en órdenes de trabajo, así que no se borra: se quitará su acceso al sistema (usuario y sesiones) y dejará de aparecer en esta tabla y en los selectores. Las órdenes antiguas seguirán mostrando su nombre.',
    ],
    'eliminado' => [
        'borrado' => ':nombre se eliminó.',
        'oculto' => ':nombre ya no tiene acceso y quedó oculto. Las órdenes antiguas conservan su nombre.',
    ],
    'acciones' => [
        'restablecer' => 'Restablecer contraseña',
    ],
    'acceso' => [
        'informativo' => 'Ingresará con su cédula. La contraseña inicial es la misma cédula; puede cambiarla en Perfil y contraseña.',
    ],
    'errores' => [
        'letras' => ':campo solo pueden tener letras y espacios.',
        'telefono' => 'El teléfono debe tener 10 dígitos y empezar con 09.',
        'cedula_repetida' => 'Ya existe un empleado o usuario con esa cédula.',
        'a_si_mismo' => 'No puede cambiarse el cargo a sí mismo.',
        'eliminarse' => 'No puede eliminarse a sí mismo.',
        'restablecer_propia' => 'Su propia contraseña se cambia en Mi cuenta.',
        'sin_usuario' => 'Este empleado no tiene acceso al sistema.',
    ],
    'atributos' => [
        'form.nombres' => 'nombres', 'form.apellidos' => 'apellidos', 'form.cedula' => 'cédula', 'form.telefono' => 'teléfono',
        'form.cargo' => 'cargo', 'form.sede_id' => 'sede',
    ],
];
