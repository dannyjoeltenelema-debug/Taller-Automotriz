<?php

// Solo se sobrescribe lo necesario; el resto se fusiona con la config por defecto de Livewire.
return [
    // Livewire 4 usa 'layouts::app' por defecto; el starter kit tiene su layout en components/layouts/app.
    'component_layout' => 'components.layouts.app',

    // Archivos temporales (fotos de vehículos): disco privado y solo imágenes. El navegador ya las envía comprimidas;
    // App\Services\FotosVehiculo las recodifica al guardar.
    'temporary_file_upload' => [
        'disk' => 'local',
        // Fotos de vehículos (cada pantalla vuelve a validar las suyas) y logo del taller (también ICO).
        'rules' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,ico', 'max:'.(int) env('TALLER_FOTOS_MAX_KB', 5120)],
        'directory' => null,
        'middleware' => ['auth', 'throttle:120,1'],
        'preview_mimes' => [],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

    // Barra de progreso de wire:navigate en amarillo corporativo (mismo valor que --color-amarillo-500 del @theme:
    // Livewire la pinta con estilo en línea y no lee variables CSS).
    'navigate' => [
        'show_progress_bar' => true,
        'progress_bar_color' => '#F4B400',
    ],
];
