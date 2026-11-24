<?php

// Textos de vehículos (ficha, formulario, registro rápido, fotos y etiqueta QR).
return [
    'combustibles' => [
        'gasolina' => 'Gasolina',
        'diesel' => 'Diésel',
        'hibrido' => 'Híbrido',
        'electrico' => 'Eléctrico',
    ],
    'atributos' => [
        'placa' => 'placa', 'marca' => 'marca', 'modelo' => 'modelo', 'anio' => 'año', 'color' => 'color', 'tipo_combustible' => 'tipo de combustible',
    ],
    'errores' => [
        'placa_repetida' => 'Ya existe un vehículo registrado con esa placa.',
        'marca' => 'La marca solo puede tener letras, números, espacios y los signos . & -',
        'color' => 'El color solo puede tener letras y espacios.',
        'anio' => 'El año debe tener 4 dígitos, entre :min y :max.',
    ],
    'marca' => [
        'agregar' => '+ Agregar marca',
        'agregar_texto' => '+ Agregar marca «:texto»',
        'placeholder' => 'Escriba para buscar',
    ],
    'fotos' => [
        'titulo' => 'Fotos',
        'ayuda' => 'Hasta :max fotos. También puede pegarlas con Ctrl + V o arrastrarlas aquí.',
        'agregar' => 'Tomar / subir foto',
        'quitar' => 'Quitar foto',
        'eliminar' => 'Eliminar foto',
        'confirmar_eliminar' => '¿Eliminar esta foto? No se puede deshacer.',
        'eliminada' => 'Foto eliminada.',
        'sin_fotos' => 'Sin fotos.',
        'lleno' => 'El vehículo admite hasta :max fotos.',
        'error_subida' => 'No se pudo subir',
        'no_imagen' => 'Solo se admiten imágenes (JPG, PNG o WebP).',
        'invalida' => 'Una de las fotos no es una imagen válida (JPG, PNG o WebP).',
        'grande' => 'Cada foto puede pesar hasta :mb MB.',
        'anterior' => 'Anterior',
        'siguiente' => 'Siguiente',
        'ver' => 'Ver foto',
    ],
    'etiqueta' => [
        'boton' => 'Etiqueta QR',
        'boton_ot' => 'Vista previa / Imprimir etiqueta QR',
        'titulo' => 'Etiqueta QR',
        'imprimir' => 'Imprimir',
        'seleccione' => 'Seleccione un vehículo',
    ],
];
