# Reporte 2026-11-22: pantalla Nueva OT por fases

Rama `feature/formulario-ot`, creada desde `feature/errores-y-logs` (commit `5d66150`, limpio salvo `.env.elitebook.bak`, que tiene secretos y no se commiteó). Sin push, sin PR y sin merge.

## Resumen

1. **Por qué tardaban los chips:** cada clic era una petición a Livewire que esperaba al servidor y volvía con el formulario entero re-renderizado (21–30 KB de HTML, cada vez más grande). En esta laptop además **OPcache estaba apagado**: PHP recompilaba Laravel en cada petición, así que solo arrancar costaba unos 470 ms y un clic, 640–789 ms. Las consultas sumaban 20 ms y el render 50 ms: el problema no era la BD.
2. Se activó OPcache en esta máquina (`/up` de 467 a 85 ms) y, sobre todo, el checklist, los chips, las líneas, los totales, el IVA y el progreso pasaron al navegador (Alpine sobre `$wire`): **0 peticiones por clic**. Lo único que va al servidor es Guardar.
3. El servidor sigue siendo la fuente de verdad: valida cada línea y cada ítem, recalcula con BCMath y, si el total que veía el navegador no coincide, guarda el suyo y deja una advertencia en el log.
4. Funciones nuevas: ítems de checklist propios de la OT, interruptor "Incluir IVA" por OT (columna nueva, auditada), formas de cobro Efectivo y Transferencia, progreso guiado por pasos y un diseño con tarjetas iguales, columna derecha fija y barra inferior con Guardar.
5. Suites en verde en SQLite y MySQL, en paralelo y en serie. La prueba real contra Apache creó dos OT completas sin un solo error en `laravel.log`. De paso apareció y se corrigió un bug viejo: cada guardado sin cambios dejaba una auditoría falsa del checklist.

## Rama, commits y cómo revertir

| Fase | Hash | Mensaje |
|---|---|---|
| 0 | `e6a8584` | Agrega la medición de carga y clics en chips de Nueva OT |
| — | `43604f2` | Documenta OPcache activado en la laptop Elitebook y su medición |
| 1 | `82b5edc` | Mueve el checklist de recepción de la OT a Alpine con ítems propios |
| 2 | `a6a7e70` | Edita las líneas del presupuesto de la OT en el navegador sin peticiones |
| 3 | `d7a633e` | Ordena el formulario de OT en tarjetas iguales con columna y barra fijas |
| 4 | `045bf91` | Agrega el resumen guiado, el interruptor de IVA y las formas de cobro de la OT |
| 5 | `bc5788a` | No reescribe el checklist de la OT si solo cambió el orden de sus claves |
| 5 | `ac81919` | Documenta el formulario de OT con edición en Alpine y validación en servidor |
| 5 | (este) | Agrega el reporte del formulario de OT |

**Cómo revertir.** Las fases tocan la misma vista, así que se revierten de la última a la primera (`git revert` crea commits nuevos; no reescribe historia):

- **Fase 4:** primero `php artisan migrate:rollback --step=1` (borra solo la columna `incluye_iva`; las OT guardadas sin IVA quedan con `iva = 0` y sin la marca), luego `git revert 045bf91`.
- **Fase 3:** `git revert d7a633e`.
- **Fase 2:** `git revert a6a7e70`.
- **Fase 1:** `git revert 82b5edc`. Los ítems propios ya guardados quedan en el JSON de esas OT con `manual: true` y el formulario viejo los mostraría como un ítem más.
- `bc5788a` (arreglo de auditoría) es independiente y conviene conservarlo.
- **OPcache:** copiar `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.ini.bak-2026-11-22` sobre `php.ini` y reiniciar Apache. No conviene: todo el panel vuelve a ser 4–5 veces más lento.
- Toda la rama: `php artisan migrate:rollback --step=1`, luego `git checkout feature/errores-y-logs; git branch -D feature/formulario-ot`.

## Antes y después

**Contra Apache** (superadmin, Debugbar encendido, como se trabaja a diario; máquina sin otra carga):

| | Antes (sin OPcache) | Con OPcache, antes del rediseño | Después |
|---|---:|---:|---:|
| `GET /up` (solo arrancar Laravel) | 467 ms | 85 ms | 82 ms |
| Peticiones por clic en un chip | 1 | 1 | **0** |
| ms hasta ver la fila | 640–789 | 163–201 | **sin espera de red** (ver nota) |
| KB por clic (enviado / recibido) | 2,0–3,1 / 24,0–34,4 | igual | **0 / 0** |
| Carga de Nueva OT | 712 ms · 91 KB | 168 ms · 91 KB | 201 ms · 108 KB |
| Consultas de la carga inicial | 8 | 8 | 8 |
| Marcar un ítem del checklist | se enviaba al guardar | igual | 0 peticiones, también al agregar o quitar |
| Cambiar IVA, técnico, asesor, estado | — | — | 0 peticiones |

**En la suite** (`MedicionFormularioOtTest`, SQLite en memoria, sin Debugbar):

| | Antes | Después |
|---|---:|---:|
| Carga inicial: consultas | 1 | 1 |
| Carga inicial: HTML | 31,2 KB | 42,5 KB |
| Snapshot de Livewire | 1,6 KB | 1,9 KB |
| Clic en un chip | 1 petición, 2 consultas, 20–24 ms | 0 |
| Guardar con 5 líneas | — | 1 petición · 2,9 KB enviados · 3,1 KB recibidos · 23 consultas |

Nota: no pude medir en milisegundos el pintado de la fila porque **Edge headless no arranca en esta máquina** (sale enseguida sin crear su perfil, en modo nuevo y antiguo) y no hay otro navegador. Sin petición, la fila depende solo de que Alpine actualice la página. El cálculo del navegador coincide con el del servidor en 5.000 casos aleatorios (0 diferencias), y la lógica de Alpine se probó con Node (16 casos del checklist, 14 del presupuesto, 11 del progreso).

El HTML de la página creció de 31 a 42 KB (plantillas de Alpine, catálogo de servicios en JSON, tarjeta de progreso con sus SVG). A cambio, cada clic dejó de bajar 24–34 KB.

## Migraciones nuevas

| Migración | `up()` | `down()` |
|---|---|---|
| `2026_11_27_000001_add_incluye_iva_to_ordenes_trabajo_table` | Agrega `incluye_iva` boolean con default `true` después de `iva_porcentaje`. Las OT existentes quedan con IVA; no cambia ningún otro dato | Borra solo la columna `incluye_iva` |

Se aplicó en `taller_automotriz` con `php artisan migrate` (85 ms). Las 6 OT anteriores quedaron con `incluye_iva = 1` y su IVA intacto.

No hizo falta migración para el checklist (los ítems propios van en el JSON que ya existía), ni para la forma de cobro (la columna ya es un `enum` que restringe valores), ni para kilometraje o combustible (ya existían).

## Tests

| Corrida | Línea base | Final |
|---|---|---|
| `composer test:rapido` (SQLite, 3 procesos) | 168 OK (38 s) | **201 OK** (41 s) |
| `composer test:mysql`, parte paralela | 168 OK, 1 skip (1:44) | **201 OK**, 1 skip (el mismo) |
| `composer test:serie` (grupo `mysql`) | 1 OK | **1 OK** |
| SQLite en serie (`php artisan test`) | — | 200 OK (81 s, antes del último arreglo; la corrida en paralelo posterior da 201) |

Tests nuevos (33 en la suite, más la medición):

- `FormularioOtChecklistTest` (9): catálogo sin marcar; guardar ítems marcados, propios y observaciones; ítem propio vacío, con HTML, con script o demasiado largo; demasiados propios; la nota de una OT antigua se conserva y se muestra en el detalle y el PDF; el catálogo no cambia; guardar sin cambios no audita el checklist.
- `FormularioOtPresupuestoTest` (8): el catálogo viaja una vez y los chips no van al servidor; totales exactos con varias líneas; total o subtotal manipulados con advertencia; total correcto sin advertencia; servicio inactivo o inexistente da error sin 404; cantidad 0 o negativa, precio negativo y libre sin descripción dan error en la fila; OT con un servicio hoy inactivo sigue guardando; el presupuesto sigue al cliente y al IVA guardado.
- `FormularioOtDisenoTest` (4): tarjetas con ancla y título, km y combustible en Recepción, barra con Cancelar y un solo Guardar, historial al editar.
- `FormularioOtIvaCobroTest` (12): con IVA y sin IVA; si el navegador dice "sin IVA" pero envía un total con IVA, el servidor recalcula; IVA auditado; OT existentes siguen con IVA; tarjeta o cheque dan error; pagado sin forma da error; transferencia se guarda; OT antigua con tarjeta se edita sin cambiarla; detalle, PDF y listado muestran "Sin IVA" y la forma; el resumen guiado tiene sus 5 pasos.
- `HumoAccionesLivewireTest`: el escenario de Nueva OT suma observaciones, ítem propio, forma de cobro inválida e interruptor de IVA.
- `MedicionFormularioOtTest` (grupo `medicion`): carga y clics antes y después.

## Prueba real contra Apache

Script con sesión y CSRF que hace por la ruta real de update lo mismo que el navegador:

- Pasos de la prueba: login de superadmin, buscar la placa PBA4521, elegir al cliente, kilometraje y estado de cobro Pagado. Luego **un solo Guardar** con todo lo que Alpine acumuló:
  - checklist con 3 ítems marcados y el propio "Antena doblada";
  - observaciones;
  - 3 servicios fijos y 1 ítem libre;
  - técnico, asesor, IVA y forma de cobro.
- Después se abrió el detalle, se descargó el PDF y se volvió a guardar sin cambios.

| OT | IVA | Cobro | Subtotal | IVA | Total | Resultado |
|---|---|---|---:|---:|---:|---|
| **OT-2026-0007** (id 8) | apagado | Pagado · Transferencia | 173.00 | 0.00 (tasa 15 % guardada) | **173.00** | 7 peticiones, todas 200; detalle y PDF ("Sin IVA", "(Transferencia)", "Antena doblada") correctos; re-guardar sin cambios, 200 |
| **OT-2026-0008** (id 9) | encendido | Pagado · Efectivo | 173.00 | 25.95 | **198.95** | Igual, con "IVA 15%" y "(Efectivo)" |

- En las dos: 4 líneas guardadas (85 + 28 + 35 + 2 × 12.50), checklist con "Antena doblada" como propio, técnico Carlos Guamán Quishpe, asesor Diego Salazar Mena, 91.250 km y 1/4 de combustible.
- **Las dos OT quedan en la BD de desarrollo a propósito**, para que las revises. No las borré.
- Los inicios de sesión de los scripts de medición y de esta prueba (superadmin, desde 127.0.0.1) quedaron en la auditoría como eventos `login`.
- `laravel.log`: ninguna línea nueva del entorno local desde el inicio de la fase. Las únicas líneas nuevas son de tests que ya existían (`testing.*`).
- `npm run build` sin errores ni advertencias. Sin `dd()`, `dump()`, `ray()` ni `console.log` en lo tocado.

## Decisiones tomadas

1. **OPcache** activado en esta laptop con los valores de desarrollo de `docs/RENDIMIENTO_PHP.md`, con respaldo `php.ini.bak-2026-11-22` (lo pediste).
2. **Checklist en el JSON de la OT** con `manual: true`, sin tabla nueva. En una OT nueva los ítems empiezan **sin marcar** (antes, todos marcados), para que el primer clic marque y anote en Observaciones.
3. **Las líneas viven en `$wire.items`**, diferido: es una sola fuente para la tabla, el resumen y el progreso, sin `.live`. Las zonas de Alpine llevan `wire:ignore` y leen sus errores de `$wire.$errors`.
4. **Precio de un servicio fijo editable** en la tabla, como antes; solo se exige ≥ 0. Lo que el servidor siempre recalcula son los totales.
5. **Se acepta un servicio hoy inactivo** al editar una OT que ya lo tenía, y lo mismo con la forma de cobro `tarjeta`, que se muestra como "ya no se ofrece". Así no se obliga a cambiar datos históricos para guardar. **OT-2026-0002 quedó con tarjeta, como pediste**; es la única fuera de Efectivo y Transferencia.
6. **Sin IVA:** `iva = 0`, pero `iva_porcentaje` guarda la tasa del día, para que un cambio futuro en `empresa` no altere la OT si se vuelve a encender.
7. **El estado de cobro sigue con 1 petición** al cambiarlo (habilita la forma de cobro desde el servidor), para no enfrentar Livewire y Alpine sobre `disabled`.
8. **Guardar solo en la barra inferior;** arriba quedó "Imprimir OT (PDF)".
9. **El técnico sigue siendo opcional,** sin asterisco: la regla no cambió.
10. **Coma decimal** en cantidad y precio: se cambia a punto al salir del campo.
11. **Arreglo fuera de la lista:** el checklist ya no se reescribe si solo cambió el orden de las claves del JSON. Era un bug anterior: cada guardado de una OT en MySQL dejaba una auditoría "actualizado" falsa.

## Propuestas pendientes y riesgos

- **Capturas a 1366×768, 1920×1080 y 768 de ancho: no las pude sacar** (Edge headless bloqueado). Los anchos están calculados para no tener scroll horizontal (a 768 px la tabla usa 376 px fijos y deja 104 px para la descripción), pero hay que verlo en pantalla.
- **APP_KEY real en `storage/logs/laravel.log`:** un test de la sesión anterior (`RegistroErroresTest`) lanza a propósito una excepción con la APP_KEY para comprobar que el registro de errores la oculta en la BD. El log normal de Laravel sí la escribe en claro, porque los tests usan la APP_KEY del `.env`. El archivo está en `.gitignore`. Propuesta: dar a `phpunit.xml` y `phpunit.mysql.xml` una APP_KEY propia de pruebas, y vaciar el log. Quedó en `docs/ARQUITECTURA.md` §15 (n.º 20).
- **El PDF de una OT pesa unos 860 KB.** Esta tarea solo agregó la fila "Sin IVA" y la forma de cobro; no investigué la causa del peso. Conviene revisarlo si se envía por WhatsApp o correo.
- El HTML de Nueva OT creció unos 11 KB. Si molesta, el catálogo de servicios y las plantillas podrían cargarse aparte.
- `agregarServicio`, `agregarLibre` y `quitarItem` siguen en el servidor (los usan tests y el humo), aunque la vista ya no los llama. Se pueden retirar más adelante.
- Si alguien escribe en una fila justo cuando vuelve otra petición (por ejemplo, el kilometraje), Livewire reemplaza `items` con el mismo contenido. No se vio ningún problema, pero no se probó con navegador real.
- Inventario y Facturación no se tocaron. El `// TODO INVENTARIO` sigue en su lugar y las líneas `producto` se muestran de solo lectura y suman en los totales.

## Qué revisar a mano en el navegador

Abre `http://taller-automotriz.test:8080/panel/ordenes/nueva` con Ctrl+F5.

1. **Chips:** con la pestaña Network abierta, haz clic en 3 chips y repite uno. No debe salir ningún `POST /livewire-…/update`. La fila aparece al instante, el chip queda en el acento con su check, y repetirlo suma 1 con un destello.
2. **Checklist:** escribe algo en Observaciones y marca 2 ítems: deben agregarse 2 líneas al final. Desmarca uno y solo se va su línea. Agrega un ítem propio con Enter y prueba Esc. Navega con Tab y Espacio.
3. **IVA y total:** apaga "Incluir IVA". La fila pasa a "Sin IVA $ 0.00" y el total baja al instante. Pon Pagado sin forma de cobro y debe aparecer "Falta: forma de cobro".
4. **Guardar con faltantes:** guarda sin cliente ni asesor. Los pasos se marcan con la alerta y la pantalla baja al primer error.
5. **Tamaños:** 1366×768, 1920×1080 y 768 de ancho. La columna derecha acompaña el scroll (o queda debajo en 768), la barra de Guardar siempre está visible y no hay scroll horizontal.
6. **OT de prueba:** `http://taller-automotriz.test:8080/panel/ordenes/8/editar` (OT-2026-0007, sin IVA, Transferencia) y `…/9/editar` (OT-2026-0008, con IVA, Efectivo). Revisa también sus PDF y cómo aparecen en `http://taller-automotriz.test:8080/panel/ordenes`.
7. **OT antigua con tarjeta:** `http://taller-automotriz.test:8080/panel/ordenes/2/editar` (OT-2026-0002). Muestra "Tarjeta (ya no se ofrece)" y guarda sin cambiarla.
8. **Notas antiguas:** en `…/1/editar` debe verse "Nota: Rayón leve puerta posterior derecha" bajo "Golpes o rayones visibles".
