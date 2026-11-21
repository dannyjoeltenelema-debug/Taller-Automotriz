<?php

use App\Http\Middleware\BloquearUsuarioInhabilitado;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Env;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

/*
 | El .env se lee solo desde $_SERVER/$_ENV (propios de cada petición), nunca con putenv()/getenv().
 | Apache de Laragon corre PHP como módulo con hilos (mod_php ZTS): el entorno del proceso es compartido
 | entre peticiones concurrentes y PHP lo restaura al terminar cada una. Con putenv, una petición podía
 | quedarse sin APP_KEY/APP_DEBUG/DB_*: el endpoint de Livewire (livewire-<hash de APP_KEY>/update)
 | cambiaba de hash y la acción respondía 404 (o 500 "No application encryption key").
 | Ver docs/ARQUITECTURA.md §8.8 y tests/Feature/EntornoConcurrenteTest.php.
 */
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Alias de Spatie Permission (estilo Laravel 11+)
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        // Un usuario bloqueado desde Sistema > Usuarios pierde la sesión en su siguiente petición.
        $middleware->web(append: [BloquearUsuarioInhabilitado::class]);

        // Usuarios ya autenticados que visitan /login van al panel.
        $middleware->redirectUsersTo(fn () => route('ordenes.index'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
