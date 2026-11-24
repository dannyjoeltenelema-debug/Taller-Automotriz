# Informe — Ajustes del panel v2

- Rama: `feature/ajustes-panel-v2` (creada desde `feature/formulario-ot`). Sin push, sin tocar `main` ni `develop`.
- Inicio: 2026-11-24 01:15 · Cierre: 2026-11-24 ~02:25 (dentro del límite de 4 h 59 min).
- Sin paquetes nuevos de Composer ni de npm. Inventario y Facturación no se tocaron (`// TODO INVENTARIO` y las líneas `producto` siguen).

## Lo primero que debe hacer

```powershell
git checkout feature/ajustes-panel-v2
php artisan migrate:fresh --seed     # deja su BD local con los seeders nuevos (solo Avianca, sede Matriz, 4 destacados…)
npm run build
php artisan optimize:clear
```

En su BD local solo corrí `php artisan migrate` (aditivo): **conserva los datos demo viejos** (sedes Quito Norte/Sur, 13 empresas, servicios antiguos sin destacados). Hasta el `migrate:fresh --seed` verá un selector de sede y ningún botón destacado.

## 1. Fases

| Fase | Estado |
|---|---|
| 1. Modales y layout | Completa |
| 2. BD y seeders | Completa |
| 3. Formulario de OT y registro rápido | Completa |
| 4. Servicios unificados | Completa |
| 5. Fotos, vehículo, clientes, empresas | Completa |
| 6. Empleados, catálogos y permisos | Completa |
| 7. Verificación | Completa |
| 8. Pulido | Accesibilidad, responsive (360/768/1366/1920), índices, caché y limpieza: hechos. `#[Lazy]` adicional: no se aplicó (ninguna pantalla lo necesita, ver §5) |

## 2. Commits

| Hash | Mensaje |
|---|---|
| `19d42f4` | fix(ui): modal global reutilizable, overlay a pantalla completa y bloqueo de scroll |
| `7429db5` | feat(db): modelo en texto libre, fotos de vehículo, descuento por orden, roles finales y seeders |
| `bef12ff` | feat(ordenes): formulario en una columna, recepción con checklist y QR, descuento por orden, registro rápido rediseñado (incluye los servicios destacados de la Fase 4) |
| `66a275d` | feat(vehiculos): fotos privadas comprimidas y QR en modal |
| `1208dd4` | fix(clientes,empresas): diseño, validaciones reutilizables y conteos |
| `39a02a0` | feat(empleados): pantalla unificada con acceso al sistema y permisos por rol |
| `00bda7a` | test: humo de rutas por rol, validaciones, descuento, fotos y permisos |
| `f69e700` | refactor(db): índices para búsqueda de vehículos y listado de empleados |
| `0d8b1a1` | feat(ui): etiquetas asociadas, foco al primer error y ajustes responsive a 360 px |
| `33c1682` | docs: actualiza arquitectura y README |

**Aviso:** de `7429db5` a `39a02a0` los commits son cortes por tema de un mismo cambio de esquema y, sueltos, **no pasan los tests** (los viejos describen el comportamiento anterior). Desde `00bda7a` está todo en verde.

## 3. Tests

| | Antes | Después |
|---|---|---|
| SQLite (`php artisan test`) | 201 pasan | **315 pasan, 0 fallan** |
| MySQL 3307 (`taller_automotriz_test`) | 202 (1 omitido) | **316 (6 omitidos), 0 fallan** |

Las dos corridas son sobre el código final de la rama.

Tests eliminados o cambiados con motivo:
- **Eliminado:** edición del % de la empresa colaboradora (el % ya no existe). Lo cubre `DescuentoOrdenTest`.
- **Eliminados de `SistemaTest`:** 3 de "Usuarios y roles" (pantalla retirada). Los cubre `EmpleadosAccesoTest`. La contraseña temporal autogenerada ya no existe: se reemplaza por el campo contraseña.
- **Eliminado:** tope de ítems "propios" del checklist (ahora van al catálogo); se prueba el tope total.
- **Omitidos en MySQL (5 nuevos):** re-ejecutan una migración antigua que necesita columnas ya retiradas (DDL dentro de la transacción). En SQLite sí corren.
- Nuevos: `SeedersTest`, `ClienteValidacionesTest`, `DescuentoOrdenTest`, `FotosVehiculoTest`, `EmpleadosAccesoTest`, `CatalogosTest`, `RutasPanelTest`, `ModalGlobalTest`.

Además lo probé en un navegador real (Brave sin ventana, perfil temporal) contra Apache: modales, filtros, combobox, checklist, descuento, fotos (subir, tope de 8, quitar, guardar, visor, eliminar), QR y navegación. Sin errores de consola. `route:cache` y `view:cache` corren sin error y quedaron limpios. `laravel.log`: 0 errores del entorno local durante el trabajo.

## 4. Causa real del "microcorte negro" y del overlay recortado

- **Microcorte negro:** los modales llevaban `wire:transition`. En Livewire 4 eso hace `document.startViewTransition()` de **toda la página en cada respuesta**, aunque solo cambie un `<select>`: el navegador congela, fotografía y recompone la pantalla, con el fondo oscuro encima. Lo agravaba `wire:model.live` en el tipo de documento (una petición y un render de toda la OT por cambio). Arreglo: se quitó `wire:transition` de todo el panel, los modales usan `x-show`, el tipo de documento es local (0 peticiones) y el registro rápido es un componente hijo. Medido: 0 View Transitions y el mismo nodo del modal antes y después de cambiar el tipo y de guardar con errores.
- **Franja blanca y modal cortado:** `.pagina-entra` dejaba aplicado un `transform` (animación con `both`). Un ancestro con `transform` pasa a ser la referencia de `position: fixed` y encierra su `z-index`. Arreglo: el modal se teletransporta a `<body>` y la animación ya no usa `transform` ni queda aplicada. `ModalGlobalTest` lo vigila.
- **Extra:** `wire:model.blur` en Livewire 4 ya no va al servidor; se corrigió a `.live.blur` donde hacía falta (placa, documento, próximo km, placa de la cita).

## 5. Consultas por pantalla (caché de catálogos caliente)

| Pantalla | Consultas | | Pantalla | Consultas |
|---|---:|---|---|---:|
| Órdenes (listado) | 7 | | Empresas colaboradoras | 2 |
| Nueva OT | 0 | | Citas | 5 |
| Editar OT | 8 | | Empleados | 5 |
| Vehículos (listado) | 4 | | Catálogos | 1 |
| Nuevo / editar vehículo | 0 / 4 | | Datos del taller | 0 |
| Ficha de vehículo (con fotos) | 7 | | Sistema (todas) | 0–1 |
| Clientes | 3 | | Portal: inicio / vehículo | 0 / 3 |

Es la medición de `--group=medicion`, con el usuario ya cargado. En una petición real se suman la sesión, el usuario, sus roles y permisos y la lectura de caché. `RendimientoConsultasTest` comprueba, con 25 registros más, que no hay N+1 y que ningún listado pasa de 10. Guardar una OT con 5 líneas: 21 consultas (INSERT de líneas y auditoría).

## 6. Decisiones tomadas sin consultar

1. **`vehiculos.marca_id` no existía** (la marca venía por el modelo): se creó y se llenó desde `modelos`.
2. **Cobro:** el prompt no lo menciona entre las 6 secciones, pero se usa para entregar; quedó dentro de "Técnico y estado".
3. **Empresas iniciales:** la migración de las 13 no se edita; el seeder borra las otras 12 si no tienen clientes. **En un servidor donde solo se corra `migrate`, aparecerán las 13.**
4. **Descuento histórico:** las OT que tenían descuento pasaron a tipo `porcentaje` con el % que resulta de sus montos, y lo conservan aunque el cliente salga de la empresa.
5. **Consulta pública:** muestra solo la etiqueta ("Descuento ROL" / "Descuento 10%"), sin montos, porque el portal no enseña precios.
6. **"Usado en órdenes" (checklist) = marcado.** Cada OT guarda todo el catálogo, también lo no marcado; con el otro criterio nada se podría eliminar.
7. Un ítem de checklist **desactivado** que alguien vuelve a escribir se usa en esa OT, pero no se reactiva solo.
8. **Cargo "Mecánico"** → Técnico (los cargos finales son 3). La clave interna de Administrador sigue siendo `admin`.
9. **Usuario asesor de prueba** (Diego Salazar, `1712345675`): se agregó para poder probar ese rol.
10. **Correo** del usuario se mantiene en Empleados (opcional): lo necesita "recuperar contraseña".
11. Un asesor que pasa a Técnico: su cuenta queda bloqueada, sin rol y desvinculada; si vuelve, se reutiliza.
12. **Nombres con apóstrofo o guion** ("O'Connor") no se aceptan: la tabla 3.3 dice solo letras.
13. **Teléfonos fijos** de clientes ya no son válidos (la regla exige 09 + 8 dígitos). Al editar un cliente antiguo con fijo habrá que corregirlo. Los datos demo se ajustaron.
14. **No son servicios** (no se sembraron): los puntos de "Atención empresarial y flotas" y "Control periódico de mantenimiento"; son funciones del sistema o tipos de cliente.
15. Precios del catálogo en 0.00. Las OT demo llevan precios de ejemplo en sus líneas, no en el catálogo.
16. Servicio usado en órdenes: no se elimina, se desactiva (mismo criterio que el checklist).
17. El checklist rechaza duplicados también por tildes (mismo `NombreNormalizado` que las empresas).
18. `.env.elitebook.bak` **no se commiteó**: es una copia de `.env` con secretos. Conviene agregarla a `.gitignore`.
19. Se conserva el indicador gris claro de carga dentro de las tablas (acotado con `wire:target`). No hay overlays oscuros.

## 7. Pendientes, riesgos y cómo probar

**Pendientes o riesgos**
- **`CLAUDE.md` quedó desactualizado** en: roles (`admin`), descuento por % de la empresa, "los ítems propios no van al catálogo", selector de convenio con %, animaciones con `wire:transition`. No lo edité porque son sus instrucciones; conviene actualizarlo antes de la próxima sesión. `docs/ARQUITECTURA.md` sí está al día (§8.11).
- La BD local ya está migrada: si vuelve a `feature/formulario-ot` **sin** restaurarla, esa rama fallará. Hay un respaldo de antes de migrar (temporal, cópielo si lo quiere): `C:\Users\SEBAST~1\AppData\Local\Temp\claude\48522c09b58213fd\5fd2e839-a02d-4ff8-add3-a729d78e5324\scratchpad\respaldo-local-antes.sql`
- En su BD local quedaron la auditoría y los inicios de sesión de mis pruebas (y la eliminación de un ítem de checklist y 4 fotos de prueba, ya borrados). Desaparecen con `migrate:fresh`.
- Sin probar en dispositivo real: la cámara del celular (`capture`) y la impresión física de la etiqueta.
- Si otra rama trae migraciones con fecha anterior a `2026_11_28`, revise el orden.

**Prueba manual** (contraseña = cédula; después de `migrate:fresh --seed`)

| Usuario | URL | Qué verificar |
|---|---|---|
| `1710000009` (administrador) | `/panel/ordenes/nueva` | Una columna; "Sede: Matriz — …"; checklist vacío; escribir un ítem y Enter → casilla marcada y línea `- Ítem`; 4 botones destacados y buscador por categoría |
| | ídem, buscar "Ana" | Bloque "Descuento — Avianca": ROL deja $0.00; % recalcula; "Cambiar cliente" lo oculta |
| | "+ Nuevo Cliente / Auto" | Cambiar Cédula/RUC/Pasaporte sin parpadeo; `ni` + Tab → Nissan; Ctrl+V con una imagen; placa repetida avisa al salir del campo |
| | `/panel/vehiculos` → Etiqueta QR | Vista previa en modal e Imprimir (sale solo la etiqueta) |
| | `/panel/vehiculos/1/editar` | Fotos: subir, quitar, guardar, visor y eliminar; tope de 8 |
| | `/panel/empresas-colaboradoras` | Solo Avianca, con clientes y vehículos contados; Eliminar avisa cuántos clientes tiene |
| | `/panel/empleados` | Superadmins visibles sin acciones; crear asesor con acceso; `/panel/sistema/usuarios` redirige aquí |
| | `/panel/catalogos` | Marcar un quinto destacado da error |
| `1712345675` (asesor) | `/panel/empleados` | 403 con "Volver al inicio"; el menú no muestra Administración ni Sistema |
| `1729057412` (superadmin) | `/panel/empleados` | Puede editar superadmins, pero no desactivarse a sí mismo |
| Sin sesión | `/panel/vehiculos/1/fotos/1` | Redirige al login |
