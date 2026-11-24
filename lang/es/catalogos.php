<?php

// Textos de Catálogos (servicios y checklist de recepción).
return [
    'errores' => [
        'servicio_repetido' => 'Ya existe un servicio con ese nombre.',
        'destacados' => 'Ya hay :max servicios destacados. Quite uno antes de marcar otro.',
        'servicio_usado' => '«:nombre» ya se usó en órdenes: no se puede eliminar, solo desactivar.',
        'checklist_repetido' => 'Ya existe un ítem con ese nombre.',
        'checklist_usado' => '«:nombre» ya se usó en órdenes: no se puede eliminar, solo desactivar.',
    ],
    'atributos' => [
        'servicio.nombre' => 'nombre', 'servicio.descripcion' => 'descripción', 'servicio.categoria' => 'categoría',
        'servicio.precio_referencial' => 'precio', 'servicio.orden' => 'orden', 'servicio.destacado' => 'destacado',
    ],
];
