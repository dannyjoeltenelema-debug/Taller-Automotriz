<?php

// Agenda de citas (selector de fecha y franja del panel y del portal). Reglas en config/taller.php → citas.
return [
    'fecha' => 'Fecha',
    'franja' => 'Franja horaria',
    'elija_fecha' => 'Elija una fecha en el calendario.',
    'elija_franja' => 'Elija una franja horaria.',
    'sin_fecha' => 'Elija un día disponible',
    'mes_anterior' => 'Mes anterior',
    'mes_siguiente' => 'Mes siguiente',
    'cargando' => 'Cargando disponibilidad…',
    'cupos' => ':n cupos',
    'cupo' => '1 cupo',
    'lleno' => 'Lleno',
    'pasada' => 'No disponible',
    'sede' => 'Sede',
    'leyenda' => 'Atendemos con cita los :dias, de :desde a :hasta.',

    // Validación en el servidor
    'error' => [
        'fecha_invalida' => 'Elija una fecha válida en el calendario.',
        'dia_no_permitido' => 'Solo se agendan citas los :dias.',
        'fecha_pasada' => 'Esa fecha ya pasó. Elija otra.',
        'fuera_anticipacion' => 'Solo se pueden agendar citas hasta :dias días adelante.',
        'franja_invalida' => 'Elija una franja horaria de la lista.',
        'franja_pasada' => 'Esa franja ya empezó. Elija otra.',
        'franja_llena' => 'Esa franja se acaba de llenar. Elija otra.',
    ],

    // Calendario (semana de lunes a domingo, ISO-8601)
    'dias_cortos' => [1 => 'LU', 2 => 'MA', 3 => 'MI', 4 => 'JU', 5 => 'VI', 6 => 'SA', 7 => 'DO'],
    'dias_largos' => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'],
    'dias_plural' => [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábados', 7 => 'domingos'],
    'meses' => [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'],
    // "Sábado 28 de noviembre de 2026"
    'fecha_larga' => ':dia :numero de :mes de :anio',
];
