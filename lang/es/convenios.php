<?php

// Textos del convenio (empresa colaboradora) de un cliente. Los usa <x-selector-convenio>.
return [
    'etiqueta' => 'Empresa colaboradora / Descuento',
    'no_aplica' => 'No aplica',
    'opcion' => ':nombre — :porcentaje %',
    'actual' => 'Convenio actual',
    'editar_cliente' => 'Editar cliente',
    'solo_lectura' => 'El registro rápido no cambia el convenio de un cliente ya registrado.',
    // Nombre único (normalizado: sin importar mayúsculas, tildes ni espacios; incluye eliminadas).
    'nombre_duplicado' => 'Ya existe una empresa colaboradora con ese nombre.',
    'nombre_eliminado' => 'Ya existe una empresa con ese nombre que fue eliminada. Pide al superadmin que la restaure en Sistema > Registros eliminados.',
    'cliente_existente' => 'Ya existe un cliente con este documento: :nombre. El vehículo se registrará a su nombre y sus datos no se modifican.',
];
