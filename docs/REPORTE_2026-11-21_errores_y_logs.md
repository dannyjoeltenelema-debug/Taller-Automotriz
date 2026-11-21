# Reporte 2026-11-21: el 404 de Nueva OT y el registro de errores

Rama `feature/errores-y-logs`, creada desde `feature/convenios-limpieza` (commit `fc11faf`, que estaba limpio). Sin push, sin PR y sin merge.

## Resumen

1. **Causa real del 404:** Apache de Laragon corre PHP como módulo con hilos. Cuando dos peticiones coincidían, una perdía el `APP_KEY` del `.env` (Laravel lo leía con `putenv`/`getenv`, que comparten todos los hilos); sin `APP_KEY` cambia el hash de la ruta `livewire-<hash>/update` y la acción caía en 404.
2. Se arregló la causa con `Env::disablePutenv()`: ahora el `.env` se lee solo de lo que es propio de cada petición. Antes, 12 peticiones simultáneas daban 10 fallos de cada 480; después, 0 fallos en 1.680.
3. Además, se cerraron los 404 que el código sí podía dar: modelos como propiedades públicas de Livewire y `findOrFail` en acciones. El caso grave era el modal de eliminar convenio, que quedaba en 404 si otro usuario lo eliminaba.
4. Nuevo **registro de errores** en Sistema: una fila por error (agrupada por huella), con componente y acción de Livewire, usuario, URL y traza. El usuario ya no ve el modal "404 Not Found": ve un toast con un código `ERR-XXXXXX` que se busca en la pantalla. Hay además una purga programada.
5. Las suites pasan en SQLite y en MySQL, en paralelo y en serie. El humo de acciones de Livewire es nuevo y permanente. El flujo completo de Nueva OT contra Apache terminó sin un solo error.

## Rama, commits y cómo revertir

| Hash | Mensaje |
|---|---|
| `e614509` | Lee el .env sin putenv para que las peticiones concurrentes no pierdan APP_KEY |
| `99bc698` | Usa ids en vez de modelos públicos y avisa sin 404 cuando un registro ya no existe |
| `3050230` | Agrega el registro de errores agrupado por huella, con purga programada |
| `38bd840` | Muestra los fallos de Livewire en un toast con código y agrega páginas de error |
| `1e5366e` | Agrega la pantalla Sistema > Registro de errores |
| `14fb9f6` | Agrega el humo de acciones de Livewire y ubica cada error en la línea del proyecto |
| `d761f2a` | Documenta la causa del 404 de Livewire, el registro de errores y las reglas nuevas |
| (este) | Agrega el reporte de la sesión de errores y logs |

**Cómo revertir:**
- Toda la rama: `php artisan migrate:rollback --step=1` (borra la tabla `registros_error`), luego `git checkout feature/convenios-limpieza; git branch -D feature/errores-y-logs`.
- Solo el registro de errores, dejando el arreglo del 404: `php artisan migrate:rollback --step=1` y `git revert 1e5366e 38bd840 3050230` (en ese orden). El humo de acciones (`14fb9f6`) usa la tabla para detectar fallos, así que habría que revertirlo también o ajustarlo.
- **No** conviene revertir `e614509`: vuelve el 404 intermitente.

## El 404: cómo lo reproduje, qué descarté y la causa

### Reproducción

1. **Por HTTP contra Apache.** Con un script con sesión y CSRF, entré como superadmin y abrí `/panel/ordenes/nueva`. La URI de update la saqué de `data-update-uri` del HTML: `http://taller-automotriz.test:8080/livewire-357b71be/update`, que coincide con `EndpointResolver::prefix()` de Livewire 4.4.8 (`livewire-` + 8 hex de `sha256(APP_KEY.'livewire-endpoint')`). Después repetí **cada interacción por separado**: buscar placa, elegir cliente, elegir vehículo, kilometraje, servicio fijo, servicio libre, quitar línea, técnico, asesor (el superadmin no tiene empleado), cobro, cambiar cliente, alta rápida, documento existente, convenio, marca, cerrar modal, otro vehículo, recalcular, checklist, sede, combustible, fecha, guardar sin datos y registrar y seleccionar. **Las 30 dieron 200.**
2. **Con el navegador real no pude.** Edge headless no arranca en esta máquina: la versión instalada sale sin hacer nada y la versión pendiente de actualización está bloqueada por directiva de grupo. No hay Chrome.
3. **Con la evidencia de tu sesión:**
   - `storage/debugbar` guardó tu sesión de las 13:29:48: el GET de la página más 4 POST de update. Son las "5 peticiones" que viste, y **todas con 200**. Debugbar no guardó ningún 404 desde el 20/11.
   - El `access_log` de Apache sí tiene el fallo: `13:29:58 "POST /livewire-357b71be/update" 404 6586` y otro igual a las `12:45:21`. Ninguno de los dos tiene su `GET /_debugbar/open` detrás, o sea que **en esa petición Debugbar estaba apagado**, es decir, Laravel no había leído `APP_DEBUG`. Y los dos coinciden con otra petición en el mismo segundo.
   - Las 4 POST de tu sesión eran casi todas `$set buscarCliente ''`: el `@click.outside` del buscador manda una petición con cada clic en la página, también dentro del modal. Eso multiplicaba las peticiones concurrentes.
4. **Ráfaga concurrente** (12 peticiones simultáneas × 40 rondas, la mitad update y la otra mitad GET de la página): **4 POST con 404 y 6 respuestas 500**, todas sin cabecera de Debugbar. En `laravel.log`, en esas mismas peticiones: `production.ERROR: No application encryption key has been specified` (APP_ENV y APP_KEY vacíos) y `Connection: mysql, Host: 127.0.0.1, Port: 3306, Database: laravel` (DB_* vacíos, usó los valores por defecto).

### Hipótesis, una por una

| | Hipótesis | Resultado y prueba |
|---|---|---|
| a | Ruta de update inexistente, caché vieja, `.htaccess`, VirtualHost | **Descartada como caché**: `route:list --path=livewire` da `POST livewire-357b71be/update`, el mismo hash que pide el navegador. `bootstrap/cache` solo tiene `packages.php` y `services.php`, sin `routes-v7.php` ni `config.php`. Los POST llegan a `index.php` (el resto dan 200). **Pero era la pista correcta:** la ruta "no existía" para la petición que había perdido el APP_KEY |
| b | Modelo que ya no existe al rehidratar (soft delete de las empresas de demo) | Descartada: ningún cliente apunta a las empresas eliminadas y todas las interacciones dieron 200. El patrón sí era un riesgo real, y se corrigió igual (ver abajo) |
| c | `findOrFail`/`abort(404)` en métodos del componente | Descartada como causa del síntoma: ningún id inválido en tu sesión. Había 19 en acciones de varios componentes; se corrigieron |
| d | Componente hijo `#[Lazy]` o caché de componentes | Descartada: Nueva OT no tiene hijos ni lazy |
| e | Debugbar interfiriendo | No es la causa (sin Debugbar el 404 sigue), pero su `GET /_debugbar/open` corre en paralelo con cada update y es una de las peticiones concurrentes que disparaban la carrera |
| f | **Carrera de `putenv` en PHP con hilos** | **Confirmada**: Apache con `mod_php` ZTS (`php8apache2_4.dll`, `mpm_winnt`) y `Thread Safety => enabled` |

### La causa

Laravel carga el `.env` con un repositorio **inmutable** que escribe y lee con `putenv`/`getenv`, y ese entorno es **del proceso**, compartido por todos los hilos de Apache. Cuando el hilo A pone `APP_KEY` y el hilo B carga su `.env`, B ve que `APP_KEY` "ya existe" y no lo escribe en su propia petición. Cuando A termina, PHP restaura el entorno y lo borra. B se queda sin `APP_KEY`, sin `APP_DEBUG` y sin `DB_*`. Sin `APP_KEY`, el prefijo pasa a `livewire-4aeeedbb`, la ruta `livewire-357b71be/update` no existe y la respuesta es 404. Sin `APP_DEBUG`, Debugbar tampoco guarda nada.

### El arreglo

- `bootstrap/app.php`: `Env::disablePutenv()` antes de cargar nada. Cada petición lee solo `$_SERVER`/`$_ENV`, que son suyos.
- Después del arreglo: dos ráfagas de 480 y 1.200 peticiones concurrentes, todas en 200, sin una línea nueva en `laravel.log`. También deja de afectarnos otra app Laravel servida por el mismo Apache.
- No usé `config:cache` como alternativa: en desarrollo haría que los tests corrieran contra la configuración cacheada, es decir, contra la BD de desarrollo con `RefreshDatabase`.
- Queda documentado en `CLAUDE.md` que en desarrollo no se usa `route:cache`, `config:cache` ni `optimize`, con el comando para limpiar.

### Tests de regresión

- `EntornoConcurrenteTest`: simula la carrera de forma determinista (otro hilo pone la variable, esta petición carga su `.env`, el otro hilo la borra). **Falló antes del arreglo** (`null` en vez de `propio`) y pasa después. También verifica que `putenv` está desactivado.
- `NuevaOt404Test`:
  - La secuencia exacta de tu sesión con `Livewire::test` (alta rápida con convenio, `$set` del clic fuera, líneas, técnico, asesor, guardar).
  - La **ruta real de update**: GET de la página, snapshot del HTML y POST con `X-Livewire` paso por paso, con 200 en todos.
  - Cliente o servicio que ya no existe, OT borrada mientras se edita, convenio eliminado con el modal abierto, e id inexistente en 9 acciones de listados. El del convenio falla con el código anterior.
- `RegistroErroresTest::test_el_404_del_endpoint_de_livewire_queda_con_su_componente_y_accion`: provoca el 404 con un hash viejo y comprueba que queda registrado como `ordenes.formulario` → `guardar`.

## Otros bugs y cuellos de botella

| Pantalla / pieza | Problema | Estado | Antes → después |
|---|---|---|---|
| Empresas colaboradoras | `render()` hacía `findOrFail($eliminandoId)`: si otro usuario eliminaba el convenio con el modal abierto, **cada** render daba 404 y la pantalla quedaba inutilizable | Arreglado: cierra el modal con un aviso | 404 permanente → toast |
| Nueva OT | `@click.outside="$wire.set('buscarCliente','')"`: una petición por **cada clic** en la página (dentro del modal, en el menú al navegar). En tu sesión fueron 3 de 4 | Arreglado: solo va al servidor si hay texto | 1 petición por clic (~22 KB de respuesta, ~220 ms en Apache) → 0 |
| Nueva / editar OT, nuevo / editar vehículo, ficha | Propiedad pública tipada como modelo: se re-busca con `findOrFail` en cada petición (404 si ya no existe) y el snapshot lleva el modelo | Arreglado: `#[Locked]` id + `#[Computed]` que reutiliza el modelo resuelto por la ruta | Editar OT: snapshot 1,4 → 1,3 KB, 6 → 6 consultas. Ficha (`$refresh`): 0,4 → 0,3 KB, 3 → 3 consultas |
| Clientes, empleados, convenios, citas, catálogos, órdenes, usuarios, eliminados | 16 `findOrFail` en acciones (editar, toggle, cambiar estado, convertir, restaurar…) | Arreglado: `find` + toast "Ese registro ya no existe" | 404 → toast |
| Sesiones | `abort_unless(..., 404)` en una acción | Arreglado: toast | 404 → toast |
| Nueva OT, servicio desactivado | `agregarServicio` con un servicio desactivado en otra pestaña → 404 | Arreglado: error en el campo | 404 → mensaje |
| Auditoría | La petición diferida del listado devuelve 68 KB (50 filas con botones) | **Propuesto**, no cambiado: bajar a 25 filas o aligerar la fila | — |
| `wire:model.live`, `->get()`, consultas en vistas | Revisado componente por componente | Sin cambios necesarios: los `.live` sin debounce son select, radio, fecha o checkbox (un cambio, una petición); los `->get()` son catálogos chicos o de una sola OT; ninguna vista consulta la BD | — |
| Rol en las peticiones de update | Podía ser un hueco: `role:` de Spatie no es middleware persistente de Livewire | Ya estaba cubierto (`Livewire::addPersistentMiddleware([RoleMiddleware::class])`) y ahora lo comprueba el humo con usuario sin rol | — |

Las 5 peticiones de update más pesadas (`MedicionAccionesTest`, `$refresh` por la ruta real, mediana de 7, SQLite en memoria). Archivos: `storage/app/medicion/acciones-despues.md` y `acciones-antes.md`. El "antes" es un A/B con los componentes de la línea base; las pantallas que no cambiaron son iguales:

| Pantalla | Respuesta KB | Consultas | ms antes | ms después |
|---|---:|---:|---:|---:|
| Sistema · Auditoría (lazy) | 68,0 | 3 | — | 20,7 |
| Editar OT | 24,7 | 6 | 25,0 | 25,0 |
| Nueva OT | 21,9 → 22,1 | 0 | 19,2 | 19,2 |
| Órdenes (listado) | 12,4 | 8 | — | 14,2 |
| Empresas colaboradoras | 10,7 | 2 | — | 8,1 |

## Lo que hace SAV y lo que traje

SAV (`C:\laragon\www\sav-wt-dev`) solo se leyó; no se ejecutó nada ni se copiaron archivos.

| Aspecto | SAV | Aquí | Por qué |
|---|---|---|---|
| Captura | `withExceptions → report()` llama a un servicio de avisos; guarda contra reentrada; si falla, se descarta en silencio | `render` + `respond` + `report` en `bootstrap/app.php`, con guarda contra reentrada; si falla, deja una línea en `laravel.log` | `report()` no ve los 404/403/419, que eran justo nuestro problema. Fallar en silencio esconde que el registro está roto |
| Qué guarda | No hay tabla de errores: crea una notificación en la campana del super admin con clase, mensaje (120 caracteres), método + ruta, usuario y conteo | Tabla `registros_error` con nivel, tipo, código HTTP, mensaje redactado, clase, archivo:línea (la del proyecto), traza sin argumentos, URL de la pantalla, ruta, **componente y acción de Livewire**, usuario, sede, IP y navegador | Consultable, filtrable y exportable; el detalle no depende de abrir el log |
| Agrupación | `sha1(clase|archivo|línea)` en caché 60 min: actualiza el mismo aviso | `sha256(tipo|clase|archivo|línea|componente@acción o ruta)` en BD, con un upsert sobre `huella_abierta` UNIQUE | Persistente; separa el mismo error en pantallas distintas; un resuelto que vuelve abre una fila nueva |
| Filtro | Ignora todo HTTP < 500 y una lista en config | Ignora validación, 401, 429 y `HttpResponseException`. **Registra** 404/403/419 (avisos); los 404 de bots sin sesión van en una sola fila agregada | Nuestro bug era un 404 |
| Muestra | Campana + enlace al visor de logs filtrado por `archivo:línea` | Pantalla propia (filtros, búsqueda por código ERR, detalle con traza plegada, copiar, PDF, resolver/reabrir auditado) + contador en el menú + pestaña con el visor de archivos | — |
| Limpieza | Vaciar el log desde el visor; scheduler solo para otras purgas | `errores:purgar` diario: resueltos > 30 días y sin repetir > 90 días | — |
| Cara al usuario | No | Toast con código ERR en las acciones de Livewire y páginas 403/404/419/429/500/503 con el código | Pedido de esta sesión |
| Privacidad | Mensaje truncado | No guarda payload ni snapshot; redacta claves sensibles, hashes bcrypt y secretos de la configuración; traza sin argumentos | — |

**No traje:** la campana de notificaciones (este panel no tiene campana; el contador del menú cumple esa función), los avisos de seguridad (intentos de login, bloqueo de IP) y los de tareas fallidas (aquí no hay colas). Tampoco el botón de vaciar el log: borrar logs a mano no es una buena práctica y el visor actual es de solo lectura.

## Migraciones nuevas

| Migración | `up()` | `down()` |
|---|---|---|
| `2026_11_26_000001_create_registros_error_table` | Crea `registros_error` con UNIQUE `huella_abierta` e índices `huella`, `(tipo, ultima_vez)`, `(user_id, ultima_vez)` y `ultima_vez`. FK a `users` y `sedes` con `nullOnDelete` | `dropIfExists('registros_error')`. No toca otras tablas. Probado: `NombreNormalizadoMigracionTest` hace rollback y vuelve a migrar pasando por ella |

Se aplicó en la BD de desarrollo con `php artisan migrate` (304 ms).

## Tests: línea base y final

| Corrida | Línea base | Final |
|---|---|---|
| `composer test:rapido` (SQLite, 3 procesos) | 141 OK (26,0 s) | **168 OK** (35,0 s) |
| `composer test:mysql`, parte paralela | 141 OK, 1 skip (50,0 s) | **168 OK**, 1 skip (el mismo de la línea base); con `test:serie`, 67,3 s en total |
| `composer test:serie` (grupo `mysql`) | 1 OK (8,2 s) | **1 OK** (8,6 s) |
| SQLite en serie (`php artisan test`) | — | **168 OK** (63,2 s) |
| MySQL en serie (`phpunit.mysql.xml`) | — | **169 OK**, 1 skip (119,2 s) |

Tests nuevos (27, más uno de medición):
- `HumoAccionesLivewireTest` (2). Recorre 23 escenarios con más de 100 pasos (`set`/`call`) y hace POST real a 22 pantallas × 4 perfiles. Compruebo que detecta un `findOrFail` reintroducido a propósito: lo reporta como `clientes.listado · paso 6 call editar → http_404 … (app/Livewire/Clientes/Listado.php:66)`.
- `EntornoConcurrenteTest` (2), `NuevaOt404Test` (7), `RegistroErroresTest` (11), `SistemaRegistroErroresTest` (5).
- `MedicionAccionesTest` (grupo `medicion`, fuera de la suite).

Ajustado: `NombreNormalizadoMigracionTest` calculaba el rollback con `--step=1/2`, como si su migración fuera la última. Ahora cuenta las migraciones posteriores. No se editó ninguna migración ya ejecutada.

`HumoRutasTest` está en verde con los 4 perfiles e incluye la ruta nueva `/panel/sistema/errores`: 200 superadmin, 403 admin y sin rol, login para el invitado.

## Verificación real contra Apache

- **Flujo completo de Nueva OT** como superadmin, 14 interacciones por la ruta real de update: buscar placa, clic fuera, alta rápida con convenio Avianca, marca, registrar, kilometraje, servicio fijo, servicio libre con precio, agregar y quitar otro servicio, técnico, asesor y guardar. **Las 17 peticiones dieron 200** según el `access_log`. Guardar devolvió un redirect a `/panel/ordenes/7/editar`. `laravel.log` quedó sin líneas nuevas.
- **Error provocado a propósito**, con una ruta temporal solo de local que ya se borró:
  - `GET /panel/_prueba-error` → 500 con `X-Codigo-Error: ERR-79CD25`.
  - Acción de Livewire con un parámetro inválido → 500 con `X-Codigo-Error: ERR-BE3836` (la cabecera que usa el toast).
  - Los dos aparecen en Sistema › Registro de errores. El detalle por la ruta real abre el modal con "Copiar detalle", las líneas propias resaltadas y 17 líneas de vendor plegadas. El contador del menú marca 2 al recalcular.
- Datos de prueba borrados con los modelos, así que la auditoría registra también el borrado: la OT-2026-0007 con sus líneas y estados, el vehículo ZZZ-9992, el cliente 1710034065, y el cliente 8 y el vehículo 9 de la reproducción. La BD de desarrollo quedó como al inicio: 6 OT, 5 clientes, 6 vehículos.
- **Quedan en `registros_error` 5 filas de ejemplo**, a propósito, para que veas la pantalla: ERR-C63C8B (404 del panel), ERR-1C58E9 (el 404 del endpoint con hash viejo, con componente y acción), ERR-8FC5A7 (404 de bots agregados), ERR-79CD25 y ERR-BE3836 (los provocados). Puedes marcarlas como resueltas o dejar que la purga las borre.
- `laravel.log`: entre los errores ajenos a los tests solo están la reproducción de la carrera (13:46, antes del arreglo) y los dos provocados a propósito.
- `npm run build` sin errores ni advertencias. No hay `dd()`, `dump()`, `ray()`, `console.log` ni rutas temporales (`git grep` vacío, `routes/web.php` igual que en HEAD).
- MySQL: `@@innodb_buffer_pool_size` = 1073741824 (1 GB). Siguen los 2 procesos `mysqld` del reporte anterior (PID 1984, 28 MB; PID 5700, 532 MB). No los toqué.

## Decisiones que tomé por mi cuenta

1. **Arreglo con `Env::disablePutenv()`** y no con `config:cache` (pondría los tests contra la BD de desarrollo) ni pasando Apache a FastCGI (está fuera del repo y exige reiniciar). En producción conviene PHP-FPM de todos modos.
2. **Índice `UNIQUE(huella_abierta)`** y no `(huella, resuelto_at)`: con NULL en los abiertos, ese índice no impide duplicados ni en MySQL ni en SQLite.
3. **Código `ERR-` + 6 hex de la huella** (no 4): menos colisiones, estable para el mismo error y se calcula sin consultar la BD.
4. **404 de bots en una sola fila agregada**, solo para visitantes sin sesión fuera de `/panel`, `/settings` y Livewire. Cuesta 1 upsert por petición; no los ignoré porque así se ven los escaneos.
5. **Contador del menú solo con `error`/`critical`** (si contara los 404 de bots estaría siempre encendido), cacheado 60 s. No se invalida con cada error nuevo para no sumar una escritura por error; sí al resolver o reabrir. El número lo pone Alpine desde un `<span>` fuera del marco persistente, porque `@persist` no se vuelve a dibujar.
6. **Escritura diferida al final de la petición** si hay una transacción abierta, para no quedar dentro de la que falló. En el flujo HTTP normal el handler corre cuando la transacción ya hizo rollback, así que se escribe en el momento.
7. **Archivo:línea de un error que nace en vendor** = la primera línea del proyecto que llamó (sin contar `tests/`, `public/index.php` ni `artisan`). Así `findOrFail` apunta al componente y no a `Builder.php`.
8. **`RegistroError` sin el trait `Auditable`**: se escribe con un upsert, sin eventos, y auditar cada error duplicaría la escritura. Lo que hace una persona (resolver, reabrir, exportar) sí se audita.
9. **El ítem de menú "Logs" pasa a "Registro de errores"**, con contador, y el visor de archivos queda como pestaña "Archivos de log". La ruta `sistema.logs` se mantiene y el ítem sigue marcado en esa pestaña (`data-activo-tambien`).
10. **Ficha del vehículo**: deja `abort_unless(…, 404)` en `render()` solo como red de seguridad del montaje. La ficha no tiene acciones y en una petición de Livewire reutiliza el vehículo de la ruta.
11. **En local con `APP_DEBUG=true`**, un 500 de una página muestra la pantalla de depuración de Laravel, no nuestra página 500 (lleva igual la cabecera con el código). Nuestra página 500 se ve con `APP_DEBUG=false`. Las de 403 y 404 se ven siempre.
12. **Pint** reformateó al pasar archivos ajenos (auth, `tests/Pest.php`, `bootstrap/providers.php`, cachés de `bootstrap/cache`). Los revertí y regeneré las cachés; no entraron en ningún commit.
13. **`Livewire::test` en Livewire 4 pasa por el endpoint real**: un 404 en una acción no lanza, responde. Por eso el humo de acciones detecta los fallos por la variación del registro de errores en cada paso.

## Pendientes y riesgos

- **El scheduler no está activo**: la purga programada no corre hasta crear la tarea en Windows (pasos en `routes/console.php` y en `docs/ARQUITECTURA.md` §8.9). Mientras tanto se puede correr a mano `php artisan errores:purgar`.
- **Toast probado solo por HTTP**: la cabecera y el código del bundle están verificados, pero sin navegador automático (Edge bloqueado) no vi el toast en pantalla. Está en la lista de abajo.
- En un 404 de una ruta que no existe no se sabe el usuario: Laravel no inicia la sesión. Aceptado; abrir una sesión para cada bot costaría más.
- La petición diferida de Auditoría devuelve 68 KB: propuesto bajar la página a 25 filas.
- Inventario y Facturación: no se tocaron. No encontré nada que reportar ahí (Inventario sigue vacío).
- Los 2 procesos `mysqld` siguen ahí; con reiniciar MySQL desde Laragon debería quedar uno.

## Qué revisar a mano en el navegador

1. **Nueva OT** con Debugbar abierto: alta rápida con convenio, líneas, técnico, guardar. Ningún modal. En Debugbar, los clics dentro del modal ya no generan peticiones.
2. **El toast**: abre Sistema › Registro de errores en una pestaña y, en otra, cierra la sesión. Vuelve a la primera y haz clic en "Detalle": debe salir el toast "Su sesión expiró. Vuelva a iniciar sesión." con el enlace, no el modal de Livewire (el token CSRF cambió: 419).
3. **Sistema › Registro de errores**: las 5 filas de ejemplo, el contador rojo en el menú (ERR-79CD25 y ERR-BE3836), el detalle con la traza plegada, "Copiar detalle", "Marcar resuelto" (el contador baja), "Exportar PDF" y la pestaña "Archivos de log".
4. **Páginas de error**: `/panel/no-existe` (404 con código y "Volver al panel") y, como admin, `/panel/sistema/errores` (403).
5. Si quieres ver el modal de detalle de Livewire en local en vez del toast: `TALLER_ERRORES_MODAL_LOCAL=true` en `.env`.
