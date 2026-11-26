<?php

// Textos de la empresa colaboradora de un cliente. Los usa <x-selector-convenio>.
return [
    'etiqueta' => 'Empresa colaboradora',
    'no_aplica' => 'No aplica',
    'editar_cliente' => 'Editar cliente',
    'solo_lectura' => 'El registro rápido no cambia la empresa de un cliente ya registrado.',
    // Nombre único (normalizado: sin importar mayúsculas, tildes ni espacios; incluye eliminadas).
    'nombre_duplicado' => 'Ya existe una empresa colaboradora con ese nombre.',
    'nombre_eliminado' => 'Ya existe una empresa con ese nombre que fue eliminada. Pide al superadmin que la restaure en Sistema > Registros eliminados.',
    'cliente_existente' => 'Ya existe un cliente con este documento: :nombre. El vehículo se registrará a su nombre y sus datos no se modifican.',
    'con_clientes' => '{1} No se puede eliminar «:nombre»: tiene 1 cliente asociado. Cámbielo primero a «No aplica» o a otra empresa.|[2,*] No se puede eliminar «:nombre»: tiene :count clientes asociados. Cámbielos primero a «No aplica» o a otra empresa.',
    'agregar' => [
        'boton' => 'Agregar',
        'titulo' => 'Agregar clientes a :empresa',
        'buscar' => 'Buscar por cédula/RUC, nombre o placa',
        'escriba' => 'Escriba para buscar clientes que no pertenecen a esta empresa.',
        'sin_resultados' => 'Ningún cliente coincide (o ya pertenecen a esta empresa).',
        'de_otra' => 'Hoy en :empresa',
        'lista' => 'Clientes de :empresa',
        'lista_vacia' => 'Esta empresa aún no tiene clientes.',
        'mostrando' => 'Se muestran :n de :total.',
        'quitar' => 'Quitar',
        'agregado' => ':cliente quedó en :empresa.',
        'quitado' => ':cliente quedó en «No aplica».',
        'cerrar' => 'Cerrar',
    ],
];
