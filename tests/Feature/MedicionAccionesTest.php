<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/**
 * Medición de las PETICIONES DE UPDATE de Livewire por pantalla (no es una aserción; grupo "medicion"):
 * tamaño del snapshot, del request y de la respuesta, consultas SQL y ms (mediana) de un $refresh por
 * la ruta real. Autocontenido (no usa helpers del repo) para poder correrlo también sobre un commit viejo.
 *
 * Uso:  $env:MEDICION_ETIQUETA="despues"; php vendor/bin/phpunit --group=medicion --filter=MedicionAccionesTest
 * Resultado: storage/app/medicion/acciones-<etiqueta>.md
 */
#[Group('medicion')]
class MedicionAccionesTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private const REPETICIONES = 7;

    public function test_medir_peticiones_de_update(): void
    {
        $this->seed();
        $this->withoutMiddleware(ThrottleRequests::class);
        $admin = $this->administrador();
        $super = User::where('cedula', '1729057412')->firstOrFail();
        $params = ['orden' => DB::table('ordenes_trabajo')->min('id'), 'vehiculo' => DB::table('vehiculos')->min('id'),
            'token' => DB::table('vehiculos')->orderBy('id')->value('qr_token')];

        $filas = [];
        foreach (Route::getRoutes() as $ruta) {
            $accion = $ruta->getActionName();
            if (! in_array('GET', $ruta->methods(), true) || ! str_starts_with($accion, 'App\\Livewire\\') || str_contains($accion, 'Inventario')) {
                continue;
            }
            $mw = $ruta->gatherMiddleware();
            $url = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $params[$m[1]], $ruta->uri()), '/');
            $this->app['auth']->forgetGuards();
            if (in_array('auth', $mw, true)) {
                $this->actingAs(in_array('role:superadmin', $mw, true) ? $super : $admin);
            }
            preg_match_all('/wire:snapshot="([^"]+)"/', $this->get($url)->getContent(), $m);

            foreach ($m[1] as $s) {
                $snap = html_entity_decode($s, ENT_QUOTES);
                $nombre = json_decode($snap, true)['memo']['name'];
                $payload = json_encode(['components' => [['snapshot' => $snap, 'updates' => (object) [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]]]]]);

                $ms = [];
                $consultas = 0;
                $resp = 0;
                $estado = 0;
                for ($i = 0; $i < self::REPETICIONES; $i++) {
                    $n = 0;
                    DB::flushQueryLog();
                    DB::enableQueryLog();
                    $t = hrtime(true);
                    $r = $this->call('POST', app('livewire')->getUpdateUri(), [], [], [],
                        ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_LIVEWIRE' => '1'], $payload);
                    $ms[] = (hrtime(true) - $t) / 1e6;
                    $consultas = count(DB::getQueryLog());
                    DB::disableQueryLog();
                    $resp = strlen($r->getContent());
                    $estado = $r->getStatusCode();
                }
                sort($ms);
                $filas[] = [$url, $nombre, strlen($snap) / 1024, strlen($payload) / 1024, $resp / 1024, $consultas, $ms[intdiv(count($ms), 2)], $estado];
            }
        }

        usort($filas, fn ($a, $b) => $b[4] <=> $a[4]);
        $etiqueta = getenv('MEDICION_ETIQUETA') ?: 'actual';
        $md = "# Peticiones de update de Livewire ({$etiqueta})\n\nMediana de ".self::REPETICIONES." \$refresh por la ruta real, SQLite en memoria.\n\n"
            ."| Pantalla | Componente | Snapshot KB | Request KB | Respuesta KB | Consultas | ms | HTTP |\n|---|---|---:|---:|---:|---:|---:|---:|\n";
        foreach ($filas as $f) {
            $md .= sprintf("| %s | %s | %.1f | %.1f | %.1f | %d | %.1f | %d |\n", ...$f);
        }
        @mkdir(storage_path('app/medicion'), 0777, true);
        file_put_contents(storage_path("app/medicion/acciones-{$etiqueta}.md"), $md);
        fwrite(STDOUT, "\n".$md);

        $this->assertNotEmpty($filas);
    }
}
