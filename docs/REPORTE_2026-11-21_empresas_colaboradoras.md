# Reporte 2026-11-21: empresas colaboradoras, selector en registro rápido, optimización y núcleos

Rama `feature/empresas-colaboradoras` (sale de `feature/panel-sistema`, commit `75803d0`). Sin push, sin PR, sin merge.

## Resumen

1. Las 13 empresas colaboradoras reales las crea una **migración de datos** con 0 %: no se duplican nunca y no pisan lo que el admin cambie. Ya están en la BD de desarrollo.
2. El registro rápido de la OT tiene el selector de convenio ("No aplica" por defecto). Es un componente único, `<x-selector-convenio>`, que también usa Clientes. Si el cliente ya existe, su convenio se muestra de solo lectura.
3. Optimización medida: Nueva OT baja de 2 a 0 consultas, Catálogos de 4 a 1, Clientes de 4 a 3 y Auditoría abre con 0 consultas y 9,5 KB (antes 3 y 72 KB) gracias a `#[Lazy]`. Ninguna pantalla empeora.
4. Tests en paralelo con paratest 7.8.6 y 3 procesos: SQLite pasa de ~48 s a ~25 s y MySQL de ~86 s a ~51 s.
5. OPcache estaba **apagado** en Apache. Quedó activado en `php.ini` (con respaldo). **Falta que reinicies Apache.**

## Commits (rama `feature/empresas-colaboradoras`)

| Hash | Mensaje |
|---|---|
| `885c262` | Crea las 13 empresas colaboradoras reales con una migración de datos |
| `50594fb` | Agrega brianium/paratest 7.8.6 como dependencia de desarrollo |
| `99204ad` | Agrega selector de convenio reutilizable en el registro rápido y en Clientes |
| `404e11c` | Reduce consultas: nueva OT sin consultas vacías, catálogos por pestaña y convenios desde caché |
| `096844d` | Carga diferida de Auditoría y entrada de página con fundido y 4 px |
| `8683466` | Agrega test de invalidación de caché por catálogo (convenios, checklist, técnicos) |
| `4f28cbc` | Agrega atajos de tests en paralelo: test:rapido, test:mysql y test:serie |
| `26d93d7` | Usa font-display swap en la fuente de los layouts heredados |
| `2b5f01b` | Documenta empresas colaboradoras, selector de convenio, tests en paralelo y OPcache |
| `725ab65` | Excluye también el grupo medicion del paralelo en MySQL |
| `27f4ec3` | Aplica Pint a Catalogos y a la migración de empresas colaboradoras |
| (este) | Agrega el reporte de la sesión |

**Cómo revertir:** la rama no está integrada en ningún lado. Para descartarla entera: `git checkout feature/panel-sistema; git branch -D feature/empresas-colaboradoras`. Para revertir un paso: `git revert <hash>`.
- Si ya corriste la migración y quieres quitar las empresas: `php artisan migrate:rollback --step=1` ejecuta su `down()`, que es conservador (ver abajo).
- Quitar paratest: `git revert 50594fb 4f28cbc` y después `composer install`.

## Migraciones nuevas

| Migración | up() | down() |
|---|---|---|
| `2026_11_24_000001_insertar_empresas_colaboradoras_iniciales` | En una transacción y con el query builder. Por cada nombre de la lista, compara con TRIM y sin distinguir mayúsculas contra **todas** las filas, también las eliminadas (soft delete). Si ya existe, no la toca: no cambia el porcentaje ni la restaura. Si no existe, la inserta con 0 %. Al final invalida la caché de catálogos. | Borra solo las de la lista que siguen intactas: 0 %, sin RUC, contacto ni teléfono, sin clientes, sin eliminar, con `created_at = updated_at` y sin auditoría. Las demás se quedan y deja el motivo en `laravel.log` (warning). |

No hay migraciones de esquema ni índices nuevos. `EXPLAIN` en MySQL confirmó que `clientes.empresa_colaboradora_id` ya tiene índice (lo crea la FK: tipo `ref`). Las búsquedas por `nombres` y `placa` usan sus índices. `empresas_colaboradoras` se recorre completa solo al reconstruir la caché (15 filas), así que no necesita índice.

## Las 13 empresas en la BD de desarrollo (`taller_automotriz`)

`SELECT id, nombre, porcentaje_descuento, deleted_at FROM empresas_colaboradoras ORDER BY id`. Se agruparon por `LOWER(TRIM(nombre))` y no hay duplicados.

| id | nombre | % |
|---:|---|---:|
| 3 | Avianca | 0.00 |
| 4 | Colegio Fernandez Madrid | 0.00 |
| 5 | ALAMBREC | 0.00 |
| 6 | Canada School LIEDNEL | 0.00 |
| 7 | AGRIPAC | 0.00 |
| 8 | Foot Print LIEDNEL | 0.00 |
| 9 | DEPRATI | 0.00 |
| 10 | QUIFATEX | 0.00 |
| 11 | PICHINCHA | 0.00 |
| 12 | LEVAPAN | 0.00 |
| 13 | Amable Arauz | 0.00 |
| 14 | Hauwei | 0.00 |
| 15 | CFN | 0.00 |

**Empresas de demo que ya había (no se borraron; decide el admin desde Empresas colaboradoras):**

| id | nombre | % | clientes vinculados |
|---:|---|---:|---|
| 1 | Corporación Petroandina S.A. | 10.00 | Ana Lucía Torres Villacís (id 2) |
| 2 | Cooperativa de Taxis Pichincha Unidos | 15.00 | Transportes Andinos S.A. (id 3), Roberto Vásquez Mora (id 4) |

"Cooperativa de Taxis Pichincha Unidos" y "PICHINCHA" no tienen el mismo nombre, así que la migración creó PICHINCHA aparte. Es lo correcto según la regla de comparación por nombre.

Seeders: `CatalogosSeeder` ya no crea convenios. `DemoOperacionSeeder` vincula a Ana con Avianca, a Transportes Andinos con PICHINCHA y a Roberto con DEPRATI (buscándolas por nombre). Juan y Comercial El Ejido quedan en "No aplica". **Ningún seeder cambia porcentajes**, así que en una BD nueva el descuento de demo es 0 % hasta que el admin asigne un porcentaje.

## Registro rápido

Archivos: `resources/views/components/selector-convenio.blade.php` (nuevo), `lang/es/convenios.php` (nuevo), `lang/es/validation.php` (mensaje `exists`), `app/Livewire/Ordenes/Formulario.php`, `resources/views/livewire/ordenes/formulario.blade.php`, `app/Livewire/Clientes/Listado.php` (`?editar=ID`), `resources/views/livewire/clientes/listado.blade.php`.

Cómo se ve, en el modal "Registro Rápido de Cliente y Vehículo":

```
Documento *        [Cédula ▾] [1715550008        ]
Nombre / Razón social *  [...........................]
Teléfono WhatsApp *  [....]    Correo (opcional) [....]
Dirección (opcional) [...............................]
Empresa colaboradora / Descuento
[ No aplica                                       ▾ ]
   Avianca — 0 %
   AGRIPAC — 0 %  …  (orden alfabético, sin eliminadas)
```

- El documento ahora va **primero** y usa `wire:model.blur`. Al salir del campo, si ya existe un cliente con ese documento, se ocultan sus datos y aparece: "Ya existe un cliente con este documento: Ana Lucía Torres Villacís. El vehículo se registrará a su nombre…", más el convenio en una caja de solo lectura (`Avianca — 0 %`) con el enlace "Editar cliente" (`wire:navigate` a `/panel/clientes?editar=ID`).
- En "Agregar vehículo a …" (cliente ya elegido) también se muestra su convenio de solo lectura.
- El select usa `wire:model` sin `.live`, lleva `wire:key` en cada `<option>` y lee de `Catalogos::convenios()` (caché). La validación es `nullable` + `Rule::exists(...)->whereNull('deleted_at')`.

## Rendimiento por pantalla (antes → después)

Medido con `MedicionPantallasTest` (`DEBUGBAR_ENABLED=false`, SQLite en memoria, mediana de 21 cargas en caliente). Archivos: `storage/app/medicion/antes.md` y `despues.md`.

| Pantalla | Consultas | ms | HTML KB | Livewire KB |
|---|---:|---:|---:|---:|
| Órdenes (listado) | 8 → 8 | 22.5 → 16.9 | 18.1 → 18.1 | 0.7 → 0.7 |
| **Nueva OT** | **2 → 0** | 29.8 → 22.6 | 27.5 → 27.6 | 2.9 → 2.9 |
| Editar OT | 9 → 9 | 37.1 → 30.0 | 29.8 → 29.8 | 2.3 → 2.3 |
| Vehículos (listado) | 5 → 5 | 17.0 → 13.6 | 13.8 → 13.8 | 0.6 → 0.6 |
| Nuevo vehículo | 1 → 1 | 18.3 → 14.6 | 13.1 → 13.1 | 1.0 → 1.0 |
| Ficha vehículo | 7 → 7 | 17.0 → 13.9 | 10.7 → 10.7 | 0.6 → 0.6 |
| Editar vehículo | 4 → 4 | 20.3 → 16.6 | 13.3 → 13.3 | 1.1 → 1.1 |
| **Clientes** | **4 → 3** | 17.8 → 14.5 | 14.9 → 14.8 | 0.9 → 0.9 |
| Empresas colaboradoras | 2 → 2 | 13.2 → 11.6 | 9.1 → 16.1 | 0.8 → 0.8 |
| Citas | 6 → 6 | 19.2 → 15.6 | 14.3 → 14.3 | 0.7 → 0.7 |
| Empleados | 5 → 5 | 17.9 → 13.7 | 12.4 → 12.4 | 0.8 → 0.8 |
| **Catálogos** | **4 → 1** | 18.8 → 12.1 | 15.0 → 15.1 | 0.8 → 0.8 |
| Datos del taller | 0 → 0 | 11.0 → 8.5 | 9.8 → 9.8 | 0.9 → 0.9 |
| Mi perfil | 0 → 0 | 75.6 → 55.5 | 28.4 → 28.5 | 2.0 → 2.0 |
| **Auditoría** | **3 → 0** (+3 en la carga diferida) | 33.8 → 8.5 | **72.4 → 9.5** | 0.8 → 0.8 |
| Usuarios | 4 → 4 | 17.1 → 13.7 | 12.8 → 12.8 | 0.8 → 0.8 |
| Sesiones | 0 → 0 | 11.8 → 8.4 | 8.3 → 8.3 | 0.6 → 0.6 |
| Eliminados | 1 → 1 | 12.3 → 9.1 | 8.7 → 8.7 | 0.6 → 0.6 |
| Estado | 0 → 0 | 11.6 → 8.1 | 8.4 → 8.4 | 0.5 → 0.5 |
| Logs | 0 → 0 | 10.3 → 8.5 | 8.9 → 8.9 | 0.6 → 0.6 |
| Portal · Inicio | 0 → 0 | 8.8 → 6.9 | 3.9 → 3.9 | 0.6 → 0.6 |
| Portal · Vehículo (QR) | 3 → 3 | 20.4 → 16.0 | 9.8 → 9.8 | 0.9 → 0.9 |

Cómo leer la tabla:
- **Los ms bajan ~20 % en todas las pantallas, incluso en las que no se tocaron.** Esa baja general es variación de la máquina entre corridas, no una mejora del código. Las mejoras reales son las consultas y el HTML de las filas en negrita.
- **Empresas colaboradoras**: el HTML sube de 9,1 a 16,1 KB porque ahora lista 15 empresas en vez de 2. Son datos, no una regresión, y las consultas siguen en 2.
- **Ficha vehículo**: sigue en 7 porque el vehículo medido es de un cliente sin convenio. Con convenio ahorra 1 consulta (antes cargaba la empresa con un eager load; ahora sale de la caché).
- **Sin mejora y por qué**: Órdenes (8) y Editar OT (9) ya cargan solo columnas necesarias con eager loading y sin N+1. Bajar más exigiría joins que complican el código para ahorrar menos de 1 ms. Vehículos, Citas, Empleados y Usuarios están en 4–6 consultas por la paginación (count + página + relaciones).
- **#[Lazy] que no se aplicó**: las tarjetas del listado de Órdenes (1 consulta agrupada + 1 count) y el historial del vehículo (2 consultas) tardan menos de 1 ms. Hacerlos lazy agregaría una segunda petición, sería más lento en total. Sí se aplicó en Auditoría, Estado y Logs.

Qué más se revisó: `wire:navigate` está en todos los enlaces internos, `@persist('marco-panel')` está activo, los buscadores usan `debounce.300ms`, y los `.live` que quedan son selects, fechas y radios (un evento por cambio). Se agregó `wire:key` en las pestañas de Catálogos y en las placas del desplegable de búsqueda de la OT. Las vistas no hacen consultas. Hay un test de invalidación de caché por catálogo: convenios (alta, edición, baja y restauración), checklist y técnicos; servicios, marcas, sedes y empresa ya estaban cubiertos.

**Assets** (`npm run build`, 3,7 s en total y 1,3 s de Vite, sin advertencias): CSS 338 KB (40 KB gzip), JS 1,7 KB. El CSS pesa por `flux.css` y el escaneo de los stubs de Flux, que solo usan "Mi perfil" y los layouts heredados. Ver Pendientes.

## Animaciones

Todo está en `resources/css/movimiento.css`. No se creó un sistema nuevo:
- **Al abrir una página** (panel y ahora también el portal): fundido + 4 px hacia arriba en 160 ms ease-out (`.pagina-entra`, keyframe `mov-entra-pagina`). Ocurre una vez; Livewire no lo repite al actualizar porque reutiliza el mismo elemento. Con `prefers-reduced-motion` es solo fundido.
- **Bloque lazy al reemplazar el skeleton** (Auditoría, Estado, Logs): solo fundido (`anim-aparece`).
- Modales, dropdowns y toasts ya cumplían (fondo fade, panel fade + escala 0.98 → 1, 4 px). El select de convenio es nativo, así que no necesita animación.
- `MovimientoCssTest` sigue en verde: solo opacity y transform, duraciones de 120–250 ms, nada prohibido.

## Tiempos de la suite

| Corrida | SQLite | MySQL (3307) |
|---|---:|---:|
| Serie, línea base (110 / 111 tests) | 63,9 s | 93,0 s |
| Serie, final (126 / 127 tests) | 47,6 s | 85,6 s |
| Paralelo 2 procesos | 37,4 s | 49,5 s |
| Paralelo 3 procesos | 23,2 / 25,2 / 31,2 s (prom. 26,5) | **42,1 s** |
| Paralelo 4 procesos | 28,8 / 31,4 / 26,0 s (prom. 28,7) | 53,1 s |
| Grupo `mysql` en serie (concurrencia del código OT) | — | 8,6 s |

**Quedó configurado en 3 procesos.** En MySQL es claramente el más rápido: con 4, los procesos de PHP compiten con el propio MySQL en la misma máquina de 4 núcleos. En SQLite, 3 y 4 empatan dentro del ruido, y 3 deja un núcleo libre para el editor y el sistema.

Atajos (en `composer.json`, documentados en `CLAUDE.md`):
- `composer test:rapido`: SQLite en paralelo.
- `composer test:mysql`: MySQL en paralelo (sin los grupos `mysql` ni `medicion`) y después `test:serie`.
- `composer test:serie`: solo el grupo `mysql`.

Paralelo en MySQL: el usuario `root` de Laragon puede crear BD. Laravel creó `taller_automotriz_test_test_1…4`. No hizo falta `ParallelTesting::setUpTestDatabase`, porque cada test siembra con `RefreshDatabase` + `seed()` (las 13 empresas vienen de la migración).

Instalación de paratest: con `^7.8` Composer eligió 7.8.0, que **no funciona** con PHPUnit 11.5.58 (llama a `wasSuccessfulIgnoringPhpunitWarnings()`, que no existe). Se fijó `^7.8.6` (pide PHPUnit `^11.5.56`). `composer.lock` solo agrega `brianium/paratest` v7.8.6, `fidry/cpu-core-counter` 1.4.1 y `jean85/pretty-package-versions` 2.1.1; ningún otro paquete cambió de versión.

## OPcache

| | Antes | Después |
|---|---|---|
| Estado en Apache (mod_php 8.3.36) | **Inactivo** (`;zend_extension=opcache` comentado) | Activo tras reiniciar Apache |
| Valores | Por defecto | `memory_consumption=256`, `interned_strings_buffer=16`, `max_accelerated_files=20000`, `validate_timestamps=1`, `revalidate_freq=0`, `realpath_cache_size=4096K`, `realpath_cache_ttl=600` (antes 120). JIT sin activar. |

- `php.ini` (lo usan Apache y la CLI): `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.ini`. Se confirmó con un `phpinfo` temporal servido por Apache (`sapi=apache2handler`) y se borró enseguida.
- Respaldo: `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.ini.bak-2026-11-21`. Cambiaron exactamente 9 líneas y se conservaron los finales de línea CRLF.
- **Te toca: reiniciar Apache desde Laragon** (Menú › Apache › Reload, o Stop All / Start All). Después verifica en un `phpinfo()` que "Zend OPcache" diga "Up and Running".
- La configuración de producción está aparte en `docs/RENDIMIENTO_PHP.md` (`validate_timestamps=0`, `php artisan optimize`, `composer install --no-dev --optimize-autoloader`, debugbar apagado). No se aplicó.

Apache y MySQL: solo se anotaron, no se cambiaron.
- Apache corre con `mpm_winnt` sin `httpd-mpm.conf`, así que usa 64 hilos por defecto. Está bien así.
- MySQL tiene `innodb_buffer_pool_size = 128 MB`. Lo recomendado para 24 GB en desarrollo es 1–2 GB; hoy no se nota porque la BD es pequeña.

## Qué aceleran los núcleos y qué no

- **No aceleran** una página individual. PHP atiende cada petición en un solo hilo, así que una pantalla tarda lo mismo con 1 o con 4 núcleos. Lo que la hace rápida es tener menos consultas, la caché de catálogos, OPcache (la mayor ganancia por petición, porque PHP deja de recompilar cientos de archivos de Laravel en cada request) y `#[Lazy]` para que la página se pinte antes.
- **Sí aceleran**:
  - La suite de tests en paralelo (de ~48 a ~25 s en SQLite y de ~86 a ~51 s en MySQL, contando los 8,6 s del test en serie).
  - Varias peticiones simultáneas en Apache (varias pestañas, varios usuarios).
  - La minificación de Vite, que ya usa varios hilos sin configurar nada.
- 4 procesos no ganaron a 3 porque MySQL y PHP comparten los mismos 4 núcleos.

## Optimizaciones que tocarían Inventario o Facturación

Ninguna. Las carpetas de Inventario están vacías y Facturación no tiene UI. No se tocó nada de esas zonas.
- El único punto de contacto, `productosExistentes()` en el formulario de OT (líneas `tipo=producto`), sigue en 1 consulta por request.
- Si el otro dev agrega productos, conviene que cargue `with('producto:id,nombre')` y nunca consultas por línea.

## Decisiones que tomé por mi cuenta

1. **Cliente existente en el registro rápido**: antes, un documento ya registrado daba error "ya existe". Ahora se detecta al salir del campo y el vehículo se registra **a nombre de ese cliente, sin modificar sus datos ni su convenio**. Es la lectura de "Cliente EXISTENTE (encontrado por cédula/RUC)" del pedido. La comprobación se repite al guardar.
2. **El documento va primero** en el modal, para que la detección ocurra antes de llenar los demás campos.
3. **Los seeders no asignan porcentajes** a las empresas reales: el descuento de demo es 0 % hasta que el admin lo asigne. Los tests que necesitan un porcentaje (10 %) se lo ponen como lo haría el admin.
4. **Las filas de auditoría de la prueba contra Apache se borraron** junto con sus 2 clientes y 2 vehículos. Se dejaron los 2 registros de `login` del admin, porque son accesos reales.
5. `down()` también conserva las empresas con RUC, contacto o teléfono, las editadas y las auditadas, además de lo que pedía el prompt (más conservador).
6. La migración guarda la clave de caché de su momento (`taller:catalogos:v2`) y además llama a `Catalogos::olvidar()` si la clase existe.
7. La migración se formateó con Pint después de aplicarse en desarrollo: solo imports y llaves, sin cambio de lógica. Aún no está en `develop`.
8. `?editar=ID` en Clientes con un id inexistente da 404 (usa `findOrFail` del `editar()` existente).
9. `display=swap` solo en los layouts heredados que cargan Instrument Sans. El panel usa fuentes del sistema.

## Pendientes y riesgos

- **Índice UNIQUE en `empresas_colaboradoras.nombre`**: no se agregó. Propuesta: `Rule::unique('empresas_colaboradoras','nombre')->whereNull('deleted_at')` en la pantalla de convenios (hoy se puede crear "Avianca" dos veces a mano). A nivel de BD, una columna generada `LOWER(TRIM(nombre))` con UNIQUE `(nombre_normalizado, deleted_at)`.
- **Porcentajes reales de cada convenio**: por definir con el taller. Hoy todas están en 0 %.
- **Empresas de demo en desarrollo** (Petroandina, Taxis Pichincha Unidos): decidir si se eliminan.
- **CSS de 338 KB**: separar `flux.css` y el escaneo de los stubs de Flux en un bundle solo para "Mi perfil"/auth. No lo hice porque exige probar esas pantallas en el navegador. El CSS se descarga una vez y `wire:navigate` no lo vuelve a pedir.
- **MySQL `innodb_buffer_pool_size`**: subir a 1–2 GB cuando crezcan los datos.
- **OPcache**: aplicado en `php.ini`, falta reiniciar Apache. Si algo raro pasa, restaurar el `.bak`.
- **`laravel.log`**: 0 bytes nuevos durante la prueba real contra Apache.

## Qué revisar a mano en el navegador

1. Reinicia Apache y abre `http://taller-automotriz.test:8080`.
2. **Nueva OT › Registrar cliente nuevo**: el select arranca en "No aplica" y muestra "Avianca — 0 %".
3. En ese modal escribe la cédula `0912345675` y sal del campo: debe aparecer el aviso y el convenio de solo lectura. Prueba también el enlace "Editar cliente".
4. **Empresas colaboradoras**: ponle 10 % a Avianca y crea una OT para un cliente de Avianca; el descuento debe aplicarse.
5. **Sistema › Auditoría**: skeleton breve y luego la tabla con fundido; los filtros funcionan.
6. Navega entre pantallas: la entrada (fundido + 4 px) se ve sobria. Con "reducir movimiento" de Windows activo, debe ser solo fundido.
7. **Catálogos**: cambia de pestaña y revisa que cada una cargue su contenido.
