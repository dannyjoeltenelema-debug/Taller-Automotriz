# Ajustes de administración: empresas, empleados, catálogos, datos del taller, login y perfil

Rama: `feature/ajustes-panel-v2`. Fecha: 26/11/2026. Detalle técnico en `docs/ARQUITECTURA.md` §8.12.

## 1. Qué se hizo

### Empresas colaboradoras (`/panel/empresas-colaboradoras`)
- Tabla: **Empresa · RUC · Contacto · Clientes · Acciones**. Se quitaron la columna Vehículos y la relación `hasManyThrough` que solo ella usaba.
- Acciones: **Editar · Agregar · Eliminar**, con el mismo estilo que Clientes (Eliminar como texto rojo).
- **Agregar** abre el modal "Agregar clientes a {Empresa}":
  - buscador por cédula/RUC, nombre o placa (debounce 300 ms, máximo 10, **una consulta**). Lista los clientes que no son de esta empresa; si son de otra, dice "Hoy en {otra}";
  - "Agregar" asigna el cliente a la empresa. El cliente sale de los resultados y el contador Clientes se actualiza sin recargar;
  - debajo, "Clientes de {Empresa}" con "Quitar" (el cliente queda en "No aplica");
  - exige `empresas.editar`. Cada cambio queda en la auditoría (trait `Auditable` de Cliente).
- Eliminar no cambió: si la empresa tiene clientes, no se elimina y el mensaje dice cuántos.
- Migración de datos: solo queda **Avianca**.

### Empleados (`/panel/empleados`)
- **3 cargos:** Técnico, Administrador y Superadmin. El rol de acceso sale del cargo; Técnico no tiene usuario. Desaparecieron el cargo y el rol **Asesor**.
- Al crear un Administrador o Superadmin se crea su usuario en la misma transacción: **usuario = cédula** y **contraseña inicial = cédula** (con hash). El formulario no pide contraseña y muestra el texto informativo bajo el cargo.
- Al editar:
  - si cambia la cédula, se actualiza `users.cedula` (validada como única) y la contraseña no cambia;
  - si pasa de Técnico a un cargo con acceso, se le crea el usuario;
  - si pasa a Técnico, se borra su usuario y se cierran sus sesiones.
- **Restablecer contraseña** (solo en filas con usuario): se confirma en el modal global, la contraseña vuelve a ser la cédula y se cierran sus sesiones. Queda auditado como `password_restablecida`.
- **Eliminar:**
  - sin historial, borra el empleado y su usuario;
  - con historial (es asesor o técnico de alguna OT, o figura en el historial de estados), se borra su usuario, se cierran sus sesiones y queda oculto (`activo = false`, marca interna). Sale de la tabla y de los selectores; las OT siguen mostrando su nombre.
  - El mensaje de confirmación explica cada caso.
- Permisos (`EmpleadoPolicy`):
  - un administrador solo ve Técnico y Administrador en el select de Cargo;
  - ve las filas de los superadmins, pero sin acciones;
  - si fuerza el cargo `superadmin`, o editar, eliminar o restablecer a un superadmin, recibe **403**;
  - nadie se elimina a sí mismo ni se cambia su propio cargo.
- Formulario:
  - modal `md`, grilla de 2 columnas, campos de 40 px;
  - campos: Nombres, Apellidos, Cédula (módulo 10), Teléfono (opcional, `09` + 8 dígitos), Cargo y Sede (si hay una sola, se muestra como texto);
  - sin Especialidad ni "Empleado activo";
  - el componente solo guarda esos seis campos: una clave extra enviada desde el navegador se descarta.
- Tabla: **Apellidos y nombres · Cédula · Cargo · Sede · Rol · Acciones**. Filtros: búsqueda y cargo.

### Catálogos (`/panel/catalogos`)
- Servicios en una sola tabla, sin grupos: **Orden · Servicio · Descripción · Precio ref. · Destacado · Acciones**. Orden es el número de fila, según el uso.
- Formulario: Servicio*, Descripción y Precio ref.* (≥ 0, 2 decimales). Eliminar es definitivo; las líneas de las OT conservan su descripción y precio.
- **Destacado automático** (`App\Services\ServiciosDestacados`):
  - destacados = los 3 servicios más usados (OT distintas) en los últimos 90 días, con desempate por nombre; con 0 usos nunca es destacado;
  - se calcula con una consulta agregada en caché, que se invalida al guardar o eliminar una OT o un servicio;
  - debajo de la tabla está el texto con los valores de config.
- En la OT, **todos** los servicios son botones, los más usados primero, con la etiqueta "Destacado". Un servicio nuevo, sin usos, también aparece.
- La pestaña Checklist no cambió.

### Datos del taller (`/panel/configuracion`)
- Se quitó el campo IVA. El cálculo sigue usando `empresa.iva_porcentaje` (15).
- **Logo de la empresa:**
  - vista previa, "Subir imagen" (se procesa al elegir el archivo) y "Quitar";
  - acepta PNG, JPG, WEBP e ICO de hasta 2 MB; **no acepta SVG**, y el texto de ayuda lo dice;
  - se re-codifica con GD y se guardan en `storage/app/public/empresa/` el logo (alto 64 px), el favicon de 32×32 y el apple-touch-icon de 180×180;
  - las URLs llevan `?v={updated_at}` para que el navegador no muestre una copia vieja.
- Componente `<x-marca-empresa>` ({logo} Nombre): barra del panel, portal público y login. El partial `partials/iconos` (favicon y apple-touch-icon) está en todos los layouts y en la página de error. Sin logo, se ve solo el nombre con el favicon por defecto.

### Login
- La etiqueta dice **Cédula**, con placeholder "10 dígitos", `inputmode="numeric"` y filtro de solo dígitos (máximo 10). El campo del backend sigue siendo `cedula`.
- Se quitó "¿Olvidó su contraseña?" (enlace, vistas Volt y test). `/forgot-password` y `/reset-password/*` redirigen al login. El throttle y los mensajes no cambiaron.

### Mi cuenta (`/settings/profile`, `/settings/password`)
- Es un componente Livewire con el layout del panel, sin Volt ni Flux. Título "Mi cuenta" y pestañas **Perfil | Contraseña**.
- **Perfil:** nombre (solo letras), cédula de solo lectura ("Es su usuario de acceso") y correo opcional, en minúsculas.
- **Contraseña:** contraseña actual, nueva (mínimo 8) y confirmación. Al actualizar, se cierran las demás sesiones.
- El aviso "Su contraseña inicial es su cédula…" se calcula con `Hash::check` al cargar y desaparece al cambiarla.
- Se quitaron Apariencia, eliminar cuenta, verificación de correo y confirmar contraseña. Sus rutas redirigen a `/settings/profile`.
- En el menú del usuario, el enlace se llama "Mi cuenta".

## 2. Migraciones (corridas en la BD local con `php artisan migrate`)

| Migración | Qué hace | Resultado en la BD local |
|---|---|---|
| `2026_12_01_000001_deja_solo_avianca_como_empresa_colaboradora` | Borra (definitivo, incluidas las eliminadas) las empresas que no son Avianca y no tienen clientes | Quedó solo Avianca. Ninguna empresa tenía clientes, así que no se conservó ninguna |
| `2026_12_01_000002_tres_cargos_sin_rol_asesor` | asesor → admin; cargo `superadmin` para quien tiene ese rol; rol asesor → administrador; borra el rol asesor; crea el usuario a los empleados con cargo de acceso que no tenían | El empleado "asesor" (María, 1710000009) pasó a Administrador. Los 2 superadmins quedaron con cargo Superadmin. **Diego (1712345675) tenía cargo Administrador sin usuario: se le creó, con contraseña = cédula** |
| `2026_12_01_000003_servicios_sin_categoria_estado_destacado_ni_orden` | Borra los servicios inactivos y quita `categoria`, `activo`, `destacado` y `orden` | No había inactivos. Quedan los 3 servicios |
| `2026_12_01_000004_add_iconos_to_empresa_table` | `empresa.favicon` y `empresa.apple_touch_icon` | — |

Las tres primeras no tienen `down()` (son de datos) o solo reponen columnas. `public/storage` ya existía (enlace a `storage/app/public`), así que no hizo falta `storage:link`.

## 3. Tests

| | Antes | Después |
|---|---|---|
| SQLite (`php artisan test --parallel`) | 360 pasan | **375 pasan, 0 fallan** |
| MySQL 3307 (`composer test:mysql`) | 360 + 1 en serie | **375 + 1 en serie, 0 fallan, 8 omitidos** |
| `npm run build` | — | sin errores |

- Hay 15 tests más en total: se agregaron los nuevos y se borraron los del starter kit que probaban flujos que ya no existen (recuperar contraseña, verificación de correo, confirmar contraseña, eliminar cuenta).
- Los 8 omitidos en MySQL son pruebas que reconstruyen esquemas viejos con DDL; solo corren en SQLite. Los 6 de antes son los mismos, y se sumaron 2: la migración vieja de servicios y la de las 13 empresas.
- **Tests nuevos:**
  - `EmpresasAgregarClientesTest` (8): columnas, agregar y quitar con el contador, reasignar desde otra empresa, una consulta y máximo 10, permisos;
  - `EmpleadosAccesoTest` (19, reescrito): 3 cargos sin rol asesor, alta con contraseña = cédula y login, 403 al forzar Superadmin, cambios de cargo y de cédula, restablecer, eliminar con y sin historial;
  - `CatalogosTest` (reescrito): destacados por uso con cantidad y días de config y empates, una consulta en caché, columnas eliminadas, servicio sin uso como botón en la OT;
  - `LogoEmpresaTest` (7): PNG genera los 3 archivos con sus medidas; JPG, WEBP e ICO (PNG y DIB) se aceptan; SVG, texto y más de 2 MB se rechazan; `<img>`, `<link rel="icon">` y apple-touch-icon en el panel, el portal y el login; Quitar; sin IVA;
  - `Auth/SinRecuperacionContrasenaTest` (3): las redirecciones, la etiqueta "Cédula" y el login con throttle;
  - `Settings/MiCuentaTest` (7): solo 2 pestañas en el layout del panel, las rutas quitadas redirigen, el perfil, la contraseña actual obligatoria, el cierre de sesiones y el aviso que aparece y desaparece.
- **Ajustados:**
  - los tests que usaban el rol o el cargo asesor ahora usan a Diego, que es administrador;
  - `HumoRutasTest` y `RutasPanelTest` corren con 3 perfiles; las rutas que redirigen con un closure están en su tabla;
  - `HumoAccionesLivewireTest` tiene escenarios de Agregar, Restablecer, Eliminar, Quitar logo y Mi cuenta;
  - `EmpresasColaboradorasInicialesTest` y `NombreNormalizadoMigracionTest` ya esperan que la BD migrada deje solo Avianca;
  - los tests de servicios usan "eliminar" en lugar de "desactivar".

## 4. Consultas por pantalla (`--group=medicion`, `storage/app/medicion/admin-ajustes.md`)

| Pantalla | Antes | Después |
|---|---:|---:|
| Empresas colaboradoras | 2 | 2 (sin el `withCount` de vehículos) |
| Empleados | 5 | 5 |
| Catálogos | 1 | 0 (los servicios salen de la caché de catálogos) |
| Datos del taller | 0 | 0 |
| Mi cuenta (Mi perfil) | 0 | 0 |
| Nueva OT | 0 | 0 |
| Editar OT | 7 | 7 |
| Portal · Inicio / login | 0 | 0 |

- Las mediciones son con la caché caliente. En frío, Catálogos y Nueva OT suman 1 lectura de caché y 1 consulta agregada de usos.
- El buscador del modal Agregar hace 1 consulta.
- Mi cuenta hace un `Hash::check` (bcrypt) por carga para decidir si muestra el aviso.

## 5. Decisiones tomadas

1. **Claves de cargo:** se conservó `admin` para Administrador, que ya estaba en los datos, y se agregó `superadmin`. El cargo de un superadmin se tomó de su rol.
2. **Seeders:** Diego, el asesor de prueba, es ahora Administrador y sigue recibiendo las OT de demo. María sigue siendo la administradora "principal" de los tests.
3. **Empleado con cargo de acceso y sin usuario** (Diego en la BD local): la migración le creó el usuario con contraseña = cédula, para cumplir "el cargo define el acceso". Los empleados ya ocultos (`activo = false`) no se tocaron.
4. **Historial de un empleado** = asesor o técnico de alguna OT, o autor de un cambio de estado (`ot_estados`). Las citas no guardan empleado, así que no cuentan.
5. **Ocultar con historial** usa la columna `activo` existente como marca interna. No se agregó `SoftDeletes`, porque el modelo no lo tenía.
6. **Usuario suelto con la misma cédula** (por ejemplo, un superadmin desvinculado): si su empleado vuelve a tener un cargo con acceso, se reutiliza ese usuario. Se desbloquea, pero **su contraseña no cambia**.
7. **Restablecer la contraseña propia** no se ofrece: esa contraseña se cambia en Mi cuenta. Hacerlo cerraría la sesión del propio usuario.
8. **Regla del último superadmin:** se quitó, porque solo un superadmin puede tocar a otro y nadie se toca a sí mismo, así que siempre queda al menos uno.
9. **Destacados:** la ventana de días se cuenta por `fecha_ingreso` de la OT e incluye las OT de cualquier estado. La caché además expira con el TTL general (24 h), así la ventana avanza aunque nadie guarde nada.
10. **Logo:**
    - se procesa al elegir el archivo, sin un botón Guardar aparte;
    - el apple-touch-icon lleva fondo blanco (iOS pinta de negro la transparencia) y el favicon, fondo transparente;
    - las URLs se arman con `asset()`, relativas al host de la petición, para no depender de que `APP_URL` coincida;
    - para aceptar ICO se agregó `ico` a las reglas de la subida temporal de Livewire (`config/livewire.php`). Las fotos de vehículos validan sus propios formatos, así que no les afecta.
11. **Barra del panel:** como es persistente, al subir o quitar el logo se cambia con el evento `marca-empresa-actualizada`, sin recargar. Para el favicon de la pestaña hay que recargar la página.
12. **Mi cuenta:**
    - es un componente Livewire normal (`App\Livewire\Cuenta\MiCuenta`), no Volt (CLAUDE.md reserva Volt para auth);
    - cambiar el nombre en Perfil no cambia el nombre del registro de Empleados.
13. **Starter kit:** se borraron las vistas y componentes de las secciones quitadas, `VerifyEmailController` y sus tests. Quedan otros restos sin uso que no son de estas secciones (`layouts/app/header|sidebar`, `layouts/auth/card|split`, `app-logo`, `dashboard.blade.php`, `partials/head`). Flux sigue instalado, pero ninguna pantalla lo usa.
14. **Commits:** además de los seis pedidos, hay un commit chico `fix(empleados)`, que limita el formulario a sus seis campos (lo encontré al probar Catálogos).

## 6. Cómo probar a mano

URL base: `http://taller-automotriz.test:8080`. Usuarios (contraseña = cédula):

| Usuario | Cédula | Rol |
|---|---|---|
| María Fernanda López | `1710000009` | Administrador |
| Diego Salazar | `1712345675` | Administrador (era asesor) |
| Super Administrador Uno | `1729057412` | Superadmin |

| Dónde | Qué hacer | Qué debe pasar |
|---|---|---|
| `/login` | Mirar el formulario | Dice "Cédula", placeholder "10 dígitos", no acepta letras y no hay "¿Olvidó su contraseña?" |
| `/forgot-password` | Abrir la URL | Lleva al login |
| `/panel/empresas-colaboradoras` (María) | Ver la tabla | Solo Avianca. Columnas Empresa, RUC, Contacto, Clientes, Acciones |
| Igual | "Agregar" → buscar "17" o una placa → "Agregar" | El cliente sale de los resultados, aparece en "Clientes de Avianca" y el contador sube. "Quitar" lo devuelve a "No aplica" |
| `/panel/empleados` (María) | "+ Nuevo empleado" | En Cargo solo aparecen Técnico y Administrador. Con Administrador se ve el texto "Ingresará con su cédula…" |
| Igual | Crear un Administrador con una cédula válida, cerrar sesión y entrar con esa cédula como contraseña | Entra. En Mi cuenta aparece el aviso de la contraseña = cédula |
| Igual | Filas de superadmin | Sin botones |
| Igual | "Restablecer contraseña" en la fila de Diego | Pide confirmación y la contraseña de Diego vuelve a ser su cédula |
| Igual | "Eliminar" a un técnico con OT | El mensaje explica que se ocultará. Después no aparece en la tabla ni en el selector de técnico de una OT nueva, y las OT viejas siguen mostrando su nombre |
| `/panel/catalogos` | Ver servicios | Una sola tabla con Orden, Servicio, Descripción, Precio ref., Destacado, Acciones, y la nota de los 90 días. Crear un servicio nuevo |
| `/panel/ordenes/nueva` | Sección Presupuesto | Están todos los servicios, incluido el nuevo. Los usados en los últimos 90 días van primero, con la etiqueta "Destacado" |
| `/panel/configuracion` | Subir un PNG o ICO | Aparece la vista previa, el logo se ve a la izquierda del nombre en la barra sin recargar, y al recargar cambia el ícono de la pestaña. Un `.svg` da error. "Quitar" vuelve al nombre solo |
| `/` y `/login` | Con logo | El logo se ve a la izquierda del nombre |
| `/settings/profile` | Mi cuenta | Pestañas Perfil y Contraseña con el layout del panel. `/settings/appearance` redirige aquí |
| `/settings/password` | Cambiar la contraseña con la actual equivocada | Error en "Contraseña actual". Con la correcta, se actualiza y el aviso de la cédula desaparece |

> **No se probó en un navegador real.** Lo verificado: tests Feature en SQLite y MySQL (HTML entregado, validación, permisos, archivos generados) y `npm run build`. Faltan por revisar a mano:
> - el aspecto de los modales (Empleados `md` a 40 px, modal Agregar);
> - el logo de 30 px alineado con el nombre;
> - el cambio de logo en vivo en la barra persistente;
> - que Apache sirva `/storage/empresa/*.png` a través del enlace `public/storage`.

## 7. Riesgos / pendiente
- **Contraseñas = cédula** en los usuarios de los seeders y en el que la migración creó para Diego: hay que cambiarlas antes de producción, igual que antes.
- **`public/storage` es un enlace simbólico:** si en otra máquina no existe, hay que correr `php artisan storage:link`. Sin él, el logo se guarda pero no se ve.
- **Rol asesor:** si en producción hubiera usuarios con ese rol, la migración los pasa a administrador, lo que **amplía sus permisos**: ahora pueden eliminar clientes y vehículos y entrar a Administración. Es lo que pide la tarea, pero conviene revisarlo con el dueño.
