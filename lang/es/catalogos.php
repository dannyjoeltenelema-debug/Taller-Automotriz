<?php

// Textos de Catálogos (servicios y checklist de recepción).
return [
    'destacado' => 'Destacado',
    'destacados_nota' => 'Los servicios destacados se calculan automáticamente según su uso en las órdenes de los últimos :dias días (los :cantidad más usados).',
    'confirmar_eliminar_servicio' => '¿Eliminar «:nombre»? Es definitivo. Las órdenes que ya lo tienen conservan su descripción y precio.',
    'errores' => [
        'servicio_repetido' => 'Ya existe un servicio con ese nombre.',
        'checklist_repetido' => 'Ya existe un ítem con ese nombre.',
        'checklist_usado' => '«:nombre» ya se usó en órdenes: no se puede eliminar, solo desactivar.',
    ],
    'atributos' => [
        'servicio.nombre' => 'servicio', 'servicio.descripcion' => 'descripción', 'servicio.precio_referencial' => 'precio ref.',
    ],
];
