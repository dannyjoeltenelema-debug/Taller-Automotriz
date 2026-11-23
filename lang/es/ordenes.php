<?php

// Textos de la pantalla Nueva / editar orden de trabajo (Ordenes\Formulario).
return [

    'secciones' => [
        'cliente' => ['titulo' => 'Cliente y vehículo', 'ayuda' => 'Busque por cédula/RUC, nombre o placa, o registre un cliente y su vehículo.'],
        'ingreso' => ['titulo' => 'Ingreso', 'ayuda' => 'Sede y momento en que el vehículo entra al taller.'],
        'recepcion' => ['titulo' => 'Recepción', 'ayuda' => 'Kilometraje, combustible, estado del vehículo y lo que pide el cliente.'],
        'diagnostico' => ['titulo' => 'Diagnóstico y presupuesto', 'ayuda' => 'Servicios fijos del taller con un clic o ítems libres para trabajos puntuales.'],
        'tecnico' => ['titulo' => 'Técnico y estado', 'ayuda' => 'Quién trabaja el vehículo, quién lo recibe y en qué estado está la orden.'],
        'resumen' => ['titulo' => 'Resumen'],
        'cobro' => ['titulo' => 'Cobro'],
        'historial' => ['titulo' => 'Historial de estados'],
    ],

    'campos' => [
        'tecnico' => 'Técnico asignado',
        'sin_asignar' => '— Sin asignar —',
        'asesor' => 'Asesor',
        'seleccione' => '— Seleccione —',
        'estado' => 'Estado de la orden',
        'kilometraje' => 'Kilometraje de ingreso (km)',
        'kilometraje_placeholder' => 'Ej. 85400',
        'ultimo_km' => 'Último registrado: :km km',
        'proximo_km' => 'Próximo km recomendado',
        'proximo_ayuda' => 'km + :intervalo (editable)',
        'recalcular' => 'Recalcular (km + intervalo)',
        'combustible' => 'Nivel de combustible al ingreso',
        'diagnostico' => 'Diagnóstico',
        'diagnostico_placeholder' => 'Hallazgos del técnico y trabajo recomendado.',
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
        'forma_requerida' => 'Elija la forma de cobro (Efectivo o Transferencia) cuando la orden está pagada.',
        'forma_invalida' => 'La forma de cobro debe ser Efectivo o Transferencia.',
    ],

    'resumen' => [
        'subtotal' => 'Subtotal',
        'descuento' => 'Descuento',
        'iva' => 'IVA :porcentaje%',
        'incluir_iva' => 'Incluir IVA (:porcentaje%)',
        'sin_iva' => 'Sin IVA',
        'total' => 'Total',
        'falta' => 'Falta: :campos',
    ],

    'progreso' => [
        'titulo' => 'Progreso',
        'ir' => 'Ir a la sección',
        'estados' => ['pendiente' => 'Pendiente', 'completo' => 'Completo', 'error' => 'Con error'],
        'pasos' => [
            'cliente' => 'Vehículo y cliente',
            'recepcion' => 'Recepción',
            'diagnostico' => 'Diagnóstico',
            'tecnico' => 'Técnico y estado',
            'cobro' => 'Cobro',
        ],
        'sin_vehiculo' => 'Sin vehículo',
        'sin_km' => 'Sin kilometraje',
        'revisados' => ':n de :total ítems revisados',
        'lineas' => '{0} Sin líneas|{1} 1 línea|[2,*] :n líneas',
        'sin_tecnico' => 'Sin técnico',
        'sin_forma' => 'sin forma de cobro',
        // Nombres cortos de lo que falta (línea "Falta: …" bajo el total).
        'faltantes' => [
            'cliente' => 'cliente',
            'vehiculo' => 'vehículo',
            'kilometraje' => 'kilometraje',
            'asesor' => 'asesor',
            'forma_cobro' => 'forma de cobro',
        ],
    ],

    'acciones' => [
        'cancelar' => 'Cancelar',
        'guardar' => 'Guardar orden de trabajo',
        'guardando' => 'Guardando…',
        'sin_guardar' => 'Cambios sin guardar',
        'imprimir' => 'Imprimir OT (PDF)',
    ],

    'recepcion' => [
        'observaciones' => 'Observaciones generales / Motivo de ingreso',
        'observaciones_placeholder' => 'Síntomas que reporta el cliente, golpes o rayones previos, objetos de valor en la cabina, pedidos especiales…',
        'checklist' => 'Checklist de recepción',
        'checklist_ayuda' => 'Clic en un ítem para marcarlo y anotarlo en Observaciones.',
        'agregar_item' => '+ Agregar ítem de checklist',
        'nuevo_placeholder' => 'Nuevo ítem (Enter agrega, Esc cancela)',
        'agregar' => 'Agregar',
        'cancelar' => 'Cancelar',
        'quitar_item' => 'Quitar ítem',
        'nota' => 'Nota',
        'propio' => 'De esta orden',
        'sin_items' => 'No hay ítems de checklist activos (ver Catálogos).',
        'atributo_item' => 'ítem de checklist',
        'error_vacio' => 'Escriba el ítem.',
        'error_html' => 'El ítem de checklist no puede contener los caracteres < ni >.',
        'error_largo' => 'El ítem de checklist admite hasta :max caracteres.',
        'error_max' => 'Se pueden agregar hasta :max ítems propios por orden.',
        'error_total' => 'El checklist admite hasta :max ítems.',
        'error_repetido' => 'Ese ítem ya está en la lista.',
    ],

    'presupuesto' => [
        'servicios_fijos' => 'Servicios fijos del taller',
        'servicios_ayuda' => 'Clic para agregar; si ya está, suma 1 a la cantidad.',
        'filtrar' => 'Filtrar servicios…',
        'sin_coincidencias' => 'Ningún servicio coincide con el filtro.',
        'agregar_libre' => '+ Agregar ítem libre',
        'edicion_ayuda' => 'Descripción, cantidad y precio unitario se editan en la tabla.',
        'descripcion' => 'Descripción',
        'descripcion_placeholder' => 'Trabajo o diagnóstico puntual',
        'tipo' => 'Tipo',
        'cantidad' => 'Cant.',
        'precio_unitario' => 'P. unit.',
        'subtotal' => 'Subtotal',
        'quitar' => 'Quitar línea',
        'vacio' => 'Agregue servicios fijos o ítems libres.',
        'tipos' => ['servicio_fijo' => 'Servicio fijo', 'libre' => 'Ítem libre', 'producto' => 'Producto'],
        'agregado' => 'Agregado',
        'servicio_no_disponible' => 'Ese servicio ya no está disponible en el catálogo. Quite la línea o elija otro.',
        'cantidad_mayor_cero' => 'La cantidad debe ser mayor que 0.',
        'precio_no_negativo' => 'El precio unitario no puede ser negativo.',
        'descripcion_requerida' => 'Escriba la descripción del ítem.',
        'max_lineas' => 'La orden admite hasta :max líneas.',
    ],

];
