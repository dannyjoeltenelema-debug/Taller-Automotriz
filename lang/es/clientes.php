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
    'acciones' => ['ver' => 'Ver', 'editar' => 'Editar', 'vehiculo' => '+ Vehículo', 'eliminar' => 'Eliminar'],
    'ver' => [
        'titulo' => 'Cliente',
        'datos' => 'Datos del cliente',
        'documento' => 'Documento',
        'telefono' => 'Teléfono',
        'correo' => 'Correo',
        'direccion' => 'Dirección',
        'vehiculos' => 'Vehículos',
        'sin_vehiculos' => 'Sin vehículos registrados.',
        'ultimas_ordenes' => 'Últimas órdenes de trabajo',
        'sin_ordenes' => 'Sin órdenes de trabajo.',
        'codigo' => 'OT', 'fecha' => 'Fecha', 'estado' => 'Estado', 'total' => 'Total',
    ],
    'eliminar' => [
        'titulo' => 'Eliminar cliente',
        'confirmar' => 'Se eliminará definitivamente a :nombre (:documento).',
        'vehiculos' => '{0} No tiene vehículos registrados.|{1} También se eliminará su vehículo, con sus fotos.|[2,*] También se eliminarán sus :count vehículos, con sus fotos.',
        'irreversible' => 'Esta acción no se puede deshacer.',
        'bloqueo_ordenes' => '{1} No se puede eliminar: el cliente tiene 1 orden de trabajo. Se conserva por el historial.|[2,*] No se puede eliminar: el cliente tiene :count órdenes de trabajo. Se conserva por el historial.',
        'bloqueo_citas' => '{1} No se puede eliminar: el cliente tiene 1 cita. Se conserva por el historial.|[2,*] No se puede eliminar: el cliente tiene :count citas. Se conserva por el historial.',
        'hecho' => 'Cliente «:nombre» eliminado.',
    ],
];
