<?php

namespace App\Support;

use App\Models\RegistroError;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DetectsLostConnections;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDOException;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Registro de errores consultable (tabla registros_error, Sistema > Registro de errores).
 *
 * Se engancha en bootstrap/app.php (withExceptions):
 *  - render():  toda excepción que llega a una respuesta HTTP (incluidos 404/403/419 que Laravel no
 *               reporta). Devuelve el código ERR-XXXXXX que muestran la página de error y el toast.
 *  - respond(): pone ese código en la cabecera X-Codigo-Error (la lee el toast de Livewire).
 *  - report():  lo que se reporta fuera de una respuesta (comandos, colas, report() manual).
 *
 * Reglas:
 *  - Nunca rompe la petición: todo va en try/catch; si la BD falla (o el error ES de conexión a la BD)
 *    se escribe una línea en el log de archivo y se sigue.
 *  - Coste: un upsert por error; ninguna consulta en peticiones sin error.
 *  - Si hay una transacción abierta al capturar, la escritura espera al final de la petición
 *    (terminating) para no quedar dentro de la transacción que falló y deshacerse con ella.
 *  - Privacidad: no guarda payload, snapshot, cookies ni cabeceras; redacta en URL y mensaje toda clave
 *    sensible (password, token, secret, key…), hashes bcrypt y los valores secretos de la configuración.
 *    La traza se arma sin argumentos.
 */
final class RegistroErrores
{
    use DetectsLostConnections;

    public const CABECERA = 'X-Codigo-Error';

    public const OCULTO = '[oculto]';

    /** Huella fija de la fila que agrupa los 404 de visitantes sin sesión fuera del panel (bots, enlaces viejos). */
    public const HUELLA_404_ANONIMOS = 'http_404|anonimos';

    /** @var array<int, string> código ERR por spl_object_id de la excepción ya capturada en esta petición */
    private static array $codigos = [];

    /** @var list<array<string, mixed>> filas a escribir al terminar la petición */
    private static array $pendientes = [];

    private static ?string $codigoActual = null;

    private static ?int $app = null;

    private static bool $capturando = false;

    // ───────────────────────────── Ganchos ─────────────────────────────

    /** render(): captura y devuelve el código, o null si no se registra (validación, 401, 405…). */
    public static function capturar(Throwable $e, ?Request $request = null): ?string
    {
        self::sincronizarConApp();
        $id = spl_object_id($e);
        if (isset(self::$codigos[$id])) {
            return self::$codigoActual = self::$codigos[$id];
        }
        if (self::$capturando || ! config('taller.errores.activo', true)) {
            return null;
        }

        self::$capturando = true;
        try {
            $fila = self::construir($e, self::estado($e), $request);
            if ($fila === null) {
                return null;
            }
            self::$codigos[$id] = self::$codigoActual = RegistroError::codigoDe($fila['huella']);
            self::guardar($fila, $e);

            return self::$codigoActual;
        } catch (Throwable $fallo) {
            self::alArchivo($fallo, $e);

            return null;
        } finally {
            self::$capturando = false;
        }
    }

    /** respond(): cabecera con el código para el toast de Livewire. */
    public static function alResponder(Response $response, Throwable $e, Request $request): Response
    {
        try {
            $codigo = self::capturar($e, $request);
            if ($codigo !== null) {
                $response->headers->set(self::CABECERA, $codigo);
            }
        } catch (Throwable) {
            // nunca rompe la respuesta
        }

        return $response;
    }

    /** report(): excepciones reportadas fuera de una respuesta HTTP (comandos, colas, report()). */
    public static function alReportar(Throwable $e): void
    {
        $hayPeticion = ! app()->runningInConsole() || app()->runningUnitTests();
        self::capturar($e, $hayPeticion ? request() : null);
    }

    public const CLAVE_CONTADOR = 'registros_error:contador_menu';

    /**
     * Errores (nivel error/critical) sin resolver de las últimas N horas, para el ítem del menú de Sistema.
     * De caché (taller.errores.contador_ttl_seg): no es un COUNT por página. Los avisos (404, 403, 419) no
     * cuentan: la fila agregada de bots lo mantendría siempre encendido.
     */
    public static function contadorMenu(): int
    {
        return (int) rescue(fn () => Cache::remember(self::CLAVE_CONTADOR, (int) config('taller.errores.contador_ttl_seg', 60),
            fn () => RegistroError::query()->whereNull('resuelto_at')->whereIn('nivel', ['error', 'critical'])
                ->where('ultima_vez', '>=', now()->subHours((int) config('taller.errores.contador_horas', 24)))
                ->count()), 0, false);
    }

    public static function olvidarContador(): void
    {
        rescue(fn () => Cache::forget(self::CLAVE_CONTADOR), null, false);
    }

    /** Código de referencia del último error capturado en esta petición (lo usan las páginas de error). */
    public static function codigoActual(): ?string
    {
        return self::$codigoActual;
    }

    // ───────────────────────────── Construcción de la fila ─────────────────────────────

    /** Código HTTP con que Laravel responderá a esta excepción. */
    public static function estado(Throwable $e): int
    {
        return match (true) {
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            $e instanceof ModelNotFoundException, $e instanceof RecordsNotFoundException,
            $e instanceof SuspiciousOperationException => 404,
            $e instanceof AuthorizationException => $e->status() ?? 403,
            $e instanceof TokenMismatchException => 419,
            default => 500,
        };
    }

    /** @return array<string, mixed>|null */
    private static function construir(Throwable $e, int $estado, ?Request $r): ?array
    {
        $origen = self::origen($e);
        foreach ((array) config('taller.errores.ignorar', []) as $clase) {
            if ($e instanceof $clase || $origen instanceof $clase) {
                return null;
            }
        }
        if ($estado < 500 && ! in_array($estado, [403, 404, 419], true)) {
            return null;
        }

        [$componente, $accion, $pagina] = $r ? self::livewire($r) : [null, null, null];
        $esLivewire = $componente !== null || ($r && self::esPeticionLivewire($r));
        $user = Auth::hasUser() ? Auth::user() : null;
        $ahora = now();
        [$archivo, $linea] = self::ubicacion($origen);

        $tipo = match (true) {
            $estado === 404 => 'http_404',
            $estado === 403 => 'http_403',
            $estado === 419 => 'http_419',
            $esLivewire => 'livewire',
            $e instanceof HttpExceptionInterface => 'http_500',
            default => 'excepcion',
        };

        $fila = [
            'nivel' => $estado < 500 ? 'warning' : (self::esCritico($origen) ? 'critical' : 'error'),
            'tipo' => $tipo,
            'codigo_http' => $r ? $estado : null,
            'mensaje' => self::recortar(self::redactar(self::mensaje($origen, $estado)), (int) config('taller.errores.mensaje_max', 1000)),
            'clase_excepcion' => $origen::class,
            'archivo' => $archivo,
            'linea' => $linea,
            'traza' => self::traza($origen),
            'metodo' => $r ? $r->getMethod() : 'CLI',
            'url' => $r ? self::recortar(self::redactarUrl($pagina ?? $r->fullUrl()), 1000) : null,
            'ruta_nombre' => self::recortar($r ? ($esLivewire ? 'livewire.update' : $r->route()?->getName()) : 'artisan '.($_SERVER['argv'][1] ?? ''), 150),
            'componente_livewire' => self::recortar($componente, 150),
            'accion_livewire' => self::recortar($accion, 150),
            'user_id' => $user?->getKey(),
            'sede_id' => $user && $user->relationLoaded('empleado') ? $user->empleado?->sede_id : null, // sin consultas extra
            'ip' => $r?->ip(),
            'user_agent' => $r ? self::recortar((string) $r->userAgent(), 255) : null,
            'ocurrencias' => 1,
            'primera_vez' => $ahora,
            'ultima_vez' => $ahora,
        ];

        // 404 de visitantes sin sesión fuera del panel y de Livewire (bots que prueban /wp-login.php,
        // enlaces viejos): no se guardan uno por uno; se cuentan en UNA fila agregada.
        if ($estado === 404 && ! $user && ! $esLivewire && ! self::esDelPanel($r)) {
            $fila = array_merge($fila, [
                'mensaje' => 'Rutas inexistentes pedidas por visitantes sin sesión (bots, enlaces viejos). La URL es la última.',
                'clase_excepcion' => null, 'archivo' => null, 'linea' => null, 'traza' => null, 'ruta_nombre' => null,
            ]);
            $huella = hash('sha256', self::HUELLA_404_ANONIMOS);
        } else {
            // Huella: QUÉ falló y DÓNDE, nunca el mensaje (trae ids y valores que cambian).
            $huella = hash('sha256', implode('|', [
                $tipo, $fila['clase_excepcion'], $fila['archivo'], $fila['linea'],
                $componente !== null ? $componente.'@'.$accion : ($r?->route()?->getName() ?? self::rutaNormalizada($r)),
            ]));
        }

        return $fila + ['huella' => $huella, 'huella_abierta' => $huella];
    }

    /** Excepción que de verdad explica el error: Laravel envuelve ModelNotFound, AuthorizationException… */
    private static function origen(Throwable $e): Throwable
    {
        $previa = $e->getPrevious();

        return $e instanceof HttpExceptionInterface && $previa && (
            $previa instanceof ModelNotFoundException || $previa instanceof AuthorizationException
            || $previa instanceof TokenMismatchException || $previa instanceof RecordsNotFoundException
            || $previa instanceof SuspiciousOperationException
        ) ? $previa : $e;
    }

    /**
     * Dónde ocurrió: si la excepción nace en vendor (findOrFail, abort de un paquete), la primera línea
     * del proyecto que llamó; es la que hay que mirar y la que distingue un error de otro.
     *
     * @return array{0: string, 1: int}
     */
    private static function ubicacion(Throwable $e): array
    {
        $archivo = self::relativo($e->getFile());
        if (! str_starts_with($archivo, 'vendor/')) {
            return [$archivo, $e->getLine()];
        }
        foreach ($e->getTrace() as $f) {
            $rel = isset($f['file']) ? self::relativo($f['file']) : null;
            // index.php/artisan son la entrada (no dicen nada) y tests/ es quien hizo la petición en una prueba.
            if ($rel !== null && ! str_starts_with($rel, 'vendor/') && ! str_starts_with($rel, 'tests/') && ! in_array($rel, ['public/index.php', 'artisan'], true)) {
                return [$rel, (int) ($f['line'] ?? 0)];
            }
        }

        return [$archivo, $e->getLine()];
    }

    private static function mensaje(Throwable $e, int $estado): string
    {
        $m = trim((string) preg_replace('/\s+/', ' ', $e->getMessage()));

        return $m !== '' ? $m : $estado.' '.(Response::$statusTexts[$estado] ?? 'Error');
    }

    private static function esCritico(Throwable $e): bool
    {
        return $e instanceof \Error || $e instanceof PDOException || $e instanceof MissingAppKeyException;
    }

    private static function esPeticionLivewire(Request $r): bool
    {
        return $r->hasHeader('X-Livewire') && (bool) preg_match('#^livewire-[0-9a-f]+/update$#', $r->path());
    }

    private static function esDelPanel(?Request $r): bool
    {
        return $r !== null && $r->is('panel', 'panel/*', 'settings/*');
    }

    private static function rutaNormalizada(?Request $r): string
    {
        if (! $r) {
            return 'cli';
        }

        return (string) preg_replace(['#^livewire-[0-9a-f]+#', '#\d+#'], ['livewire-{hash}', '{n}'], $r->path());
    }

    /**
     * Componente y acción de una petición de update de Livewire, sacados del payload sin guardarlo.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} [componente, acción, URL de la pantalla]
     */
    private static function livewire(Request $r): array
    {
        if (! self::esPeticionLivewire($r)) {
            return [null, null, null];
        }
        $componentes = $r->input('components');
        if (! is_array($componentes) || $componentes === []) {
            return [null, null, null];
        }

        $elegido = null;
        foreach ($componentes as $c) {
            if (is_array($c) && ($elegido === null || ! empty($c['calls']))) {
                $elegido = $c;
                if (! empty($c['calls'])) {
                    break;
                }
            }
        }
        $snapshot = is_string($elegido['snapshot'] ?? null) ? json_decode($elegido['snapshot'], true) : null;
        $nombre = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;
        $ruta = is_array($snapshot) ? ($snapshot['memo']['path'] ?? null) : null;

        $metodos = collect($elegido['calls'] ?? [])->pluck('method')->filter(fn ($m) => is_string($m))->unique()->values();
        $accion = $metodos->isNotEmpty()
            ? $metodos->implode(', ')
            : (is_array($elegido['updates'] ?? null) && $elegido['updates'] !== []
                ? 'actualizar: '.implode(', ', array_slice(array_keys($elegido['updates']), 0, 3))
                : null);

        return [is_string($nombre) ? $nombre : null, $accion, is_string($ruta) ? url($ruta) : null];
    }

    // ───────────────────────────── Escritura ─────────────────────────────

    /** @param  array<string, mixed>  $fila */
    private static function guardar(array $fila, Throwable $e): void
    {
        // Sin BD no hay dónde escribir (y reintentar la conexión solo demora la respuesta de error).
        if (self::sinConexion(self::origen($e)) || $e instanceof MissingAppKeyException) {
            self::alArchivo(null, $e);

            return;
        }

        $con = self::conexion();
        if ($con->transactionLevel() > 0) {
            self::$pendientes[] = $fila;
            self::alTerminar();

            return;
        }
        self::upsert($con, $fila);
    }

    /** @param  array<string, mixed>  $fila */
    private static function upsert(ConnectionInterface $con, array $fila): void
    {
        $con->table('registros_error')->upsert([$fila], ['huella_abierta'], [
            'ocurrencias' => new Expression('ocurrencias + 1'),
            'ultima_vez', 'nivel', 'codigo_http', 'mensaje', 'traza', 'metodo', 'url', 'user_id', 'sede_id', 'ip', 'user_agent',
        ]);
    }

    private static function sinConexion(Throwable $e): bool
    {
        return (new self)->causedByLostConnection($e);
    }

    private static function conexion(): ConnectionInterface
    {
        return DB::connection(config('taller.errores.conexion'));
    }

    private static function alTerminar(): void
    {
        $app = app();
        if ($app->bound('registro-errores.al-terminar')) {
            return;
        }
        $app->instance('registro-errores.al-terminar', true);
        $app->terminating(function () {
            $filas = self::$pendientes;
            self::$pendientes = [];
            foreach ($filas as $fila) {
                try {
                    self::upsert(self::conexion(), $fila);
                } catch (Throwable $fallo) {
                    self::alArchivo($fallo, null, $fila);
                }
            }
        });
    }

    /** El registro no está disponible: una línea en el log de archivo (sin datos sensibles) y se sigue. */
    private static function alArchivo(?Throwable $fallo, ?Throwable $original, ?array $fila = null): void
    {
        try {
            Log::warning('Registro de errores no disponible; el error queda solo en este log.', array_filter([
                'motivo' => $fallo ? $fallo::class.': '.self::recortar(self::redactar($fallo->getMessage()), 300) : 'sin conexión a la base de datos',
                'error' => $original ? $original::class.': '.self::recortar(self::redactar($original->getMessage()), 300) : ($fila['mensaje'] ?? null),
                'donde' => $original ? self::relativo($original->getFile()).':'.$original->getLine() : null,
            ]));
        } catch (Throwable) {
            // ni el log de archivo: no hay nada más que hacer
        }
    }

    /** En tests (y si cambia la app) el estado estático no pasa de una aplicación a otra. */
    private static function sincronizarConApp(): void
    {
        $id = spl_object_id(app());
        if (self::$app !== $id) {
            self::$app = $id;
            self::$codigos = [];
            self::$pendientes = [];
            self::$codigoActual = null;
        }
    }

    // ───────────────────────────── Privacidad y formato ─────────────────────────────

    /** Redacta claves sensibles (clave=valor, "clave": "valor"), hashes bcrypt y secretos de la configuración. */
    public static function redactar(string $texto): string
    {
        $claves = implode('|', array_map(fn ($c) => preg_quote($c, '/'), (array) config('taller.errores.claves_sensibles', [])));
        if ($claves !== '') {
            $texto = (string) preg_replace(
                '/((?:[\w.\-]*(?:'.$claves.')[\w.\-]*)["\']?\s*(?:=>|[:=])\s*)("[^"]*"|\'[^\']*\'|[^\s,;&)\]}]+)/i',
                '$1'.self::OCULTO,
                $texto
            );
        }
        $texto = (string) preg_replace('/\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}/', self::OCULTO, $texto);

        foreach (self::secretos() as $s) {
            $texto = str_replace($s, self::OCULTO, $texto);
        }

        return $texto;
    }

    /** Valores secretos de la configuración (APP_KEY, contraseñas de BD, correo, redis) para no guardarlos nunca. */
    private static function secretos(): array
    {
        $valores = [config('app.key'), ...(array) config('app.previous_keys', [])];
        foreach ((array) config('database.connections', []) as $c) {
            $valores[] = $c['password'] ?? null;
        }
        foreach ((array) config('mail.mailers', []) as $m) {
            $valores[] = $m['password'] ?? null;
        }
        foreach ((array) config('database.redis', []) as $r) {
            $valores[] = is_array($r) ? ($r['password'] ?? null) : null;
        }

        return array_values(array_filter($valores, fn ($v) => is_string($v) && strlen($v) >= 4));
    }

    private static function redactarUrl(string $url): string
    {
        $partes = parse_url($url);
        if (! isset($partes['query'])) {
            return self::redactar($url);
        }
        parse_str($partes['query'], $q);
        $claves = (array) config('taller.errores.claves_sensibles', []);
        array_walk_recursive($q, function (&$v, $k) use ($claves) {
            if (Str::contains(strtolower((string) $k), $claves)) {
                $v = self::OCULTO;
            }
        });
        foreach ($q as $k => $v) {
            if (Str::contains(strtolower((string) $k), $claves)) {
                $q[$k] = self::OCULTO;
            }
        }
        $base = Str::before($url, '?');

        return self::redactar($base.'?'.urldecode(http_build_query($q)));
    }

    /** Traza sin argumentos (los argumentos pueden traer contraseñas), truncada al tamaño de config. */
    public static function traza(Throwable $e): string
    {
        $lineas = ['En '.self::relativo($e->getFile()).'('.$e->getLine().'): '.$e::class];
        foreach ($e->getTrace() as $i => $f) {
            $donde = isset($f['file']) ? self::relativo($f['file']).'('.($f['line'] ?? '?').')' : '[interno]';
            $lineas[] = "#{$i} {$donde}: ".($f['class'] ?? '').($f['type'] ?? '').($f['function'] ?? '').'()';
        }
        for ($p = $e->getPrevious(), $n = 0; $p && $n < 3; $p = $p->getPrevious(), $n++) {
            $lineas[] = 'Causado por '.$p::class.': '.self::recortar(self::redactar($p->getMessage()), 300).' en '.self::relativo($p->getFile()).':'.$p->getLine();
        }

        return mb_strcut(implode("\n", $lineas), 0, (int) config('taller.errores.traza_max_bytes', 20000), 'UTF-8');
    }

    public static function relativo(string $archivo): string
    {
        $base = str_replace('\\', '/', base_path()).'/';

        return Str::after(str_replace('\\', '/', $archivo), $base);
    }

    private static function recortar(?string $texto, int $max): ?string
    {
        return $texto === null ? null : mb_strimwidth($texto, 0, $max, '…', 'UTF-8');
    }
}
