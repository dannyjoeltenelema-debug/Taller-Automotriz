<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

/*
 | Tareas programadas. El scheduler NO corre solo: necesita que el sistema ejecute cada minuto
 |   php artisan schedule:run
 | En Laragon (Windows): Programador de tareas → Crear tarea básica → "Diariamente", repetir cada 1 minuto,
 | acción: C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe con argumentos
 | "artisan schedule:run" e "Iniciar en" C:\laragon\www\Taller-Automotriz. En Linux: cron
 |   * * * * * cd /ruta && php artisan schedule:run >> /dev/null 2>&1
 | Ver docs/ARQUITECTURA.md §8.9.
 */
Schedule::command('errores:purgar')->dailyAt('03:15')->withoutOverlapping();
