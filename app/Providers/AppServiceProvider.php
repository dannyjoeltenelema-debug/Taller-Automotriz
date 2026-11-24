<?php

namespace App\Providers;

use App\Listeners\AuditarAcceso;
use App\Models\OrdenTrabajo;
use App\Models\Vehiculo;
use App\Observers\OrdenTrabajoObserver;
use App\Observers\VehiculoObserver;
use App\Support\Catalogos;
use App\Support\Permisos;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Memo de la caché de catálogos: una instancia por request/job (seguro en Octane y colas).
        $this->app->scoped(Catalogos::class);
    }

    public function boot(): void
    {
        // Fuera de producción, un lazy load (N+1) lanza excepción en vez de pasar desapercibido.
        Model::preventLazyLoading(! $this->app->isProduction());

        Vehiculo::observe(VehiculoObserver::class);
        OrdenTrabajo::observe(OrdenTrabajoObserver::class);

        // Auditoría de acceso (login, logout, login fallido).
        Event::listen(Login::class, [AuditarAcceso::class, 'login']);
        Event::listen(Logout::class, [AuditarAcceso::class, 'logout']);
        Event::listen(Failed::class, [AuditarAcceso::class, 'fallido']);

        // Las peticiones Livewire (acciones, carga diferida) re-aplican también el middleware de rol y permiso de la ruta original.
        Livewire::addPersistentMiddleware([RoleMiddleware::class, PermissionMiddleware::class]);

        // superadmin tiene acceso total a cualquier permiso/gate.
        Gate::before(fn ($user) => $user->hasRole(Permisos::SUPERADMIN) ? true : null);
    }
}
