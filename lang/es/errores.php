<?php

/*
| Textos de errores cara al usuario: toast de acciones de Livewire que fallan, páginas 403/404/500
| y avisos de "el registro ya no existe" (en lugar de un 404).
*/

return [
    'registro_inexistente' => 'Ese registro ya no existe (lo eliminaron o cambió). Actualice el listado.',
    'cliente_inexistente' => 'Ese cliente ya no existe. Búsquelo de nuevo.',
    'servicio_inexistente' => 'Ese servicio ya no está disponible (lo desactivaron en Catálogos).',
    'orden_inexistente' => 'Esta orden de trabajo ya no existe.',
    'vehiculo_inexistente' => 'Este vehículo ya no existe.',
    'sesiones_no_disponibles' => 'La gestión de sesiones no está disponible con el driver de sesión actual.',

    // Toast de una acción de Livewire que falló (resources/js/app.js).
    'accion_fallida' => 'No se pudo completar la acción.',
    'codigo' => 'Código :codigo.',
    'sesion_expirada' => 'Su sesión expiró. Vuelva a iniciar sesión.',
    'iniciar_sesion' => 'Iniciar sesión',
    'sin_conexion' => 'No hay conexión con el servidor. Revise la red e intente de nuevo.',
    'sin_permiso' => 'No tiene permiso para esta acción.',

    // Páginas de error (resources/views/errors/*).
    'paginas' => [
        403 => ['titulo' => 'Acceso no permitido', 'texto' => 'Su usuario no tiene permiso para ver esta página.'],
        404 => ['titulo' => 'Página no encontrada', 'texto' => 'La dirección no existe o el registro ya no está disponible.'],
        419 => ['titulo' => 'La sesión expiró', 'texto' => 'Por seguridad, vuelva a cargar la página o inicie sesión de nuevo.'],
        429 => ['titulo' => 'Demasiadas solicitudes', 'texto' => 'Espere un momento antes de intentarlo de nuevo.'],
        500 => ['titulo' => 'Error del sistema', 'texto' => 'Ocurrió un problema al procesar la solicitud. Ya quedó registrado.'],
        503 => ['titulo' => 'Sistema en mantenimiento', 'texto' => 'Vuelva a intentarlo en unos minutos.'],
    ],
    'referencia' => 'Código de referencia',
    'referencia_ayuda' => 'Si el problema continúa, envíe este código al administrador del sistema.',
    'volver_panel' => 'Volver al inicio',
    'volver_inicio' => 'Volver al inicio',
];
