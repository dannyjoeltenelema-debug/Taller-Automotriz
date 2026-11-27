# Rediseño con colores corporativos, mejoras de la OT, botón Facturar y Sedes

Rama: `feature/ajustes-panel-v2`. Fecha: 02/12/2026. Detalle técnico en `docs/ARQUITECTURA.md` §8.13 y §11.

El trabajo anterior (empresas, empleados, catálogos, logo, login y perfil) estaba terminado y documentado en `docs/PROGRESO-ADMIN-AJUSTES.md`: no quedó nada pendiente de ese prompt.

## 1. Qué se hizo

### Parte A: sistema de diseño
- **Paleta corporativa** en el `@theme` de `resources/css/app.css`, que es la única fuente de los hex. `panel.css` no tiene ningún hex: usa los alias `--c-*` y `color-mix()` sobre los tokens. La paleta anterior (`#1E40AF`, `#1F2937`, `#D1D5DB`, `#F4F5F7`…) ya no aparece en `resources/`, y `ColoresCorporativosTest` impide que vuelva.
- **Lo que no lee variables CSS** usa `config('taller.colores')`, con los mismos valores (el test lo comprueba):
  - PDF de OT, auditoría y errores: encabezados en azul, franja amarilla y el logo del taller si existe;
  - etiqueta QR imprimible;
  - `theme-color` del portal;
  - barra de progreso de Livewire, que ahora es amarilla.
- **Componentes únicos:**
  - `<x-boton>`: primario · acento · secundario · peligro · fantasma · icono; tamaños sm · md · lg; spinner con `accion`;
  - `<x-tarjeta>`;
  - `<x-segmentado>`: indicador deslizante, diferido o `live`;
  - `<x-estado>`: OT, cobro y citas con los colores pedidos;
  - `<x-icono>`: SVG hechos a mano;
  - `<x-icono-vehiculo>`;
  - toasts abajo a la derecha (ok/error/info, con acción opcional);
  - modal con entrada `scale(.98→1)`;
  - skeleton con shimmer.

  Las clases que ya usaban las 25 vistas de pantalla (`.btn`, `.inp`, `.panel`, `.tbl`, `.kpi`…) se rediseñaron como la implementación de esos componentes. Así **todas** las pantallas tomaron el diseño sin reescribirse. Las acciones principales usan el botón acento: Nueva OT, nuevo cliente, vehículo, cita, empresa, empleado, servicio, sede, "Consultar" y "Agendar cita".
- **Movimiento** (`movimiento.css`), solo `transform` y `opacity`:
  - hover `translateY(-1px)`, presionado `scale(.97)`, foco con anillo amarillo de 2 px y contorno azul;
  - brillo del botón acento una sola vez por hover;
  - indicador del menú y del segmentado que se deslizan;
  - escalonado de las tarjetas;
  - contador ascendente de 400 ms en los KPI de OT;
  - salida `.saliendo` de los ítems borrados.

  Los únicos bucles son el spinner, el shimmer y el pulso del stepper. Todo se apaga con `prefers-reduced-motion`.
- **Ícono de vehículo:**
  - original de 512×512 y 12,7 KB (sin tocar);
  - `php artisan taller:icono-vehiculo` genera `vehiculo_icono-{32,64,128}.webp` (412 B, 794 B y 1,5 KB) y PNG de respaldo;
  - se usa en los campos de placa (portal, registro rápido, formulario de vehículo, cita), en los buscadores que aceptan placa (OT, listado de OT, clientes, vehículos), en la ficha del vehículo y en las tarjetas del portal.
- **Panel:**
  - topbar blanca con la marca, "Portal público" y menú de usuario con avatar;
  - sidebar azul con íconos, grupos en azul 100 al 70 % y el ítem activo con barra amarilla deslizante;
  - bajo 1024 px el menú entra deslizándose sobre un fondo oscuro;
  - login y páginas de error rediseñados.
- **Portal:**
  - encabezado azul;
  - hero "Consulte el estado de su vehículo" con la búsqueda en una tarjeta superpuesta: segmentado Placa | Cédula / RUC, campo de 48 px estilo placa con ícono y botón acento;
  - lista de vehículos en tarjetas;
  - estado vacío amable;
  - ficha con la tarjeta del vehículo (incluye el combustible);
  - stepper Recibido → En proceso → Listo para entrega → Entregado: horizontal en escritorio, vertical en móvil;
  - próximo mantenimiento;
  - línea de tiempo con "Ver más" (5, en config);
  - "Agendar cita" fijo abajo en móvil;
  - pie con la dirección de la sede principal.
- Se quitaron los restos del starter kit que nadie usaba (Flux, `welcome`, `dashboard`, layouts `app/*` y `auth/card|split`). El CSS pasó a 61 KB (12 KB gzip).

### Parte B: cambios funcionales
- **B.1 y B.2, borrado rápido con "Deshacer":**
  - el × aparece en los ítems del checklist y en la esquina de cada botón de servicio;
  - en escritorio se ve al pasar el cursor; en pantallas táctiles, siempre;
  - solo se dibuja con `catalogos.eliminar`, y el servidor lo vuelve a exigir (403).

  No hay modal:
  - el ítem sale con animación;
  - se quita su línea de Observaciones si estaba marcado;
  - aparece el toast "Ítem eliminado. · Deshacer" durante 5 s;
  - si nadie deshace, el servidor borra el ítem del catálogo;
  - Deshacer lo restaura, también en Observaciones, en el mismo lugar.

  El × de un servicio:
  - **no agrega** el servicio a la orden;
  - si la OT abierta ya tenía esa línea, queda como ítem libre con su descripción y precio;
  - las líneas guardadas en otras OT conservan los suyos.
- **B.3:** el técnico se muestra solo con su nombre. Era el único lugar que mostraba la especialidad; el listado y el PDF ya mostraban solo el nombre.
- **B.4, resumen de la OT:**
  1. técnico arriba (media fila);
  2. totales con "Incluir IVA";
  3. junto al TOTAL, el segmentado **Pendiente | Pagado** y la forma de cobro, que con Pendiente va deshabilitada y en "—" y al pasar a Pagado se enciende con una transición;
  4. el aviso "Falta: …" al final.
- **B.5:** **Facturar · Ver / Editar · Etiqueta QR** en cada fila. Facturar muestra el toast info "La facturación estará disponible próximamente." sin ir al servidor. Quedan marcados los `// TODO FACTURACION`; no hay rutas ni lógica.
- **B.6, Sedes** (`/panel/sedes`, permisos `sedes.*`, en el menú Administración):
  - tabla: Nombre · Dirección · Teléfono · Principal · Empleados · Acciones;
  - formulario en el modal global: Nombre*, Dirección*, Teléfono (solo dígitos) y "Sede principal";
  - siempre hay **exactamente una** principal: marcar otra desmarca la anterior en una transacción, y la única no se desmarca ni se elimina;
  - una sede con empleados, OT, citas o registros de inventario o facturas no se elimina. El mensaje dice cuáles y cuántos, por ejemplo "tiene 1 empleado, 2 órdenes de trabajo y 1 cita";
  - la caché de catálogos se invalida al guardar o borrar;
  - en la OT sigue la regla de siempre: con varias sedes hay un selector con la del usuario; con una, solo el texto.

## 2. Tokens de color finales

| Token | Hex | Uso |
|---|---|---|
| `azul-900` | `#071E3D` | Insignia "Entregado" |
| `azul-800` (azul) | `#0B2D5B` | Sidebar, encabezado del portal, títulos, botón primario, enlaces, totales |
| `azul-700` | `#123E7A` | Hover del primario e ítem activo del menú |
| `azul-600` | `#1A4F96` | Info (toast, íconos) |
| `azul-100` | `#E3EAF4` | Fondo de "En proceso" e info |
| `azul-50` | `#F1F5FA` | Hover de filas y botones secundarios |
| `amarillo-600` | `#D99F00` | Hover del botón acento |
| `amarillo-500` (amarillo) | `#F4B400` | Botón acento, barra del ítem activo, anillo de foco, número de sección, paso actual del stepper |
| `amarillo-100` | `#FDF1CC` | Etiqueta "Destacado", resaltado de fila nueva |
| `amarillo-50` | `#FFF9E6` | (reservado) |
| `gris-700` | `#4B5259` | Texto secundario |
| `gris-500` | `#6B7280` | Placeholder, íconos de campo y de estados vacíos |
| `gris-400` (gris) | `#9FA6AD` | Interruptor apagado, hover de bordes. Nunca texto |
| `gris-200` | `#D9DDE1` | Bordes |
| `gris-100` | `#EEF0F2` | Fondo de "Recibido", campos deshabilitados |
| `gris-50` | `#F6F7F8` | Fondo de página |
| `grafito` | `#17191D` | Texto principal |
| `blanco` | `#FFFFFF` | Superficies |
| `exito` / `exito-suave` | `#15803D` / `#DCFCE7` | Listo para entrega, Pagado, WhatsApp |
| `peligro` / `peligro-suave` | `#B91C1C` / `#FEE2E2` | Cancelado, errores, eliminar |
| `advertencia` / `advertencia-suave` | `#B45309` / `#FEF3C7` | Cobro pendiente, aviso "Falta" |

## 3. Contrastes verificados (WCAG 2.1, fórmula de luminancia relativa)

| Combinación | Colores | Contraste | AA |
|---|---|---:|---|
| Grafito sobre blanco | `#17191D` / `#FFFFFF` | 17.60:1 | Sí |
| Grafito sobre gris 50 (fondo) | `#17191D` / `#F6F7F8` | 16.41:1 | Sí |
| Gris 700 sobre blanco (texto secundario) | `#4B5259` / `#FFFFFF` | 7.92:1 | Sí |
| Gris 700 sobre gris 50 | `#4B5259` / `#F6F7F8` | 7.39:1 | Sí |
| Gris 700 sobre gris 100 (Recibido, campo deshabilitado) | `#4B5259` / `#EEF0F2` | 6.94:1 | Sí |
| Gris 500 sobre blanco (placeholder, íconos) | `#6B7280` / `#FFFFFF` | 4.83:1 | Sí |
| Azul 800 sobre blanco (títulos, enlaces, secundario) | `#0B2D5B` / `#FFFFFF` | 13.63:1 | Sí |
| Azul 800 sobre azul 50 (hover) | `#0B2D5B` / `#F1F5FA` | 12.45:1 | Sí |
| Blanco sobre azul 800 (primario, encabezado del portal) | `#FFFFFF` / `#0B2D5B` | 13.63:1 | Sí |
| Blanco sobre azul 700 (hover, ítem activo) | `#FFFFFF` / `#123E7A` | 10.52:1 | Sí |
| Blanco al 85 % sobre azul 800 (menú) | `#DAE0E6` / `#0B2D5B` | 10.25:1 | Sí |
| Azul 100 al 70 % sobre azul 800 (títulos de grupo) | `#A2B1C6` / `#0B2D5B` | 6.26:1 | Sí |
| Blanco al 55 % sobre azul 800 (Inventario atenuado) | `#91A0B5` / `#0B2D5B` | 5.13:1 | Sí |
| Azul 100 sobre azul 800 (subtítulo del hero) | `#E3EAF4` / `#0B2D5B` | 11.26:1 | Sí |
| Grafito sobre amarillo 500 (acento, número de sección, contador) | `#17191D` / `#F4B400` | 9.53:1 | Sí |
| Grafito sobre amarillo 600 (hover del acento) | `#17191D` / `#D99F00` | 7.47:1 | Sí |
| Grafito sobre amarillo 100 (Destacado) | `#17191D` / `#FDF1CC` | 15.61:1 | Sí |
| Éxito sobre éxito suave (Listo, Pagado) | `#15803D` / `#DCFCE7` | 4.57:1 | Sí |
| Peligro sobre peligro suave (Cancelado) | `#B91C1C` / `#FEE2E2` | 5.30:1 | Sí |
| Advertencia sobre advertencia suave (Pendiente) | `#B45309` / `#FEF3C7` | 4.51:1 | Sí (justo) |
| Azul 800 sobre azul 100 (En proceso, info) | `#0B2D5B` / `#E3EAF4` | 11.26:1 | Sí |
| Blanco sobre azul 900 (Entregado) | `#FFFFFF` / `#071E3D` | 16.64:1 | Sí |
| Peligro sobre blanco (errores) | `#B91C1C` / `#FFFFFF` | 6.47:1 | Sí |
| Éxito sobre blanco (WhatsApp) | `#15803D` / `#FFFFFF` | 5.02:1 | Sí |
| Azul 600 sobre blanco (ícono info) | `#1A4F96` / `#FFFFFF` | 8.07:1 | Sí (≥ 3:1 en íconos) |
| Amarillo 500 sobre blanco | `#F4B400` / `#FFFFFF` | 1.85:1 | **No**: por eso nunca se usa como texto sobre blanco |
| Gris 400 sobre blanco | `#9FA6AD` / `#FFFFFF` | 2.46:1 | **No**: nunca se usa para texto ni para íconos con significado (los íconos de estado vacío pasaron a gris 500) |

## 4. Tests

| | Antes | Después |
|---|---|---|
| SQLite (`php artisan test --parallel --processes=3`) | 375 pasan | **411 pasan, 0 fallan** |
| MySQL 3307 (`composer test:mysql`) | 375 + 1 en serie | **411 + 1 en serie, 0 fallan, 8 omitidos** (los mismos de antes: reconstruyen esquemas solo en SQLite) |
| `npm run build` | — | sin errores (CSS 61 KB / 12 KB gzip; JS 26 KB / 9 KB gzip) |

**Tests nuevos:**
- `PortalRedisenoTest` (7): hero, segmentado e ícono; placa → ficha; cédula → tarjetas; estado vacío (y el error de formato sigue bajo el campo); tarjeta + stepper (paso completo y actual) + línea de tiempo, sin precios ni fotos; vacíos sin órdenes; pie con la sede principal; íconos optimizados (medidas y peso) referenciados en el portal, el formulario de vehículo, el listado de OT y la ficha.
- `OrdenesBorradoRapidoTest` (9): el × solo con permiso; borrar ítem y servicio con permiso; el ítem marcado en una orden se desactiva; deshacer no llama al servidor; 403 sin permiso; el servicio borrado no agrega línea y las líneas guardadas conservan descripción y precio; la OT con la línea convertida en libre se guarda.
- `OrdenesResumenTest` (3): el técnico solo con su nombre (select y listado); el orden técnico → totales → cobro → "Falta"; el segmentado respeta las reglas de la forma de cobro.
- `OrdenesFacturarTest` (1): Facturar en cada fila, en su orden, con su toast, sin rutas de facturación ni acción en el servidor.
- `SedesTest` (11): columnas y menú; crear, editar y eliminar (auditado, caché invalidada); validación; exactamente una principal; no se borra la principal; el mensaje con los registros; inventario también bloquea; 403 al entrar sin `sedes.ver` y en las acciones sin escritura; el selector de la OT con una o varias sedes; migración de Matriz (idempotente).
- `ColoresCorporativosTest` (3, unitario): los tokens con su valor; `config('taller.colores')` igual al `@theme`; sin paleta anterior ni hex sueltos en `resources/`.

**Ajustados:**
- `MovimientoCssTest`: bucles nombrados y apagados con movimiento reducido; degradados solo en el brillo y el shimmer.
- `NavegacionTest`: la barra de progreso en amarillo y el botón "Acceso personal".
- `TallerModulosTest`: el texto "Acceso personal".
- `MiCuentaTest`: el enlace en el menú flotante.
- `OtResumenTest`: el segmentado de cobro.
- `HumoAccionesLivewireTest`: escenarios de Sedes y del borrado rápido, con ids inexistentes y repetidos.
- `MedicionPantallasTest`: mide Sedes.

## 5. Consultas por pantalla

Medido con `php vendor/bin/phpunit --group=medicion` (SQLite, Debugbar apagado, caché caliente, mediana de 21 cargas). Resultado en `storage/app/medicion/rediseno.md`. "Antes" es `admin-ajustes.md` (26/11).

| Pantalla | Consultas antes | Consultas después | ms antes | ms después | HTML KB antes → después |
|---|---:|---:|---:|---:|---|
| Órdenes (listado) | 7 | 7 | 22.1 | 52.2 | 23.5 → 34.5 |
| Nueva OT | 0 | 0 | 42.7 | 69.1 | 46.9 → 59.6 |
| Editar OT | 7 | 7 | 49.9 | 77.2 | 51.2 → 63.3 |
| Vehículos (listado) | 4 | 4 | 30 | 53.1 | 21 → 29.4 |
| Ficha vehículo | 7 | 7 | 20.6 | 44.7 | 16.4 → 25.2 |
| Clientes | 3 | 3 | 34.1 | 54.8 | 28.9 → 37.7 |
| Empresas colaboradoras | 2 | 2 | 19.6 | 38.1 | 18.3 → 26.5 |
| Citas | 5 | 5 | 25.1 | 47.5 | 23.6 → 32.3 |
| Empleados | 5 | 5 | 38.5 | 62.2 | 28.2 → 36.6 |
| **Sedes (nueva)** | — | **1** | — | 49.8 | — → 26.2 |
| Catálogos | 0 | 0 | 19.7 | 37.3 | 20.1 → 28.4 |
| Datos del taller / Mi perfil | 0 | 0 | 18 / 17.6 | 37.4 / 34.1 | +8 KB |
| Sistema (Auditoría, Sesiones, Eliminados, Estado, Logs) | 0–1 | 0–1 | 13–15 | 32–49 | +8 KB |
| Portal · Inicio | 0 | 0 | 8.1 | 17.8 | 5.7 → 10.2 |
| Portal · Vehículo (QR) | 3 | 3 | 16.8 | 38 | 11.2 → 20.5 |

- **Consultas: ninguna pantalla sumó ninguna.** Sedes hace 1 (sedes con `withCount` de empleados).
- El borrado rápido hace 1 petición, solo cuando vence el "Deshacer"; los clics del segmentado, del × y de Facturar hacen 0.
- **El tiempo de render del servidor subió (~+20–30 ms por página) y el HTML creció ~8 KB.** La causa son los íconos SVG en línea (`<x-icono>`): unos 15 en el menú y 3 en los toasts, cada uno un componente Blade. Siguen siendo tiempos bajos, pero es la mayor regresión de la sesión; se ve en el riesgo 1.

## 6. Decisiones tomadas

1. **Componentes vs. clases:** `<x-boton>` y los demás se crearon y se usan en lo nuevo y en las acciones principales. Las 92 apariciones de `class="btn…"` en las vistas no se reescribieron una por una: las clases `.btn-*` **son** la implementación del componente y se ven igual. Reescribirlas habría sido mucho cambio sin efecto visible.
2. **Animación de la página:** el contenedor solo hace fundido (`.pagina-entra`). El `translateY(4px)` va en los bloques hijos (`.escalonado`), porque un `transform` en el contenedor rompe los `position: fixed` del modal (ver `ModalGlobalTest`).
3. **Transiciones de color:** los hover del menú, las filas y el interruptor usan transiciones de color de 120–150 ms, como pide el diseño ("transición de 150 ms"). Solo repintan y no fuerzan reflow. Lo que se mueve va solo con `transform` y `opacity`.
4. **Bucles permitidos:** el diseño pide el spinner, el shimmer y el pulso del stepper. Son las únicas animaciones infinitas; el test lo vigila y las tres se apagan con `prefers-reduced-motion`.
5. **Toasts:** 4 s; los de error, 8 s, porque traen un código ERR que el usuario puede querer anotar; los de "Deshacer", 5 s. Se mantuvo el aviso de fallos de Livewire.
6. **Borrado rápido:**
   - es diferido en el navegador, como pide la tarea: no hay "restaurar" en el servidor porque el servidor no borra hasta que vence el toast;
   - al navegar dentro del panel, los pendientes se confirman antes de salir;
   - si se cierra la pestaña dentro de los 5 s, el borrado puede no llegar y el ítem queda en el catálogo (lo conservador);
   - el × no aparece en los ítems propios de OT antiguas (`manual`), que no están en el catálogo.
7. **Ítem de checklist ya usado en alguna orden:** se **desactiva** en vez de borrarse. Así se respeta la regla de Catálogos ("un ítem marcado en alguna orden no se elimina, se desactiva") y desaparece igual del catálogo y de las órdenes nuevas.
8. **Línea convertida en ítem libre:** si el servicio borrado tenía precio 0, el ítem libre exige un precio mayor que 0 al guardar (es la regla del ítem libre). Pasa lo mismo al editar una OT cuyo servicio ya se había borrado.
9. **Facturar:** el toast sale en el navegador (Alpine), sin petición. El `// TODO FACTURACION` está en `Ordenes\Listado` (donde irá `facturar()`) y en la vista.
10. **Sedes:**
    - el `codigo` interno (NOT NULL, UNIQUE) se genera de las iniciales;
    - `activa` no se edita (todas son activas);
    - también bloquean el borrado `movimientos_inventario` y `facturas`, porque tienen clave foránea a la sede y borrarla daría un error de BD;
    - el teléfono acepta de 7 a 10 dígitos;
    - el nombre es único sin distinguir mayúsculas, tildes ni espacios;
    - la primera sede del taller es principal aunque no se marque.
11. **Matriz:** la BD local no tenía una sede "Matriz", así que la migración la creó (código `MTZ`, teléfono del taller) y la dejó como principal. **Quito Norte y Quito Sur no se tocaron**: el dueño decide desde la pantalla. En una BD sin fila `empresa` (instalación nueva, tests) la migración no hace nada, porque el seeder ya crea Matriz.
12. **Portal:**
    - la consulta sigue llevando a `/q/{token}` con `wire:navigate` (sin recarga), igual que el QR;
    - "no encontrado" sigue siendo un error de `valor`, como esperan los tests, pero se muestra como estado vacío con ícono;
    - el WhatsApp se conserva;
    - no se agregaron fotos ni datos nuevos (el combustible ya era público en la ficha del vehículo del panel y no es sensible).
13. **Ícono sobre azul:** el logo del taller va sobre una pastilla blanca en el encabezado azul, para que un logo oscuro se siga viendo.
14. **Bordes de los inputs en gris 200:** es lo que pide el diseño, pero contrastan 1.4:1 con el blanco y WCAG 1.4.11 pide 3:1 para el borde de un control. Lo compensan la etiqueta visible, el borde gris 400 al pasar el cursor y el anillo de foco. Queda anotado como riesgo en `ARQUITECTURA.md` §15.
15. **Restos del starter kit y Flux:** se borraron las vistas sin uso y el import de `flux.css`. El paquete sigue instalado: no se tocó `composer.json`.
16. **Commits:**
    - los siete pedidos;
    - uno chico, `test(ordenes)`, que actualiza una aserción de `OtResumenTest` que esperaba el `<select>` de cobro;
    - el de documentación.

    `ColoresCorporativosTest` y la config `taller.colores` entraron en `style(panel)`, junto con los PDF que la usan.

## 7. Cómo probar a mano

URL base: `http://taller-automotriz.test:8080`. Usuarios (contraseña = cédula): María `1710000009` (Administrador) y Super Administrador Uno `1729057412` (Superadmin).

Antes de probar: `npm run build` (o `npm run dev`) para cargar el CSS y el JS nuevos.

| Dónde | Qué hacer | Qué mirar |
|---|---|---|
| `/` (móvil y escritorio) | Abrir el portal | Encabezado azul con el nombre en blanco, hero azul y la tarjeta superpuesta. El segmentado Placa \| Cédula / RUC desliza su indicador. El campo de placa está en mayúsculas espaciadas, con el ícono de vehículo. El botón amarillo tiene un brillo al pasar el cursor |
| `/` | Buscar `PBA-4521` | Lleva a la ficha sin recargar |
| `/` | Buscar `ZZZ-9999` | Tarjeta con ícono: "No encontramos un vehículo con esa placa…" |
| `/` | Cédula/RUC `1791234567001` | Tarjetas de vehículos para elegir |
| Ficha `/q/…` de PBA-4521 | Mirar la ficha | Placa grande con el ícono; stepper con el paso actual en amarillo y pulso suave (vertical en móvil); próximo mantenimiento; línea de tiempo con "Ver más" si hay más de 5; en móvil, "Agendar cita" fijo abajo |
| `/login` | Mirar el formulario | Encabezado azul; tarjeta con sombra; botón azul con spinner al entrar |
| `/panel/ordenes` (María) | Mirar el listado | Sidebar azul con íconos y barra amarilla en el activo, que se desliza al navegar. KPI con número azul que cuenta hacia arriba y borde amarillo. "Nueva Orden de Trabajo" en amarillo. Select de estado con los colores de las insignias. En cada fila: Facturar · Ver / Editar · Etiqueta QR. "Facturar" muestra el toast info abajo a la derecha |
| Ventana de menos de 1024 px | Achicar la ventana | El menú se oculta; la hamburguesa lo abre deslizándolo con fondo oscuro; Esc o un clic fuera lo cierran |
| `/panel/ordenes/nueva` | Checklist: pasar el cursor por un ítem marcado y pulsar × | Sale con animación; su línea "- Ítem" desaparece de Observaciones; toast "Ítem eliminado. · Deshacer". Deshacer lo restaura en su lugar (y la línea). Sin Deshacer, a los 5 s ya no aparece en una OT nueva |
| Igual | Presupuesto: × en la esquina de un servicio | No se agrega a la orden; toast "Servicio eliminado. · Deshacer". Si ya estaba en la tabla, la línea pasa a "Ítem libre" con su descripción y precio; Deshacer la devuelve a "Servicio fijo" |
| Igual | Resumen | Técnico arriba (solo nombres); totales; junto al TOTAL, Pendiente \| Pagado. Con Pagado, la forma de cobro se enciende y es obligatoria; con Pendiente queda en "—". "Falta: …" va al final |
| `/panel/sedes` | Mirar la tabla | Matriz (Principal), Quito Norte, Quito Sur |
| Igual | "Marcar como principal" en Quito Sur | Matriz deja de serlo |
| Igual | Eliminar una sede con empleados | Toast de error con los registros |
| Igual | Crear una sede y eliminarla | Funciona; el modal entra con escala |
| Igual | Editar la principal | La casilla queda fija |
| Cualquier pantalla | Con "Reducir movimiento" activado en Windows | Sin desplazamientos, sin brillo, sin pulso ni shimmer |
| OT → "Imprimir OT (PDF)" y "Etiqueta QR" | Abrir ambos | Encabezados azules y franja amarilla; el logo si el taller subió uno |

> **No se probó en un navegador real.** Intenté sacar capturas con Edge en modo headless, pero no arranca en este entorno. Lo verificado:
> - el HTML entregado, los permisos, la validación y las reglas, con tests Feature en SQLite y MySQL;
> - las reglas de color y movimiento sobre el CSS fuente, con tests unitarios;
> - que `npm run build` compila sin errores.
>
> Falta revisar a mano todo lo visual de la tabla de arriba, en especial:
> - la fluidez en el EliteBook;
> - el stepper en móvil;
> - el menú deslizante;
> - el borrado con "Deshacer" (es lógica de navegador sin test automático de JS).

## 8. Riesgos / pendiente
- **Render más lento por los íconos SVG en línea** (§5): +20–30 ms y +8 KB por página. Si molesta en el EliteBook, conviene cachear el SVG del menú (es persistente: solo se renderiza en la carga completa) o usar un sprite `<symbol>` + `<use>`.
- **Lógica de navegador sin tests de JS:** el borrado diferido, el segmentado y el contador ascendente no tienen pruebas automáticas (el proyecto no tiene un runner de JS). Los tests cubren el servidor y el HTML.
- **Sedes sobrantes en la BD local** (Quito Norte y Quito Sur): borrarlas o no lo decide el dueño. Si tienen empleados u OT, la pantalla no las deja borrar y lo explica.
- **Contraseñas = cédula** en los usuarios de desarrollo: igual que antes, hay que cambiarlas antes de producción.
