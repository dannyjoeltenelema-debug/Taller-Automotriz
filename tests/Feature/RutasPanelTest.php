<?php

namespace Tests\Feature;

use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\FotosVehiculo;
use App\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as Ruta;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/**
 * Humo de rutas por rol: TODAS las GET del panel y del portal con datos sembrados. Ninguna responde 404 ni 500.
 * Lo que cada rol puede ver se escribe aquí a mano (no se deduce del middleware, eso lo hace HumoRutasTest).
 */
class RutasPanelTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    /** Módulo (segmento tras /panel) → roles que entran. */
    private const ACCESO = [
        'ordenes' => Permisos::ROLES,
        'citas' => Permisos::ROLES,
        'clientes' => Permisos::ROLES,
        'vehiculos' => Permisos::ROLES,
        'empresas-colaboradoras' => [Permisos::SUPERADMIN, Permisos::ADMINISTRADOR],
        'empleados' => [Permisos::SUPERADMIN, Permisos::ADMINISTRADOR],
        'catalogos' => [Permisos::SUPERADMIN, Permisos::ADMINISTRADOR],
        'configuracion' => [Permisos::SUPERADMIN, Permisos::ADMINISTRADOR],
        'sistema' => [Permisos::SUPERADMIN],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('taller.fotos.disco'));
        $this->seed();
        $this->administrador(); // personal de prueba creado con factories (los seeders solo traen a los superadmin)
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public static function perfiles(): array
    {
        return ['superadmin' => ['superadmin'], 'administrador' => ['administrador'], 'invitado' => [null]];
    }

    /** @return list<string> URL de todas las rutas GET del panel, ajustes y portal */
    private function urls(): array
    {
        $vehiculo = Vehiculo::firstOrFail();
        app(FotosVehiculo::class)->guardar($vehiculo, [UploadedFile::fake()->image('a.jpg', 20, 20)], null);
        $params = [
            'orden' => OrdenTrabajo::firstOrFail()->id, 'vehiculo' => $vehiculo->id, 'foto' => $vehiculo->fotos()->firstOrFail()->id,
            'tamano' => 'miniatura', 'token' => $vehiculo->qr_token,
        ];

        $urls = [];
        foreach (Route::getRoutes() as $ruta) {
            /** @var Ruta $ruta */
            $uri = $ruta->uri();
            if (! in_array('GET', $ruta->methods(), true) || ! preg_match('#^(panel|settings|q/|/$)#', $uri)) {
                continue;
            }
            $urls[] = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) $params[$m[1]], $uri), '/');
        }

        return array_values(array_unique($urls));
    }

    #[DataProvider('perfiles')]
    public function test_todas_las_rutas_responden_segun_el_rol_sin_404_ni_500(?string $rol): void
    {
        $user = $rol ? User::role($rol)->firstOrFail() : null;
        $urls = $this->urls();
        $this->assertGreaterThan(25, count($urls));

        $fallos = [];
        foreach ($urls as $url) {
            $this->app['auth']->forgetGuards();
            $user && $this->actingAs($user);
            $r = $this->get($url);
            $estado = $r->getStatusCode();

            $esPublica = $url === '/' || str_starts_with($url, '/q/');
            preg_match('#^/panel/([\w-]+)#', $url, $m);
            $permitida = $rol !== null && (! isset($m[1]) || in_array($rol, self::ACCESO[$m[1]] ?? Permisos::ROLES, true) || $url === '/panel/sistema/usuarios');

            $bien = match (true) {
                $esPublica => $estado === 200,
                $rol === null => $estado === 302 && str_ends_with($r->headers->get('Location'), '/login'),
                ! $permitida => $estado === 403,
                default => $estado === 200 || ($r->isRedirect() && ! str_ends_with($r->headers->get('Location'), '/login')),
            };
            if (! $bien) {
                $fallos[] = "{$url} → {$estado}";
            }
        }
        $this->assertSame([], $fallos, ($rol ?? 'invitado').":\n".implode("\n", $fallos));
    }

    #[DataProvider('perfiles')]
    public function test_el_menu_solo_muestra_lo_que_el_rol_puede_usar_y_todos_sus_enlaces_funcionan(?string $rol): void
    {
        if (! $rol) {
            $this->get('/panel/ordenes')->assertRedirect('/login');

            return;
        }
        $user = User::role($rol)->firstOrFail();
        $html = $this->actingAs($user)->get('/panel/ordenes')->assertOk()->getContent();
        preg_match('#<aside.*?</aside>#s', $html, $aside);
        preg_match('#<header class="topbar.*?</header>#s', $html, $topbar);
        preg_match_all('#href="([^"]+)"#', $aside[0].$topbar[0], $m);
        $enlaces = array_unique($m[1]);
        $this->assertNotEmpty($enlaces);

        foreach ($enlaces as $href) {
            $this->assertSame(200, $this->actingAs($user)->get($href)->getStatusCode(), $href);
        }
        $this->assertTrue(str_contains($aside[0], 'Empleados'));
        $this->assertSame($rol === 'superadmin', str_contains($aside[0], 'Auditoría'));
        $this->assertStringNotContainsString('Usuarios y roles', $aside[0]);
    }

    /** Las vistas enlazan con route(): nada de URLs del panel escritas a mano. */
    public function test_las_vistas_no_escriben_urls_del_panel_a_mano(): void
    {
        $vistas = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($vistas as $v) {
            if ($v->isFile()) {
                $this->assertDoesNotMatchRegularExpression('#href="/(panel|settings|q/)#', file_get_contents($v->getPathname()), $v->getFilename());
            }
        }
    }

    public function test_pagina_403_con_boton_volver_al_inicio(): void
    {
        $this->actingAs(User::role('administrador')->firstOrFail())->get('/panel/sistema/auditoria')
            ->assertForbidden()->assertSee('Volver al inicio')->assertSee(route('ordenes.index'));
    }
}
