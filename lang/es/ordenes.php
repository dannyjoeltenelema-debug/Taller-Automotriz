<?php

// Textos de la pantalla Nueva / editar orden de trabajo (Ordenes\Formulario).
return [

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
