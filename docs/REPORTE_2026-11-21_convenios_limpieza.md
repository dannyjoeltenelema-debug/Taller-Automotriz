# Reporte 2026-11-21: nombre único de convenio, retiro de empresas de demo y buffer de MySQL

Rama `feature/convenios-limpieza`, creada desde `feature/empresas-colaboradoras` (commit `38973aa`). Sin push, sin PR y sin merge.

## Resumen

1. Ya no se puede repetir el nombre de una empresa colaboradora, aunque cambien mayúsculas, tildes o espacios. Lo garantiza la columna `nombre_normalizado` con índice UNIQUE, que incluye las eliminadas. La pantalla muestra el error en español, y si dos usuarios guardan a la vez tampoco hay error 500.
2. Si el nombre pertenece a una empresa eliminada, el mensaje pide al superadmin que la restaure. Restaurar nunca choca con otra.
3. Las 2 empresas de demo se eliminaron en desarrollo (soft delete) con el mismo servicio que usa la pantalla. Sus 3 clientes pasaron a "No aplica" y las 4 OT de esos clientes no cambiaron. Ningún seeder las crea.
4. MySQL tiene ahora `innodb_buffer_pool_size=1G` en `my.ini` (con respaldo) y aplicado en caliente. Con una BD tan pequeña la diferencia no se nota.
5. Las suites pasan en paralelo y en serie, en SQLite y en MySQL. La prueba real contra Apache también salió bien.

## Rama y commits

| Hash | Mensaje |
|---|---|
| `2aa6f29` | Hace único el nombre de empresa colaboradora sin importar mayúsculas, tildes ni espacios |
| `4525e0a` | Documenta el nombre único normalizado de convenios, el retiro de las empresas de demo y el buffer de MySQL |
| (este) | Agrega el reporte de la sesión de limpieza de convenios |

No hubo commits del paso 3 (no cambió ningún archivo: los seeders ya estaban limpios) ni del paso 4 (`my.ini` está fuera del repo).

**Cómo revertir:**
- Descartar la rama: `git checkout feature/empresas-colaboradoras; git branch -D feature/convenios-limpieza`. Antes conviene deshacer la migración en tu BD: `php artisan migrate:rollback --step=1`.
- Revertir solo el nombre único: `php artisan migrate:rollback --step=1` y luego `git revert 2aa6f29`.

## Migración nueva: `2026_11_25_000001_add_nombre_normalizado_to_empresas_colaboradoras`

`up()`:
1. Lee todas las filas, incluidas las eliminadas, y busca duplicados por nombre normalizado. **Lo hace antes de cualquier ALTER**: en MySQL el DDL no es transaccional, y si la migración fallara a medias quedaría la columna creada y no se podría reintentar. Si hay duplicados, lanza una excepción con la lista (`«AVIANCA»: id 3 "Avianca", id 16 " avianca " (eliminada)`) y no fusiona ni borra nada.
2. Agrega `nombre_normalizado` (`varchar(150)`, nullable) después de `nombre`.
3. Rellena la columna fila por fila con `NombreNormalizado::de()` usando `DB::table`, dentro de una transacción.
4. Cambia la columna a NOT NULL y crea el UNIQUE `empresas_colaboradoras_nombre_normalizado_unique`.

`down()`: borra el índice y luego la columna. No toca los nombres.

Si algún día falla por duplicados: renombra o fusiona a mano las filas que lista el mensaje (moviendo antes sus clientes a la que se queda) y vuelve a correr `php artisan migrate`.

Normalización (`app/Support/NombreNormalizado.php`, el único lugar con esta lógica):
- `limpio()`: trim y espacios internos colapsados a uno. Es lo que se guarda en `nombre`.
- `de()`: `limpio()`, luego sin tildes (`Str::ascii`) y en mayúsculas. Ejemplo: `"  Colegio   Fernández Madrid "` → `COLEGIO FERNANDEZ MADRID`.

El modelo calcula ambas en el evento `saving`. La columna no se muestra en ninguna pantalla y no se audita.

## Empresas antes y después (BD `taller_automotriz`)

`SELECT id, nombre, porcentaje_descuento, deleted_at FROM empresas_colaboradoras`

| id | nombre | % | deleted_at antes | deleted_at después |
|---:|---|---:|---|---|
| 1 | Corporación Petroandina S.A. | 10.00 | NULL | **2026-11-21 12:54:24** |
| 2 | Cooperativa de Taxis Pichincha Unidos | 15.00 | NULL | **2026-11-21 12:54:24** |
| 3–15 | Las 13 reales (Avianca … CFN) | 0.00 | NULL | NULL |

Después de migrar, las 15 filas tienen `nombre_normalizado` (por ejemplo `CORPORACION PETROANDINA S.A.`, `COOPERATIVA DE TAXIS PICHINCHA UNIDOS`, `AVIANCA`, `COLEGIO FERNANDEZ MADRID`) y no hubo duplicados.

**Clientes vinculados a las 2 de demo:**

| id | nombres | documento | empresa antes | empresa después |
|---:|---|---|---:|---|
| 2 | Ana Lucía Torres Villacís | 0912345675 | 1 | NULL ("No aplica") |
| 3 | Transportes Andinos S.A. | 1791234567001 | 2 | NULL |
| 4 | Roberto Vásquez Mora | 1713579132 | 2 | NULL |

Auditoría: se agregaron 2 filas, `eliminado` sobre `App\Models\EmpresaColaboradora` con ids 1 y 2, `user_id = 1` (superadmin). La tabla pasó de 7 a 9 filas. Después la prueba contra Apache sumó 1 `login` del admin.

Caché de catálogos: en un proceso nuevo, `Catalogos::convenios()` devuelve 13 empresas y ninguna de demo. El selector del registro rápido en Apache muestra "No aplica" más las 13.

## Las OT de esos clientes no cambiaron

| OT | cliente | subtotal | descuento | IVA % | total antes | total después |
|---|---:|---:|---:|---:|---:|---:|
| OT-2026-0003 | 3 | 110.00 | 16.50 | 15.00 | 107.53 | 107.53 |
| OT-2026-0004 | 2 | 75.00 | 7.50 | 15.00 | 77.63 | 77.63 |
| OT-2026-0005 | 3 | 105.00 | 15.75 | 15.00 | 102.64 | 102.64 |
| OT-2026-0006 | 4 | 43.00 | 6.45 | 15.00 | 42.03 | 42.03 |

Las cuatro son idénticas en subtotal, descuento, IVA y total. Las OT nuevas de estos clientes saldrán sin descuento.

## Respaldo previo

- Archivo: `storage/app/respaldos/convenios-2026-11-21_124903.sql` (9,3 KB). Contiene `mysqldump --single-transaction` de `empresas_colaboradoras`, `clientes` y `auditorias`, tomado antes de la migración y del borrado.
- Ya estaba ignorado por git: `storage/app/.gitignore` ignora todo `storage/app/*`. Se comprobó con `git check-ignore`, así que no hizo falta tocar `.gitignore`.
- Restaurar: el respaldo tiene el esquema de **antes** de la migración, sin `nombre_normalizado`. Por eso primero se deshace la migración y después se carga:
  ```
  php artisan migrate:rollback --step=1
  C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe -uroot -P3307 -h127.0.0.1 taller_automotriz < storage\app\respaldos\convenios-2026-11-21_124903.sql
  ```
  En PowerShell la redirección `<` no existe: usa `Get-Content ... | mysql ...` o `cmd /c "mysql ... < archivo"`. Para deshacer solo el borrado de las 2 de demo no hace falta el respaldo: se restauran desde *Sistema > Registros eliminados*. Eso sí, los clientes no se vuelven a vincular solos.

## MySQL: `my.ini`

- `SELECT @@basedir, @@datadir, @@innodb_buffer_pool_size, @@version` devolvió `C:\laragon\bin\mysql\mysql-8.4.3-winx64\`, `C:\laragon\data\mysql-8.4\`, `134217728` (128 MB) y `8.4.3`.
- Archivo que se lee: `mysqld --verbose --help` lista `C:\WINDOWS\my.ini`, `C:\WINDOWS\my.cnf`, `C:\my.ini`, `C:\my.cnf`, `<basedir>\my.ini` y `<basedir>\my.cnf`. Solo existe **`C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini`**. El proceso arranca sin `--defaults-file` ni `--port`, y aun así escucha en 3307: ese `port=3307` sale de este archivo.
- Respaldo: `C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini.bak-2026-11-21`.
- Diff (se conservaron los finales CRLF; solo se agregó una línea):
  ```diff
   secure-file-priv=""
   explicit_defaults_for_timestamp=1
  +innodb_buffer_pool_size=1G

   [mysqldump]
  ```
- `SET GLOBAL innodb_buffer_pool_size = 1073741824;` **funcionó**: `SELECT @@innodb_buffer_pool_size` devuelve `1073741824`. No se usó `SET PERSIST`.
- Hay 2 procesos `mysqld.exe` (PID 1984 y 5700) con la misma línea de comandos, pero solo el 5700 escucha en 3307. El 1984 parece un resto de un arranque anterior. No lo toqué. Al reiniciar desde Laragon debería quedar uno solo.

**Pasos que te tocan:**
1. Laragon → **Detener todo** → **Iniciar todo** (o clic derecho en Laragon → MySQL → Reiniciar).
2. Verificar: `SELECT @@innodb_buffer_pool_size;` debe dar `1073741824`.
3. Volver atrás: copiar `my.ini.bak-2026-11-21` sobre `my.ini` y reiniciar MySQL.

## Tiempos de tests y rendimiento, antes y después del buffer

Suites:

| Corrida | Línea base (128 MB, 126 tests) | Final (1 GB, 141/142 tests) |
|---|---:|---:|
| `composer test:rapido` (SQLite, 3 procesos) | 24,7 s | 23,5 s |
| `composer test:mysql`, parte paralela | 40,1 s | 47,1 s / 46,9 s / 50,7 s |
| `composer test:serie` (grupo `mysql`) | 8,5 s | 8,3–8,5 s |
| SQLite en serie (`php artisan test`) | — | 49,7 s |
| MySQL en serie (`phpunit.mysql.xml`) | — | 101,8 s |

Para medir solo el efecto del buffer hice un A/B con el mismo código (141 tests), cambiando el buffer en caliente:

| | 128 MB | 1 GB |
|---|---:|---:|
| `test:mysql`, parte paralela | 47,0 s | 46,9 s y 50,7 s |
| `test:serie` | 8,6 s | 8,3 s y 8,4 s |

La parte paralela pasó de 40 a 47 s entre la línea base y el final porque se sumaron 15 tests, entre ellos `NombreNormalizadoMigracionTest`, que hace `migrate:fresh` y rollback reales en MySQL. No es efecto del buffer.

Tiempo por pantalla en MySQL (`MedicionPantallasTest` con `phpunit.mysql.xml`, mediana de 21 cargas, `DEBUGBAR_ENABLED=false`; archivos `storage/app/medicion/mysql-buffer-128M.md` y `mysql-buffer-1G.md`):

| Pantalla | Consultas | ms con 128 MB | ms con 1 GB |
|---|---:|---:|---:|
| Órdenes (listado) | 8 | 21.6 | 21.6 |
| Nueva OT | 0 | 23.8 | 23.7 |
| Editar OT | 9 | 36.9 | 36.8 |
| Vehículos | 5 | 17.1 | 16.8 |
| Ficha vehículo | 7 | 18.6 | 18.3 |
| Clientes | 3 | 16.9 | 16.7 |
| Empresas colaboradoras | 2 | 13.4 | 13.5 |
| Citas | 6 | 19.4 | 19.9 |
| Catálogos | 1 | 13.4 | 13.4 |
| Usuarios | 4 | 16.8 | 16.3 |
| Eliminados | 1 | 10.2 | 10.1 |
| Portal · Vehículo (QR) | 3 | 18.7 | 18.9 |

**No hay diferencia visible.** Todas las pantallas quedan dentro de ±0,5 ms, que es ruido. Es lo esperable: la BD de desarrollo cabe entera en los 128 MB. El buffer grande ayuda cuando los datos crecen y ya no caben en memoria.

Consultas: la pantalla de Empresas colaboradoras sigue en **2** al abrir. Guardar agrega 1 consulta (la verificación del nombre con `withTrashed`) más el INSERT o UPDATE y la auditoría de siempre.

## Tests

Final: **141 en SQLite** (paralelo y serie) y **142 en MySQL** en serie, todos en verde. En MySQL hay 1 skip que ya existía en la línea base. `HumoRutasTest` está en verde con los 4 perfiles; no hay rutas nuevas.

Nuevos:
- `ConveniosNombreUnicoTest` (13 casos):
  - No se pueden crear `avianca`, ` AVIANCA `, `Avianca  `, `  aVIÁNCA`.
  - "Colegio Fernández Madrid" choca con "Colegio Fernandez Madrid".
  - Editar sin cambiar el nombre no da error; cambiar solo las mayúsculas del propio nombre tampoco.
  - Editar al nombre de otra empresa da error.
  - Un nombre eliminado muestra el mensaje de "pide restaurar". Restaurar desde Sistema mantiene una sola fila.
  - El índice rechaza un INSERT directo duplicado.
  - Una carrera simulada termina en error de validación y no en 500.
  - Al crear, se guarda el nombre limpio y `nombre_normalizado` no entra en la auditoría.
- `NombreNormalizadoMigracionTest` (usa `DatabaseMigrations`):
  - Una BD nueva deja las 13 con `nombre_normalizado` correcto. `migrate:rollback --step=2` y luego `migrate` da el mismo resultado.
  - Con duplicados previos, la migración se detiene con un mensaje claro y el esquema queda intacto.
- Además, `migrate:fresh` manual en `taller_automotriz_test`: las 13 quedaron con su valor. También se probó `rollback --step=1` y `migrate`.

Ajustado: en `EmpresasColaboradorasInicialesTest::test_down_no_borra_…` quité la segunda mitad, que volvía a correr `up()` de la migración de datos después de `down()`. Esa migración no se edita e inserta sin `nombre_normalizado`, así que fuera de su orden natural choca con el NOT NULL. El recorrido real (rollback de ambas y migrate) lo cubre ahora `NombreNormalizadoMigracionTest`.

## Decisiones que tomé por mi cuenta

1. **Verificar duplicados antes del primer ALTER**, no después de rellenar como decía el prompt. El resultado es el mismo y, si falla, el esquema queda intacto y se puede reintentar.
2. **La validación usa una regla propia (closure) y no `Rule::unique`.** Hace la misma consulta (`withTrashed`, ignora el propio id) y además distingue si la empresa que choca está activa o eliminada, sin una segunda consulta.
3. **Carrera entre dos guardados**: solo convierto en error de validación la violación 23000 cuyo mensaje menciona `nombre_normalizado`. Cualquier otra excepción se vuelve a lanzar.
4. **`nombre_normalizado` no se audita** (`$auditarExcluir`): es un dato derivado de `nombre` y solo agregaría ruido.
5. **Paso 3.1 sin cambios**: los seeders y factories ya no mencionaban las 2 empresas de demo desde el Prompt 4 (`DemoOperacionSeeder` vincula a Ana con Avianca, a Transportes Andinos con PICHINCHA y a Roberto con DEPRATI; Juan y Comercial El Ejido quedan en "No aplica"). Lo confirmé con grep.
6. **Borrado en desarrollo con `php artisan tinker --execute`** como superadmin (id 1, cédula 1729057412). No quedó ningún comando temporal en el repo.
7. **Antes/después del buffer**: como `RendimientoConsultasTest` solo cuenta consultas y no genera tabla, usé `MedicionPantallasTest` contra MySQL en un A/B con el mismo código.
8. **Longitud de 150** en `nombre_normalizado`, igual que `nombre`. `Str::ascii` puede alargar algunos caracteres raros (por ejemplo `ß` → `ss`), pero con nombres de empresas reales es despreciable.

## Pendientes

- **Reiniciar MySQL** desde Laragon (ver arriba). Así también queda un solo proceso `mysqld`.
- La migración de datos `2026_11_24_000001` ya no se puede volver a correr sola fuera de su orden: no se edita, porque ya está aplicada.
- Siguen abiertos del reporte anterior: porcentajes reales de cada convenio (hoy todos en 0 %), reinicio de Apache para OPcache si aún no lo hiciste, y el bundle CSS de Flux.

## Qué revisar a mano en el navegador

1. Reinicia MySQL y comprueba que `SELECT @@innodb_buffer_pool_size;` da `1073741824`.
2. **Empresas colaboradoras → Nueva**: escribe ` avianca ` y después `Colegio Fernández Madrid`. Las dos deben dar el error en rojo y el modal debe quedarse abierto.
3. **Editar Avianca**: cambia solo el porcentaje y guarda. No debe haber error.
4. **Sistema › Registros eliminados**: aparecen Petroandina y Taxis Pichincha Unidos. **No las restaures**, salvo que quieras probar y volver a eliminarlas.
5. **Nueva OT → Registrar cliente nuevo**: el selector muestra "No aplica" y las 13, sin las de demo.
6. **Clientes**: Ana Lucía, Transportes Andinos y Roberto aparecen en "No aplica", y sus OT conservan los totales de la tabla de arriba.
