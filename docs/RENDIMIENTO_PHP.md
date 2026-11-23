# Rendimiento de PHP: OPcache en desarrollo y en producción

> Lo que más acelera cada petición en este proyecto no son los núcleos de la CPU: es **OPcache** (PHP no vuelve a compilar los archivos en cada petición), menos consultas y la caché de catálogos.
> PHP atiende cada petición en un solo hilo; más núcleos permiten atender **más peticiones a la vez**, no hacer más rápida una sola.

## Desarrollo (Laragon, aplicado el 2026-11-21)

`php.ini` que usa Apache: `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.ini` (mod_php, `PHPIniDir` en `C:\laragon\etc\apache2\mod_php.conf`). Es el mismo que usa la CLI.
Respaldo previo al cambio: `php.ini.bak-2026-11-21` en la misma carpeta.

```ini
zend_extension=opcache
opcache.enable=1
; opcache.enable_cli queda en 0: los tests y artisan no lo usan
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=1   ; revisa si el archivo cambió...
opcache.revalidate_freq=0       ; ...en cada petición: los cambios de código se ven al instante
realpath_cache_size = 4096K
realpath_cache_ttl = 600
```

- **JIT desactivado** (no se configura `opcache.jit_buffer_size`): en Laravel apenas aporta y complica depurar.
- Hay que **reiniciar Apache** desde Laragon para que tome el cambio. Comprobar: `phpinfo()` servido por Apache → sección "Zend OPcache" con "Opcode Caching: Up and Running" (la CLI no lo muestra activo porque `opcache.enable_cli=0`).
- Volver atrás: copiar `php.ini.bak-2026-11-21` sobre `php.ini` y reiniciar Apache.
- **Cada máquina tiene su propio `php.ini`.** En la laptop `Elitebook-820-G3` OPcache estaba apagado (`;zend_extension=opcache`) y se activó el **2026-11-22** con los mismos valores. Respaldo: `php.ini.bak-2026-11-22`. Medido contra Apache, Debugbar encendido: `GET /up` 467 → 85 ms; un clic de Livewire en Nueva OT 640–789 → 163–201 ms. Comprobar en otra máquina: `Select-String php.ini -Pattern '^zend_extension=opcache'`.

## Producción (NO aplicado aquí)

```ini
zend_extension=opcache
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=16
opcache.max_accelerated_files=20000
opcache.validate_timestamps=0   ; no revisa archivos: tras cada despliegue hay que reiniciar PHP/Apache
opcache.save_comments=1         ; Laravel/Livewire leen atributos y docblocks
realpath_cache_size = 4096K
realpath_cache_ttl = 600
```

Despliegue:

```powershell
composer install --no-dev --optimize-autoloader
npm ci; npm run build
php artisan migrate --force          # incluye las migraciones de datos (empresas colaboradoras)
php artisan optimize                 # config, rutas, eventos y vistas en caché
# reiniciar Apache / PHP-FPM (validate_timestamps=0)
```

- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `DEBUGBAR_ENABLED=false` (debugbar es `require-dev`; con `--no-dev` ni se instala).
- `Model::preventLazyLoading()` queda apagado en producción (`! app()->isProduction()`).

## Servidor de desarrollo: valores observados (no se cambiaron)

| Pieza | Valor actual | Recomendado (24 GB RAM, 4 núcleos) | Comentario |
|---|---|---|---|
| Apache MPM | `mpm_winnt`, `httpd-mpm.conf` no incluido → 64 hilos por defecto | Dejarlo | En Windows es un solo proceso con hilos; 64 hilos ociosos no cuestan CPU |
| MySQL `innodb_buffer_pool_size` | 128 MB | 1–2 GB en desarrollo (en un servidor dedicado, 50–70 % de la RAM) | La BD hoy es pequeña; se nota cuando crezcan OT y auditoría |
| MySQL `max_connections` | 151 | Dejarlo | |
