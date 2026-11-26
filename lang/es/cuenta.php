<?php

// Textos de Mi cuenta (Perfil y Contraseña).
return [
    'titulo' => 'Mi cuenta',
    'subtitulo' => 'Sus datos y su contraseña de acceso al panel',
    'pestanas' => ['perfil' => 'Perfil', 'contrasena' => 'Contraseña'],
    'perfil' => [
        'nombre' => 'Nombre',
        'cedula' => 'Cédula',
        'cedula_ayuda' => 'Es su usuario de acceso',
        'correo' => 'Correo (opcional)',
        'guardado' => 'Perfil actualizado.',
    ],
    'contrasena' => [
        'actual' => 'Contraseña actual',
        'nueva' => 'Nueva contraseña',
        'nueva_ayuda' => 'Mínimo 8 caracteres',
        'confirmar' => 'Confirmar nueva contraseña',
        'boton' => 'Actualizar contraseña',
        'actualizando' => 'Actualizando…',
        'actualizada' => 'Contraseña actualizada. Se cerraron sus otras sesiones abiertas.',
        'aviso_cedula' => 'Su contraseña inicial es su cédula. Le recomendamos cambiarla.',
    ],
    'errores' => [
        'nombre_letras' => 'El nombre solo puede tener letras y espacios.',
        'confirmacion' => 'La confirmación no coincide con la nueva contraseña.',
    ],
];
