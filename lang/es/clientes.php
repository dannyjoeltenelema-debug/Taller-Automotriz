<?php

// Textos de clientes (pantalla Clientes y registro rápido de la OT).
return [
    'placeholders' => ['cedula' => '10 dígitos', 'ruc' => '13 dígitos, termina en 001', 'pasaporte' => 'Letras y números, hasta 15'],
    'atributos' => [
        'tipo_documento' => 'tipo de documento', 'numero_documento' => 'número de documento', 'nombres' => 'nombre',
        'telefono' => 'teléfono', 'email' => 'correo', 'direccion' => 'dirección', 'empresa_colaboradora_id' => 'empresa colaboradora',
    ],
    'errores' => [
        'cedula' => 'La cédula debe tener exactamente 10 dígitos.',
        'ruc' => 'El RUC debe tener exactamente 13 dígitos y terminar en 001.',
        'pasaporte' => 'El pasaporte admite solo letras y números, hasta 15 caracteres.',
        'documento_repetido' => 'Ya existe un cliente con ese documento.',
        'nombres' => 'El nombre solo puede tener letras y espacios.',
        'razon_social' => 'La razón social solo puede tener letras, números, espacios y los signos . & -',
        'telefono' => 'El teléfono debe tener 10 dígitos y empezar con 09.',
        'empresa' => 'La empresa colaboradora elegida no existe o fue eliminada.',
        'correo' => 'Ingrese un correo válido (ej. nombre@dominio.com).',
    ],
];
