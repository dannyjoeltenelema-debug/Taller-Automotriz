# Nueva OT: presupuesto, resumen y registro rápido

Rama: `feature/ajustes-panel-v2`. Fecha: 26/11/2026.

## 1. Qué se hizo

### Sección 3. Presupuesto
- **Se quitó el buscador "Agregar otro servicio"**: el input, su lista, su lógica en Alpine (filtro, grupos, teclado) y los textos que solo usaba él. Quedan los servicios destacados, "+ Agregar ítem libre" y la tabla.
- **Ítem libre con validación progresiva:**
  - "+ Agregar ítem libre" agrega una línea con el precio vacío y pone el foco en la descripción.
  - El botón queda **deshabilitado** (gris, con el tooltip "Complete la descripción y el precio del ítem anterior") mientras haya un ítem libre incompleto. Se calcula en Alpine mientras se escribe, sin peticiones.
  - Completo = descripción de 3 caracteres o más (sin espacios a los extremos), cantidad entera ≥ 1 y precio > 0.
  - El campo que falta se marca con borde `#B91C1C` y un mensaje corto ("Ingrese la descripción", "Ingrese un precio mayor a 0"). Aparece al salir del campo o al pulsar Guardar.
  - El precio acepta solo números con hasta 2 decimales (filtro `x-filtro="'decimal'"`, `inputmode="decimal"`).
  - × quita cualquier línea, incluida la incompleta, y el botón se vuelve a habilitar.
  - **Servidor** (`Formulario::reglasLineas`): para cada línea `libre`, descripción recortada de 3 a 255 caracteres, cantidad entera ≥ 1 y precio > 0 con hasta 2 decimales. Los mensajes salen en español junto a la línea. `servicio_fijo` conserva sus reglas (precio ≥ 0: el catálogo está en $0.00).

### Sección "4. Técnico y estado" eliminada; todo pasa a "4. Resumen"
- La tarjeta ya no existe. **Resumen** es la sección 4 (la 5 si el cliente tiene empresa colaboradora, porque entonces aparece "Descuento").
- Fila de 3 columnas en escritorio (1 en móvil): **Técnico asignado · Estado de cobro · Forma de cobro**. Debajo, los totales con "Incluir IVA (15%)" y la línea "Falta: …", como antes.
- **Quién recibe (asesor)** salió del formulario. Al crear se guarda el empleado del usuario logueado; al editar no cambia.
- **Estado de la orden** salió del formulario:
  - al crear, la OT nace en `OrdenTrabajo::estadoInicial()`, la primera clave de `OrdenTrabajo::ESTADOS` (hoy "Recibido");
  - al editar, el formulario ya no toca el estado;
  - el cambio de estado sigue en el **listado de OT** (select por fila, transiciones de `config/taller.php`, traza en `ot_estados`, auditoría y confirmación al entregar con cobro pendiente). No hizo falta agregar otro control.
- **Bug de forma de cobro corregido:**
  - con "Pendiente", la forma de cobro queda deshabilitada, muestra "—" y se limpia a `null` en `$wire` (Alpine, diferido) y en la BD;
  - con "Pagado", es obligatoria: "Seleccione la forma de cobro.";
  - el servidor la normaliza a `null` antes de validar (`required_if` pagado, `prohibited` si no está pagado). Al abrir una OT pendiente con forma antigua, también la limpia;
  - la **migración de datos** `2026_11_30_000001_limpia_forma_cobro_de_ot_pendientes` pone en `null` la forma de cobro de las OT pendientes. Es idempotente y no tiene `down()`.

### Modal "Registro rápido de cliente y vehículo"
- Ancho `modal-5xl` (1024 px). Dos columnas, Cliente | Vehículo, cada una con una grilla interna de 2 columnas iguales y 4 filas:

  | Fila | Cliente | | Vehículo | |
  |---|---|---|---|---|
  | 1 | Tipo de documento | Número de documento | Placa | Marca |
  | 2 | Nombre / Razón social | Teléfono WhatsApp | Modelo | Año |
  | 3 | Correo (opcional) | Empresa colaboradora | Color | Tipo de combustible |
  | 4 | Dirección (A+B) | | Fotos (A+B) | |

- Clase `.form-alineado`:
  - controles de 40 px (`h-10`);
  - etiquetas en una línea (con elipsis y `title`);
  - cada campo reserva la línea del error (`min-height`), así las filas de Cliente y Vehículo quedan a la par.
- **Fotos compactas** (`<x-fotos-vehiculo :compacto="true">`): botón y miniaturas en una fila de 40 px con scroll horizontal, y la ayuda en una línea debajo. Ocupa la misma altura que la fila de Dirección.
- Tablet (640–1023 px): Cliente arriba y Vehículo abajo, cada uno en 2 columnas. Móvil: una columna, con el cuerpo con scroll y el pie fijo (comportamiento del modal que ya existía).
- Validaciones, campos y comportamiento: sin cambios. En el listado de **Clientes**, el formulario conserva su disposición (`alineado` es opcional y solo lo usa el registro rápido).

## 2. Tests

| | Antes | Después |
|---|---|---|
| SQLite (`php artisan test --parallel`) | 337 pasan | **360 pasan, 0 fallan** |
| MySQL 3307 (`composer test:mysql`) | 337 + 1 en serie | **360 en paralelo + 1 en serie, 0 fallan (6 omitidos, los mismos de antes)** |
| `npm run build` | — | sin errores |

- **Nuevo:** `tests/Feature/OtResumenTest.php` (23 tests), que cubre:
  - ítem libre incompleto en 7 casos: sin descripción, 2 caracteres, precio 0, precio vacío, 3 decimales, cantidad decimal, cantidad 0;
  - ítem libre completo (recortado) y servicio fijo a $0.00;
  - estado inicial, asesor = usuario, y que editar no cambia el estado ni el asesor;
  - cambio de estado desde el listado, con `ot_estados` y auditoría;
  - las 3 reglas de cobro y la limpieza al editar;
  - la migración de datos;
  - crear y editar en 200 sin "Agregar otro servicio", "Técnico y estado", "Quién recibe" ni "Estado de la orden";
  - la sección "4. Resumen", la forma de cobro deshabilitada, la grilla del registro rápido y que Clientes no cambió.
- **Ajustados** (describían lo que se quitó):
  - `FormularioOtDisenoTest`: 4 tarjetas, sin `tecnico`;
  - `FormularioOtPresupuestoTest`: ya no hay buscador; el ítem libre de 3 decimales pasa a `7.34`, con el mismo total;
  - `TallerOrdenesTest`: precio `7.34`, mismos totales;
  - `CorreccionesChecklistServiciosTest`: los 3 servicios llegan como destacados;
  - `BugsVerificacionTest`: guardar una OT entregada desde el formulario ya no cambia su estado.

**Consultas por pantalla** (`--group=medicion`):

| Pantalla | Antes | Después |
|---|---:|---:|
| Nueva OT | 0 | 0 |
| Editar OT | 8 | 7 |

En Editar OT ya no se calculan los estados elegibles.

## 3. Decisiones tomadas

1. **`ot_estados` no es un catálogo** en este proyecto: es el historial de cambios. Los estados viven en `OrdenTrabajo::ESTADOS`. El estado inicial es su **primera clave** (`estadoInicial()`), no el texto "Recibido". También lo usan el observer y `estadosSiguientes()`, que antes tenían `'recibido'` escrito en el código.
2. **Cambio de estado:** ya existía en el listado de OT y no hay pantalla de detalle aparte (el detalle es el mismo formulario). Por eso no se agregó otro control "Cambiar estado".
3. **Usuario sin empleado vinculado** (p. ej. un superadmin desvinculado): `asesor_id` es NOT NULL y apunta a `empleados`, así que no se puede guardar "el usuario". Para ese caso queda un select "Registrar a nombre de" en la fila del Resumen. Los usuarios con empleado no lo ven.
4. **Numeración:** "Resumen" es la 4 sin descuento y la 5 cuando aparece la sección "Descuento" (la numeración es corrida).
5. **Cantidad entera** solo para el ítem libre. Al abrir una OT, las cantidades `2.00` se muestran como `2`. Si una OT antigua tiene un ítem libre con cantidad fraccionaria, habrá que corregir la línea para volver a guardarla.
6. **Precio vacío** al agregar un ítem libre (antes `0.00`), para que se escriba directo.
7. Un error del servidor en una línea libre se oculta en cuanto el navegador ve corregido ese campo.
8. Estados de cobro como constante `OrdenTrabajo::ESTADOS_COBRO` (y `COBRO_PAGADO`), en lugar de `['pendiente', 'pagado']` escrito en la regla.
9. `<x-campo>` ahora lleva la clase `campo` y el `title` en la etiqueta, en todas las pantallas. Sin efecto visual fuera de `.form-alineado`.

## 4. Cómo probar a mano

URL: `http://taller-automotriz.test:8080/panel/ordenes/nueva`, con el usuario `1710000009` (administrador).

| Qué hacer | Qué debe pasar |
|---|---|
| Mirar la sección 3 | No hay "Agregar otro servicio". Están los 3 servicios destacados y "+ Agregar ítem libre" |
| Pulsar "+ Agregar ítem libre" | Aparece una línea "Ítem libre" con el foco en la descripción. El botón queda gris; al pasar el mouse dice "Complete la descripción y el precio del ítem anterior" |
| Escribir "ab" y salir del campo | Borde rojo y "Ingrese la descripción (mínimo 3 caracteres)" |
| Escribir "Alineación", precio "12,555" | El precio queda en `12.55` (punto, 2 decimales). El botón se habilita al instante |
| Agregar otro ítem libre y quitarlo con × sin llenarlo | Se quita y el botón vuelve a estar habilitado |
| Dejar un ítem libre sin precio y pulsar Guardar | No guarda; "Ingrese un precio mayor a 0" junto a la línea |
| Sección 4. Resumen | Técnico asignado · Estado de cobro · Forma de cobro; debajo, los totales. No hay "Técnico y estado", "Quién recibe" ni "Estado de la orden" |
| Estado de cobro = Pendiente | Forma de cobro deshabilitada, en "—" |
| Pagado sin forma → Guardar | "Seleccione la forma de cobro." junto al campo |
| Pagado → Efectivo → volver a Pendiente | La forma vuelve a "—" y se guarda vacía |
| Guardar una OT completa | Queda en "Recibido" y el asesor es el empleado del usuario. El estado se cambia desde `/panel/ordenes` |
| "+ Nuevo Cliente / Auto" en 1366×768 | Cliente y Vehículo en dos columnas con las filas a la par; Fotos al lado de Dirección; sin scroll interno; Cancelar y Guardar visibles |
| Achicar la ventana (<1024 px y <640 px) | Primero Cliente debajo de Vehículo en 2 columnas; luego una sola columna con el pie fijo |

> **No se probó en un navegador real.** Lo verificado: tests Feature (HTML que se entrega, validación y guardado) y `npm run build`. Faltan por revisar a mano: el comportamiento de Alpine (botón deshabilitado en vivo, bordes rojos, limpieza de la forma de cobro) y la alineación del modal en 1366×768, tablet y móvil.

## 5. Riesgos / pendiente
- Sin el buscador, **un servicio activo que no sea destacado no se puede agregar a una OT** (hoy los 3 del catálogo son destacados; el tope es 4). Si se crean más servicios, habrá que destacarlos o volver a pensar el acceso.
- En navegadores donde un botón deshabilitado no muestra `title`, el tooltip va en el contenedor del botón.
