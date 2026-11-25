# Informe — Correcciones: checklist, servicios y CRUD de clientes y vehículos

- Rama: `feature/ajustes-panel-v2` (ya era `feature/*`; se trabajó en ella). Sin push.
- Sin paquetes nuevos. Inventario y Facturación no se tocaron.
- BD local: solo `php artisan migrate` (aditivo). Respaldo previo (temporal, cópielo si lo quiere):
  `C:\Users\SEBAST~1\AppData\Local\Temp\claude\48522c09b58213fd\ddd62d92-5259-47aa-944b-e38c874c8154\scratchpad\respaldo-antes-correcciones.sql`

## 1. Qué se hizo

### Checklist de recepción
- Migración de datos `2026_11_29_000001_vacia_catalogo_checklist`: borra los 8 ítems precargados. No hay FK hacia `checklist_items` (cada OT guarda su checklist en JSON, por nombre), así que el checklist y las observaciones de las OT existentes no cambian. El seeder ya venía vacío.
- Viñetas automáticas en "Observaciones generales / Motivo de ingreso": directiva Alpine reutilizable `x-vinetas` (`resources/js/app.js`), sin peticiones por tecla. Funciona así:
  - el primer carácter de una línea antepone `- `;
  - Enter abre `- ` en una línea nueva; Enter sobre una viñeta vacía la quita;
  - al pegar, cada línea no vacía queda con `- ` (sin duplicar);
  - Backspace justo después de `- ` borra el guion;
  - marcar un ítem agrega `- Nombre` y desmarcarlo quita esa línea (como ya pasaba), y ahora reutiliza una viñeta vacía al final.
- El servidor normaliza al guardar (`App\Support\TextoVinetas`): sin líneas vacías ni viñetas sueltas, y `- ` en cada línea. La sincronización con Livewire sigue diferida (`$wire.entangle`, se envía al guardar).

### Servicios
- Migración de datos `2026_11_29_000002_reduce_catalogo_servicios`: quedan solo *Cambio de aceite de motor* (Mantenimiento preventivo), *Lavado exterior* y *Limpieza interior completa* (Limpieza y estética). Los 3 quedan activos y destacados; el resto se **borra**.
  - Si alguno ya existía (sin importar mayúsculas ni tildes), conserva su precio. Si se crea, va con 0.00. En su BD ninguno existía: los 3 quedaron en 0.00.
- `ot_items.servicio_id` ya era `nullOnDelete`. La migración igual lo pone en `null` antes de borrar. Las líneas conservan descripción, cantidad y precio. En su BD, 15 líneas antiguas quedaron así.
- Una línea antigua `servicio_fijo` sin servicio se edita como ítem libre. Si no, la OT ya no se podía volver a guardar.
- El buscador "Agregar otro servicio" ahora lista todos los activos, también los destacados (con 3 destacados se habría quedado vacío). Agrupa por categoría real. El grupo "Otros" solo aparecería con un servicio sin categoría.
- Seeder: siembra solo los 3. En el seeder de demo, los trabajos que ya no están en el catálogo van como ítem libre.
- Se mantiene el tope de 4 destacados.

### Clientes y vehículos
- **Clientes**: acciones **Ver · Editar · + Vehículo · Eliminar**. "Eliminar" es texto rojo `#B91C1C` sin relleno (`.btn-texto-peligro`).
  - "Ver" abre un modal con: datos, empresa colaboradora, vehículos (con enlace) y las últimas OT (código, fecha, estado, total, con enlace). Cuántas OT muestra lo fija `taller.clientes.ultimas_ordenes` (10).
  - `?ver=ID` abre ese detalle. Lo usa el enlace "Propietario" de la ficha del vehículo.
- **Vehículos**: acciones **Ver** (la ficha existente) **· Editar · Etiqueta QR · Eliminar**.
- **Borrado definitivo** (`App\Services\BorradoDefinitivo`):
  - Se bloquea si hay OT o citas (del cliente o de cualquiera de sus vehículos) y muestra "No se puede eliminar: el cliente tiene N órdenes de trabajo. Se conserva por el historial."
  - Se revisa al confirmar y otra vez dentro de la transacción, con la fila bloqueada.
  - Borra las filas de fotos, los vehículos y el cliente. Los archivos de fotos se borran **después del commit**; si el disco falla, queda un `Log::error` y ningún registro huérfano.
  - `Cliente` y `Vehiculo` nunca usaron `SoftDeletes`, así que no aparecen en "Registros eliminados" y no hubo que tocar esa pantalla.
- **Permisos**:
  - `clientes.eliminar` y `vehiculos.eliminar` ya existían, pero el asesor también los tenía. Ahora `Permisos::RESTRINGIDOS` los reserva al administrador (el superadmin pasa siempre).
  - La migración `2026_11_29_000003` re-sincroniza los roles.
  - Policies `ClientePolicy` / `VehiculoPolicy` (`delete`): el botón se oculta con `@can` y la acción responde 403 aunque se llame directo.

## 2. Tests

| | Antes | Después |
|---|---|---|
| SQLite (`php artisan test --parallel`) | 315 pasan | **337 pasan, 0 fallan** |
| MySQL 3307 (`composer test:mysql`) | 316 (6 omitidos), según el informe v2 | **337 en paralelo + 1 en serie, 0 fallan (6 omitidos, los mismos de antes)** |

- **Nuevos:**
  - `CorreccionesChecklistServiciosTest` (10): migraciones de checklist y servicios, ítem sin duplicar, observaciones normalizadas, una OT antigua con servicio borrado (detalle, PDF, ficha y portal en 200; se vuelve a guardar).
  - `ClientesVehiculosEliminarTest` (12): borrado definitivo con fotos (`Storage::fake`), bloqueo por OT y por citas, asesor 403, ver detalle, falla del disco, editar con la misma placa y otro propietario.
  - Escenarios nuevos en `HumoAccionesLivewireTest`.
- **Ajustados (describían el catálogo anterior):**
  - `SeedersTest`: 3 servicios en vez de 30.
  - `FormularioOtPresupuestoTest`: 3 servicios.
  - `CatalogosTest`: el quinto destacado y el servicio inactivo se crean en el test.
  - `FormularioOtChecklistTest` y `MontajeComponentesTest`: observaciones con `- `.
- `npm run build`: sin errores.

**Consultas por pantalla** (`--group=medicion`): Clientes 3, Vehículos 4, Nueva OT 0, Editar OT 8, Ficha de vehículo 7. Son las mismas que en v2.

**Acciones nuevas:**

| Acción | Consultas |
|---|---:|
| Ver cliente | 8 |
| Confirmar eliminar (cliente) | 5–7 |
| Eliminar cliente | 10 |
| Confirmar eliminar (vehículo) | 9 |
| Eliminar vehículo | 13 |

Las acciones incluyen el re-render del listado y la auditoría.

## 3. Decisiones tomadas

1. **Checklist:** se borran solo los 8 ítems precargados, por nombre normalizado. En otra BD, los ítems que ya agregaron los usuarios se conservan.
2. **La rama actual** (`feature/ajustes-panel-v2`) es `feature/*`: no se creó `feature/correcciones-checklist-crud`.
3. **Buscador de servicios:** incluye también los destacados. Si no, quedaba vacío.
4. **Líneas antiguas sin servicio:** se editan como ítem libre. En la BD siguen como `servicio_fijo` hasta que alguien vuelva a guardar esa OT.
5. **"Ver" cliente** es un modal (no había página de detalle). **"Ver" vehículo** es la ficha existente.
6. **Bloqueo por citas del cliente:** cuenta las citas de sus vehículos. Las citas no tienen `cliente_id`, y no se cruzan por nombre ni por teléfono.
7. **Las fotos** se borran en una sola consulta, sin eventos por foto. La auditoría queda en el vehículo y el cliente eliminados.
8. **Sin eliminar en la ficha del vehículo**, porque no se pidió. Está en el listado.
9. **El listado de vehículos no suma una columna "OT"**, porque no se pidió. El bloqueo cuenta las OT al confirmar.
10. **Observaciones al prellenar desde una cita:** quedan como `- Cita: motivo` y `- observación`.
11. **Al editar una OT antigua** cuyas observaciones no tenían `- `, guardarla las normaliza y deja ese cambio en la auditoría.

## 4. Cómo probarlo

URL: `http://taller-automotriz.test:8080`. En su BD actual la contraseña es la de siempre. Después de `migrate:fresh --seed`, contraseña = cédula.

| Usuario | URL | Qué verificar |
|---|---|---|
| `1710000009` (administrador) | `/panel/ordenes/nueva` | El checklist dice que no hay ítems. Escribir en Observaciones pone `- `; Enter abre otra viñeta y Enter sobre una vacía la quita; al pegar varias líneas cada una queda con `- `. Agregar "Antena" marca el ítem y agrega `- Antena` |
| | ídem, "Agregar otro servicio" | Solo los 3, bajo "Mantenimiento preventivo" y "Limpieza y estética". Sin "Otros" |
| | `/panel/ordenes/1/editar` | Las líneas antiguas (p. ej. "Cambio de aceite y filtro") siguen con su precio, como ítem libre. Guardar funciona |
| | `/panel/clientes` | Ver (modal con vehículos y OT); Eliminar un cliente con OT muestra el aviso. Crear un cliente nuevo con un vehículo y eliminarlo: desaparece y baja "N registros" |
| | `/panel/vehiculos` | Ver · Editar · Etiqueta QR · Eliminar. Un vehículo con OT avisa; uno nuevo sin historial se elimina con sus fotos |
| | `/panel/vehiculos/1` | "Propietario" enlaza al detalle del cliente |
| `1712345675` (asesor; existe solo tras `migrate:fresh --seed`) | `/panel/clientes`, `/panel/vehiculos` | No ve "Eliminar"; Ver, Editar y + Vehículo sí |
