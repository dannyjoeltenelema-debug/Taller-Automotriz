<?php

// Textos de la pantalla Nueva / editar orden de trabajo (Ordenes\Formulario).
return [

    'secciones' => [
        'cliente' => ['titulo' => 'Cliente y vehículo', 'ayuda' => 'Busque por cédula/RUC, nombre o placa, o registre un cliente y su vehículo.'],
        'recepcion' => ['titulo' => 'Recepción', 'ayuda' => 'Kilometraje, estado del vehículo y lo que pide el cliente.'],
        'presupuesto' => ['titulo' => 'Presupuesto', 'ayuda' => 'Servicios del taller con un clic o ítems libres para trabajos puntuales.'],
        'descuento' => ['titulo' => 'Descuento', 'titulo_empresa' => 'Descuento — :empresa', 'ayuda' => 'Solo para clientes de una empresa colaboradora.'],
        'resumen' => ['titulo' => 'Resumen', 'ayuda' => 'Técnico asignado, cobro y totales de la orden.'],
        'historial' => ['titulo' => 'Historial de estados'],
    ],

    'campos' => [
        'tecnico' => 'Técnico asignado',
        'sin_asignar' => '— Sin asignar —',
        // Solo para un usuario sin empleado vinculado (p. ej. superadmin): a nombre de qué asesor queda la OT.
        'asesor' => 'Registrar a nombre de',
        'seleccione' => '— Seleccione —',
        'kilometraje' => 'Kilometraje de ingreso (km)',
        'kilometraje_placeholder' => 'Ej. 85400',
        'ultimo_km' => 'Último registrado: :km km',
        'proximo_km' => 'Próximo km recomendado',
        'proximo_ayuda' => 'km + :intervalo (editable)',
        'recalcular' => 'Recalcular (km + intervalo)',
        'sede' => 'Sede',
        'sede_texto' => 'Sede: :nombre',
    ],

    // Formas de cobro (valores en OrdenTrabajo::FORMAS_COBRO). 'tarjeta' solo para mostrar OT antiguas.
    'formas_cobro' => [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia',
        'tarjeta' => 'Tarjeta',
    ],
    'forma_anterior' => ':forma (ya no se ofrece)',

    'cobro' => [
        'estado' => 'Estado de cobro',
        'forma' => 'Forma de cobro',
        'estados' => ['pendiente' => 'Pendiente', 'pagado' => 'Pagado'],
        'forma_requerida' => 'Seleccione la forma de cobro.',
        'forma_prohibida' => 'Una orden con cobro pendiente no lleva forma de cobro.',
        'forma_invalida' => 'La forma de cobro debe ser Efectivo o Transferencia.',
    ],

    'resumen' => [
        'asignacion' => 'Asignación y cobro',
        'totales' => 'Totales',
        'subtotal' => 'Subtotal',
        'descuento' => 'Descuento',
        'iva' => 'IVA :porcentaje%',
        'incluir_iva' => 'Incluir IVA (:porcentaje%)',
        'sin_iva' => 'Sin IVA',
        'total' => 'Total',
        'falta' => 'Falta: :campos',
        // Nombres cortos de lo que falta (línea "Falta: …" bajo el total).
        'faltantes' => ['cliente' => 'cliente', 'vehiculo' => 'vehículo', 'kilometraje' => 'kilometraje', 'asesor' => 'asesor', 'forma_cobro' => 'forma de cobro'],
    ],

    'descuento' => [
        'tipos' => ['ninguno' => 'Ninguno', 'rol' => 'ROL', 'porcentaje' => '%'],
        'rol_ayuda' => 'Trabaja en la empresa: no descuenta nada, solo queda registrado.',
        'porcentaje' => 'Porcentaje de descuento',
        'porcentaje_ayuda' => 'Sobre el subtotal, antes de IVA.',
        'atributo' => 'porcentaje de descuento',
        'linea_rol' => 'Descuento ROL',
        'linea_porcentaje' => 'Descuento :porcentaje%',
    ],

    'acciones' => [
        'cancelar' => 'Cancelar',
        'guardar' => 'Guardar orden de trabajo',
        'guardando' => 'Guardando…',
        'sin_guardar' => 'Cambios sin guardar',
        'imprimir' => 'Imprimir OT (PDF)',
        'facturar' => 'Facturar',
        'ver_editar' => 'Ver / Editar',
        'facturacion_proximamente' => 'La facturación estará disponible próximamente.',
    ],

    'recepcion' => [
        'observaciones' => 'Observaciones generales / Motivo de ingreso',
        'observaciones_placeholder' => 'Síntomas que reporta el cliente, golpes o rayones previos, objetos de valor en la cabina, pedidos especiales…',
        'checklist' => 'Checklist de recepción',
        'checklist_ayuda' => 'Clic en un ítem para marcarlo y anotarlo en Observaciones.',
        'nuevo_etiqueta' => 'Agregar ítem',
        'nuevo_placeholder' => 'Ej. Llanta de emergencia',
        'agregar' => 'Agregar',
        'nota' => 'Nota',
        'sin_items' => 'Aún no hay ítems: agregue el primero abajo.',
        'atributo_item' => 'ítem de checklist',
        'error_vacio' => 'Escriba el ítem.',
        'error_html' => 'El ítem de checklist no puede contener los caracteres < ni >.',
        'error_largo' => 'El ítem de checklist admite hasta :max caracteres.',
        'error_total' => 'El checklist admite hasta :max ítems.',
        'quitar_item' => 'Eliminar «:nombre» del catálogo',
        'item_eliminado' => 'Ítem eliminado.',
    ],

    'presupuesto' => [
        'servicios' => 'Servicios',
        'servicios_ayuda' => 'Clic para agregar; si ya está, suma 1 a la cantidad.',
        'sin_precio' => 'Sin precio',
        'agregar_libre' => '+ Agregar ítem libre',
        'libre_incompleto' => 'Complete la descripción y el precio del ítem anterior',
        'edicion_ayuda' => 'Descripción, cantidad y precio unitario se editan en la tabla.',
        'descripcion' => 'Descripción',
        'descripcion_placeholder' => 'Trabajo o diagnóstico puntual',
        'tipo' => 'Tipo',
        'cantidad' => 'Cant.',
        'precio_unitario' => 'P. unit.',
        'subtotal' => 'Subtotal',
        'quitar' => 'Quitar línea',
        'vacio' => 'Agregue servicios o ítems libres.',
        'tipos' => ['servicio_fijo' => 'Servicio fijo', 'libre' => 'Ítem libre', 'producto' => 'Producto'],
        'agregado' => 'Agregado',
        'servicio_no_disponible' => 'Ese servicio ya no está disponible en el catálogo. Quite la línea o elija otro.',
        'cantidad_mayor_cero' => 'La cantidad debe ser mayor que 0.',
        'precio_no_negativo' => 'El precio unitario no puede ser negativo.',
        'descripcion_requerida' => 'Ingrese la descripción',
        'descripcion_corta' => 'Ingrese la descripción (mínimo 3 caracteres)',
        'cantidad_entera' => 'La cantidad debe ser un número entero mayor o igual a 1.',
        'precio_mayor_cero' => 'Ingrese un precio mayor a 0',
        'precio_decimales' => 'El precio admite hasta 2 decimales.',
        'max_lineas' => 'La orden admite hasta :max líneas.',
        'quitar_servicio' => 'Eliminar «:nombre» del catálogo',
        'servicio_eliminado' => 'Servicio eliminado.',
    ],

    'deshacer' => 'Deshacer',

];
