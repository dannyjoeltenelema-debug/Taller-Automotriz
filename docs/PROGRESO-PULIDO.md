# Pulido: listado de OT, agenda de citas, resumen, formularios y limpieza de datos

Rama: `feature/ajustes-panel-v2`. Fecha: 27/11/2026. El detalle técnico está en `docs/ARQUITECTURA.md` (§8.2, §8.4, §8.14, §7.4, §7.5 y §15).

## 1. Qué se hizo

### 1.1 Estados de la OT: solo 3
- `OrdenTrabajo::ESTADOS` tiene ahora **Recibido**, **En proceso** y **Entregado**. Las transiciones están en `config/taller.php → ordenes.transiciones`:
  - recibido → en proceso;
  - en proceso → entregado o recibido;
  - entregado es final y solo el superadmin la reabre, con auditoría.
- **Tarjetas del listado:** OT activas · Recibidas · En proceso · Citas pendientes.
- **Filtro:** Activas (no entregadas) · Recibido · En proceso · Entregado · Todas.
- **Portal:** el stepper tiene 3 pasos (Recibido → En proceso → Entregado) y la grilla se adapta al número de pasos.
- **Colores (`x-estado`):** Recibido en gris, En proceso en azul y Entregado en éxito.
- Se quitaron "Cancelado" y "Listo para entrega" del PDF, de los filtros del portal y de la ficha del vehículo, de los seeders y de los tests.
- Catálogos usaba `st-listo_entrega` para "Activo": ahora usa `st-atendida`.

### 1.2 Listado de OT sin scroll horizontal
- La tabla `.tbl-ot` tiene `table-layout: fixed` y anchos pensados para 1366 px. El área útil es de unos 1060 px y la columna Cliente se queda con el espacio que sobra.
- Contenido de las celdas:
  - fecha arriba y hora debajo, en gris 700 de 12 px;
  - placa en monoespaciada, con la marca y el modelo debajo;
  - cliente truncado con su `title` y la cédula/RUC debajo;
  - técnico truncado con `title`;
  - total alineado a la derecha y "Sin IVA" debajo;
  - select de estado de 32 px con el color del estado;
  - cobro con su insignia y la forma de cobro debajo.
- **Acciones:** Facturar (documento), Ver / Editar (lápiz) y Etiqueta QR (QR), en ese orden. Son botones de ícono de 32 px con `title` y `aria-label`. Facturar sigue mostrando el toast "próximamente" sin ir al servidor. `<x-boton-etiqueta :icono="true">` es la versión de ícono.
- **Entre 1024 y 1279 px:** se ocultan las columnas Técnico e Ingreso. El técnico pasa bajo el cliente y la fecha bajo el código.
- **Bajo 1024 px:** cada fila se dibuja como **tarjeta** con CSS grid, usando el mismo HTML:
  - cabecera con el código y el estado;
  - cuerpo con la placa, el vehículo, el cliente, el total y el cobro;
  - pie con las acciones.
- El buscador y el filtro van en una sola fila; en móvil se apilan.
- El contenedor tiene `overflow-x: hidden` porque las columnas fijas suman menos que el ancho disponible desde 1024 px.

### 1.3 Citas: agenda de fines de semana con cupos
- **Un solo componente**, `<x-selector-cita>` (Alpine `selectorCita`), en "Nueva cita (recepción)" y en el portal.
- **Calendario propio:**
  - mes y año con flechas; no deja ir antes del mes actual ni más allá de la anticipación;
  - semana LU…DO, con SA y DO resaltados;
  - solo los sábados y domingos se pueden elegir; los demás días se ven atenuados con `aria-disabled`;
  - días con disponibilidad en azul 50, con borde azul al pasar el cursor;
  - día elegido en azul corporativo con texto blanco y una animación de escala;
  - día lleno tachado y con la etiqueta "Lleno";
  - debajo, la fecha elegida en texto: "Sábado 28 de noviembre de 2026".
- **Franjas:** al elegir el día aparece la grilla, con 2 o 3 columnas según el ancho.
  - Cada botón muestra la franja `08:00 – 09:00` y "2 cupos", "1 cupo" o "Lleno".
  - Con 1 cupo, el botón lleva advertencia suave.
  - Las llenas, o las que ya empezaron si el día es hoy, se ven en gris, deshabilitadas y tachadas.
  - La elegida queda en amarillo con texto grafito y un check.
  - Si cambia la fecha, se limpia la franja.
- **Peticiones:** elegir día y franja no hace ninguna (`$wire` diferido). La ocupación se pide una vez por mes visitado con `$wire.disponibilidadCitas(mes)`: es una consulta agregada y no vuelve a renderizar el componente.
- **Reglas** en `config/taller.php → citas`:
  - `dias_permitidos` `[6, 7]`;
  - `capacidad_por_franja` `2`;
  - `estados_que_ocupan` pendiente y confirmada;
  - se mantienen `hora_apertura` 8, `hora_cierre` 14, `duracion_franja_min` 60 y `dias_anticipacion_max` 60.
- **Servidor** (`App\Services\AgendaCitas`):
  - valida que el día sea sábado o domingo, que la fecha no haya pasado, que esté dentro de la anticipación, que la franja exista y que no haya empezado;
  - `reservar()` bloquea la fila de la sede y luego las citas de la franja (`lockForUpdate`), cuenta y solo inserta si queda cupo;
  - si se llenó, muestra "Esa franja se acaba de llenar. Elija otra.", limpia la franja y recarga la disponibilidad.
- **Modal "Nueva cita (recepción)":** tamaño `lg`.
  - A la izquierda: Placa con ícono (autocompleta nombre y teléfono si el vehículo existe), Nombre, Teléfono, Motivo, Observaciones y la Sede como texto.
  - A la derecha: calendario y franjas.
  - En móvil todo va en una columna.
  - El botón "Registrar cita" queda deshabilitado hasta tener fecha y franja.
- **Portal:** el mismo selector va dentro de la tarjeta, con la leyenda "Atendemos con cita los sábados y domingos, de 08:00 a 14:00" y el botón acento "Agendar cita".
- Índice nuevo: `citas_agenda_idx (sede_id, fecha_deseada, hora_inicio)`.
- Las citas de demo ahora caen en el próximo sábado y domingo.

### 1.4 Resumen de la OT en dos columnas
- **Izquierda, "Asignación y cobro":** fondo gris 50, borde gris 200 y 16 px de padding. Lleva el técnico a ancho completo de la columna, el asesor si corresponde, el segmentado `Pendiente | Pagado` a ancho completo y la forma de cobro.
- **Derecha, "Totales":** el interruptor de IVA, Subtotal, Descuento, IVA y un TOTAL de 26 px en azul con la línea superior azul de 2 px.
- Las dos columnas están alineadas arriba y tienen la misma altura (`align-items: stretch`). En móvil van primero los Totales.
- El aviso "Falta: …" sigue a ancho completo debajo.

### 1.5 Formularios
- **Nuevo / Editar cliente:** modal `md` con la grilla del registro rápido (`<x-campos-cliente :alineado="true">` dentro de `form-alineado`):
  - fila 1: Tipo | Número;
  - fila 2: Nombre | Teléfono;
  - fila 3: Correo | Empresa;
  - fila 4: Dirección.
- **Servicio:** Servicio | Precio ref. en una fila y la Descripción a ancho completo.
- **Empresas colaboradoras y Datos del taller:** grilla `form-alineado`, con campos de 40 px y etiquetas en una línea.
- **Empleados y Sedes:** ya estaban en dos columnas; no se cambiaron.
- **Vehículo:** ya tenía 2 o 3 columnas.
- **Mi cuenta:** se quitó el aviso "Su contraseña inicial es su cédula…", junto con su cálculo (`Hash::check` al cargar), su propiedad, su texto y su estilo. En Empleados el texto informativo ahora dice solo "Ingresará con su cédula."

### 1.6 Limpieza de datos fantasma
- Migración de datos `2026_12_03_000003_limpia_sedes_y_empleados_de_prueba`.
- Seeders: `OrganizacionSeeder` siembra solo Matriz y los 2 superadmin con su empleado. `DemoOperacionSeeder` deja las OT sin técnico y con el Super Administrador 1 como quien recibe.
- Ningún seeder, factory ni test crea "Quito Norte" ni "Quito Sur". Los dos tests que simulan la BD antigua usan "Sucursal …".
- Tests:
  - `Database\Factories\EmpleadoFactory` crea empleados (técnico por defecto, con el estado `administrador()`);
  - el trait `Tests\Concerns\PersonalDePrueba` tiene `administrador()`, `segundoAdministrador()`, `tecnico()` y `tecnicos()`, y crea dentro de cada test a María, Diego y los técnicos;
  - se ajustaron 41 archivos de tests.

## 2. Migraciones y registros movidos (BD local `taller_automotriz`)

| Migración | Resultado en la BD local |
|---|---|
| `2026_12_03_000001_ot_solo_tres_estados` | **1** OT `listo_entrega` → `en_proceso` (OT-2026-0004). **0** OT `cancelado`. 1 fila de auditoría `estado_migrado` |
| `2026_12_03_000002_indice_agenda_citas` | Índice `citas_agenda_idx` |
| `2026_12_03_000003_limpia_sedes_y_empleados_de_prueba` | **Sedes:** se eliminaron 2 (Quito Norte y Quito Sur). Pasaron a Matriz 7 empleados, 8 OT y 3 citas; 0 facturas, 0 movimientos y 0 filas de inventario (las tablas estaban vacías). Matriz queda como principal con la dirección completa |
| | **Empleados:** se eliminaron **5** (María Fernanda López, Diego Salazar, Carlos Guamán, Luis Pilataxi y Jorge Chicaiza) y **2** usuarios (María y Diego) con sus roles. No tenían sesiones abiertas |
| | **OT:** se tocaron **8**. **7** quedaron sin técnico y **8** pasaron a tener como asesor al Super Administrador 1 |
| | **Auditoría:** 15 filas `reasignado`, 5 `eliminado` (Empleado) y 2 `eliminado` (Sede) |

Estado final: 1 sede (Matriz, principal), 2 empleados y 2 usuarios (1729057412 y 1721708608), y OT por estado: 1 recibida, 4 en proceso y 3 entregadas.

El historial de la auditoría y del registro de errores se conserva. El `sede_id` y el `user_id` de esas filas quedan en `null` por la clave foránea.

## 3. Respaldo
Antes de migrar se hizo un `mysqldump` de `taller_automotriz`:

`storage/app/respaldos/taller_automotriz_antes_pulido_20261127_211356.sql` (165 KB)

No se commitea: `storage/app/.gitignore` ignora todo salvo `private/` y `public/`. Para restaurar:

```
mysql -h 127.0.0.1 -P 3307 -u root taller_automotriz < storage/app/respaldos/taller_automotriz_antes_pulido_20261127_211356.sql
```

## 4. Tests

| | Antes | Después |
|---|---|---|
| SQLite en paralelo (`php artisan test --parallel --processes=3`) | 411 pasan | **430 pasan, 0 fallan** |
| SQLite en serie (`php artisan test`) | — | **430 pasan, 0 fallan** |
| MySQL 3307 en paralelo (`composer test:mysql`) | 411 + 1 en serie | **430 pasan, 0 fallan, 8 omitidos** (los mismos de antes), **+ 2 en serie** (código OT y citas) |
| `npm run build` | — | sin errores (CSS 68 KB / 13,5 KB gzip; JS 29 KB / 10,2 KB gzip) |

**Tests nuevos:**
- `OtTresEstadosTest` (5):
  - solo existen 3 estados y sus transiciones;
  - la migración mueve los estados con la nota y la auditoría, y es idempotente;
  - las tarjetas y el filtro no traen los estados eliminados;
  - los KPI cuentan bien;
  - el stepper del portal tiene 3 pasos.
- `OrdenesListadoCompactoTest` (2):
  - Facturar, Ver / Editar y Etiqueta QR aparecen en cada fila como botones de ícono con `title` y `aria-label`, en ese orden;
  - la página responde 200 con las columnas y el CSS compacto.
- `CitasAgendaTest` (9):
  - las reglas salen de la config;
  - rechaza de lunes a viernes, en el panel y en el portal;
  - rechaza fechas pasadas, fuera de la anticipación y franjas inexistentes;
  - rechaza una franja que ya empezó;
  - acepta 2 citas en la misma franja y rechaza la 3.ª, en el panel y en el portal;
  - una cita cancelada libera el cupo;
  - la disponibilidad del mes es 1 consulta y marca los días llenos, en el panel y en el portal;
  - el panel y el portal usan el mismo selector.
- `ConcurrenciaCitasTest` (grupo `mysql`): 5 procesos reservan la misma franja a la vez. Entran 2 y no hay deadlocks.
- `LimpiezaDatosPruebaTest` (3):
  - queda una sola sede (Matriz, principal) y las OT, citas, empleados e inventario pasan a ella (con la suma de stock);
  - solo quedan los empleados y usuarios de los 2 superadmin, y las OT siguen abriendo (200) con técnico "—" y el asesor reasignado;
  - es idempotente.

**Ajustados:**
- `OrdenesResumenTest`: orden de las dos columnas.
- `OtResumenTest`: el formulario de clientes ahora es alineado.
- `MiCuentaTest`: ya no aparece el aviso.
- `SeedersTest`: solo los 2 superadmin y Matriz.
- `BugsVerificacionTest`: transiciones con 3 estados.
- `DescuentoOrdenTest`.
- `MontajeComponentesTest` y `TallerModulosTest`: citas en fin de semana.
- `HumoAccionesLivewireTest`: `disponibilidadCitas` con meses válidos e inválidos, y fecha y franja inválidas.
- `EmpleadosAccesoTest`, `RendimientoConsultasTest`, `RutasPanelTest` y `AuditoriaTest`: el personal se crea en el test.
- El resto: se cambió `User::where('cedula', '1710000009')` por `$this->administrador()`.

## 5. Consultas por pantalla
Medido con `php vendor/bin/phpunit --group=medicion` (SQLite, Debugbar apagado, mediana de las cargas). El resultado está en `storage/app/medicion/pulido.md`; "antes" es `rediseno.md`.

| Pantalla | Antes | Después | Nota |
|---|---:|---:|---|
| Órdenes (listado) | 7 | **6** | Las OT de demo ya no tienen técnico, así que no hay consulta de técnicos. Con técnicos son 7 (lo comprueba `RendimientoConsultasTest`) |
| Nueva OT / Editar OT | 0 / 7 | 0 / 7 | |
| Vehículos / Ficha | 4 / 7 | 4 / 6 | La ficha baja por el mismo motivo (sin técnicos) |
| Clientes | 3 | 3 | |
| Empresas colaboradoras | 2 | 2 | |
| **Citas** | 5 | **5** | El selector no consulta al renderizar. Abrir el modal hace 1 petición `nueva()` y luego 1 `disponibilidadCitas` (**1 consulta agregada**). Elegir día o franja hace 0 peticiones |
| Empleados / Sedes | 5 / 1 | 5 / 1 | |
| Catálogos / Datos del taller / Mi perfil | 0 | 0 | Mi perfil ya no hace `Hash::check` al cargar (era CPU, no una consulta) |
| Sistema | 0–1 | 0–1 | |
| Portal · Inicio / Vehículo | 0 / 3 | 0 / 3 | Al abrir la ficha, el calendario pide la ocupación del mes: 1 petición con 1 consulta |

Guardar una cita hace 4 consultas en la transacción: bloquear la sede, contar con bloqueo, buscar el vehículo por placa en el panel o la cita duplicada en el portal, e insertar.

## 6. Decisiones tomadas
1. **Nombres de la config:** las claves nuevas van dentro de `taller.citas` (`dias_permitidos`, `capacidad_por_franja`, `estados_que_ocupan`), igual que las que ya existían. No se crearon claves planas `citas_*`. Se mantuvieron `hora_apertura` y `hora_cierre` (08–14).
2. **Estados que ocupan cupo:** solo `pendiente` y `confirmada`, como pide la tarea. Una cita `atendida` (ya convertida en OT) libera el cupo.
3. **Columna `estado` de la OT:** el enum de la BD no se alteró y sigue admitiendo los valores viejos. Cambiar un enum en MySQL reconstruye la tabla y no aporta nada: la aplicación valida contra `ESTADOS`. Queda como riesgo 23 en `ARQUITECTURA.md`.
4. **Historial de estados:** `ot_estados` conserva los nombres viejos como historia. La migración agrega su propia traza "Estado migrado".
5. **Concurrencia de citas:** se bloquea primero la fila de la **sede** y luego las citas de la franja. Si solo se bloquean las citas, una franja vacía no tiene filas que bloquear y dos reservas simultáneas podrían entrar más allá del cupo. Es el mismo patrón que el código OT (bloquear primero `empresa`).
6. **Forma de cobro con Pendiente:** queda **deshabilitada y en "—"** en vez de ocultarse. Así no salta la altura de la columna y la persona ve que existe. Se enciende con la transición que ya había.
7. **Franjas que ya empezaron hoy:** se muestran como "No disponible" y deshabilitadas. Un día cuyas franjas están todas llenas o pasadas se tacha como "Lleno".
8. **Sede en la agenda:** con una sede solo se muestra el texto. Con varias aparece el select, y al cambiarlo se recarga la ocupación de esa sede.
9. **Tarjetas en móvil:** se hicieron con CSS grid sobre el mismo `<tr>` en vez de duplicar la marca. Así el HTML no crece y no hay dos selects de estado por fila.
10. **Limpieza de sedes:** se eliminaron **todas** las sedes distintas de Matriz (en la BD local eran Quito Norte y Quito Sur). La auditoría y el registro de errores no se reasignan a Matriz: su `sede_id` queda en `null` por la FK, para no falsear el historial. Facturas e inventario se reasignan solo en datos (estaban vacías), sin tocar su código.
11. **Limpieza de empleados:** se eliminaron todos los empleados que no son de los 2 superadmin, entre ellos Diego Salazar, que era administrador. Se eliminaron de verdad, no con `activo = false`, porque sus referencias se reasignaron. `ot_estados.empleado_id` queda en `null` por su FK.
12. **Personal en los tests:** se usaron un trait con factories y las mismas cédulas y nombres de antes, para que los tests sigan leyendo igual. Cada método es idempotente y lo llama cada test que lo necesita.
13. **Citas de demo:** se movieron al próximo sábado y domingo para que cumplan la regla nueva.
14. **Commit extra:** `test(citas): reserva concurrente real en MySQL y rollback del índice de agenda`. En MySQL el índice compuesto reemplaza al índice implícito de la FK, y el `down()` original fallaba. Se detectó con la suite de MySQL.

## 7. Contraste de los textos nuevos (WCAG 2.1)

| Combinación | Contraste |
|---|---:|
| Día disponible: azul 800 sobre azul 50 | 12.45:1 |
| Día no elegible: gris 500 sobre blanco | 4.83:1 |
| Día lleno o franja llena: gris 700 sobre gris 100 | 6.94:1 |
| Día elegido: blanco sobre azul 800 | 13.63:1 |
| Franja con 1 cupo: advertencia sobre advertencia suave | 4.51:1 |
| Franja elegida: grafito sobre amarillo 500 | 9.53:1 |
| Entregado: éxito sobre éxito suave | 4.57:1 |
| Subtexto del listado en hover: gris 700 sobre azul 50 | 7.24:1 |
| Título de caja del resumen: gris 700 sobre gris 50 | 7.39:1 |

## 8. Cómo probar a mano
- URL base: `http://taller-automotriz.test:8080`.
- Usuario: **Super Administrador 1**, cédula `1729057412`, contraseña = cédula. María ya no existe en la BD local.
- Antes de probar, corra `npm run build`.

| Dónde | Qué hacer | Qué mirar |
|---|---|---|
| `/panel/ordenes` en 1366×768 | Mirar la tabla | Sin barra de scroll horizontal. Fecha y hora apiladas. Técnico "—". Tres botones de ícono con tooltip. Tarjetas: Activas · Recibidas · En proceso · Citas |
| Igual | Achicar la ventana a 1100 px y luego a 900 px | Primero el técnico pasa bajo el cliente y la fecha bajo el código. Bajo 1024 px aparecen las tarjetas por OT |
| Igual | Filtro de estado | Solo Activas · Recibido · En proceso · Entregado · Todas |
| `/panel/citas` → "Nueva cita (recepción)" | Abrir | Modal ancho: datos a la izquierda y calendario a la derecha. "Registrar cita" deshabilitado |
| Igual | Calendario | Solo SA y DO elegibles. Las flechas no van antes del mes actual ni más allá de 60 días. Al elegir, la escala azul y "Sábado 28 de noviembre de 2026". Aparecen las franjas con sus cupos |
| Igual | Registrar 2 citas en la misma franja | La 3.ª vez esa franja sale "Lleno". Si dos personas la toman a la vez, la segunda ve "Esa franja se acaba de llenar. Elija otra." |
| Igual | Placa `PBA-4521` | Se autocompletan el nombre y el teléfono |
| `/q/{token}` (portal) | Tarjeta "Agendar cita" | El mismo calendario y las mismas franjas, con el botón amarillo "Agendar cita" |
| Igual | Stepper | Tres pasos |
| `/panel/ordenes/nueva` | Resumen | Dos columnas: Asignación y cobro (gris) y Totales. Con Pendiente, la forma de cobro queda en "—". En móvil van primero los Totales |
| `/panel/clientes` → Nuevo cliente | Modal | Más angosto (md) y en 2 columnas iguales |
| `/settings/profile` | Mirar | Sin el aviso de contraseña inicial |
| `/panel/sedes` y `/panel/empleados` | Mirar | Solo Matriz y los 2 superadmin |
| Windows con "Reducir movimiento" | Elegir un día o una franja | Sin escala ni fundido |

> **No se probó en un navegador real.** Lo que sí se verificó:
> - el HTML, las reglas y la concurrencia, con tests Feature en SQLite y MySQL (con procesos reales);
> - las páginas del portal y el login contra Apache con la BD local migrada (responden 200 y el portal trae el selector y 3 pasos);
> - que `npm run build` compila.
>
> Falta revisar a mano lo visual de la tabla de arriba. Sobre todo:
> - la ausencia de scroll horizontal en 1366 px;
> - las tarjetas en móvil;
> - el calendario (la lógica de días y franjas es JavaScript sin test automático);
> - el modal en 360 px.

## 9. Pendiente / riesgos
- **Lógica del calendario sin tests de JS**: el servidor valida todo, pero el pintado de días llenos o pasados y el bloqueo de clics se probaron solo leyendo el código.
- **El calendario usa la hora del servidor al renderizar** (`hoy` y `ahora`). Si una página queda abierta toda la noche, puede ofrecer una franja que ya pasó. El servidor la rechaza al guardar con "Esa franja ya empezó".
- **Contraseñas = cédula** en los 2 superadmin de desarrollo: hay que cambiarlas antes de producción.
- **Enum de `estado`** con los valores viejos (decisión 3).
