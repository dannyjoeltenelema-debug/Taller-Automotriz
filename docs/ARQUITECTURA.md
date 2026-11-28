# Arquitectura — Sistema de Taller Automotriz

> Documento de referencia para personas y agentes (Claude Code) que trabajan en el proyecto.
> Explica **qué hace cada parte**, cómo se conectan y qué reglas no se rompen.
> Actualizado: **2026-11-26** · Verificado contra la rama `feature/ajustes-panel-v2` (ajustes del panel v2: §8.11; ajustes de administración: §8.12).
> Entrega comprometida: **11 de diciembre de 2026**.
> Fuente original: documento de traspaso del 2026-11-20. Lo que se verificó contra el código ya no es supuesto; lo que sigue abierto está en §15.

---

## Índice

1. Visión general
2. Actores y permisos
3. Stack y entorno
4. Arquitectura en capas
5. Mapa de carpetas (qué hace cada cosa)
6. Módulos funcionales
7. Modelo de datos
8. Flujos clave
9. Lógica de negocio (servicios, reglas, observers)
10. Rendimiento: "optimizado como un videojuego"
11. Diseño visual y movimiento
12. Configuración: nada quemado
13. Pruebas y calidad
14. Equipo, propiedad del código y Git
15. Supuestos, ambigüedades y riesgos
16. Glosario

---

## 1. Visión general

Sistema web para **dar seguimiento a los vehículos que pasan por un taller automotriz con varias sedes** (Quito, Ecuador).

Tiene dos caras:

- **Panel interno** (con login): el personal administrativo registra clientes, vehículos, órdenes de trabajo (OT), citas, empleados, convenios y configuración. El superadmin tiene además la sección **Sistema** (auditoría, usuarios, sesiones, eliminados, estado, registro de errores y logs).
- **Portal público** (sin login): el cliente escribe su **placa** o su **cédula/RUC** (o escanea el **QR** del vehículo) y ve la descripción del vehículo, su historial de mantenimiento y la orden en curso; puede pedir cita.

```mermaid
flowchart LR
    subgraph Publico["Portal público (sin login)"]
        C[Cliente] -->|placa / cédula-RUC / QR| PP[Consulta]
    end
    subgraph Panel["Panel interno (login por cédula)"]
        SA[Superadmin<br/>programador] --> P[Módulos del panel]
        SA --> SIS[Sistema<br/>auditoría, usuarios, logs]
        AD[Administrador] --> P
    end
    PP --> APP[(Laravel 13 + Livewire 4)]
    P --> APP
    SIS --> APP
    APP --> DB[(MySQL 8.4 :3307)]
    T[Técnicos / mecánicos<br/>sin cuenta en v1] -.asignados en OT.-> P
```

---

## 2. Actores y permisos

| Actor | Rol de acceso (Spatie) | Qué puede hacer | Cómo entra |
|---|---|---|---|
| Programador | `superadmin` (cargo Superadmin) | Todo, incluida **Sistema** (auditoría, sesiones, registros eliminados, estado, errores y logs) + reabrir OT + crear, editar, eliminar y restablecer la contraseña de superadmins | Login por cédula |
| Administrador | `administrador` (cargo Administrador) | OT, citas, vehículos y clientes (incluido eliminar, definitivo) + empresas colaboradoras, empleados técnicos y administradores (con su acceso), catálogos y datos del taller. **403** en Sistema; no ve ni gestiona superadmins | Login por cédula |
| Técnico | ninguno (cargo Técnico) | Nada en el sistema. Es un registro en `empleados` (cargo `tecnico`, `user_id = null`) que se asigna a las OT | No entra |
| Cliente | ninguno | Consultar su vehículo y pedir cita en el portal público | Sin login: placa, cédula/RUC o QR |
| Usuario sin rol | ninguno | Nada: **403** en el panel y en `settings/*` | — |

Distinción importante:

- **Cargo** (`empleados.cargo`: `tecnico`, `admin` (Administrador), `superadmin`, constantes en `Empleado::CARGOS`): qué hace la persona y **de él sale el acceso** (`Empleado::ROL_POR_CARGO`): Administrador → rol `administrador`, Superadmin → rol `superadmin`, Técnico → sin usuario. Ya no hay cargo ni rol "asesor" (migración `2026_12_01_000002`). Qué cargos pueden ser técnico o "quién recibe" (`asesor_id`) de una OT se define en `config/taller.php → ordenes.cargos_tecnico / cargos_asesor`.
- **Rol de acceso** (Spatie): qué puede hacer en el sistema. Son datos en BD; no se elige en el formulario, lo pone `GestorEmpleados` según el cargo.

Todo usuario tiene su empleado (lo garantizan los seeders y la migración `2026_11_28_000008`); un técnico es un empleado sin usuario. Permisos por módulo (`{modulo}.{ver|crear|editar|eliminar}`) definidos en `App\Support\Permisos` (`Permisos::RESTRINGIDOS` queda vacío: con dos roles el administrador usa sus módulos completos): los exigen las rutas (`permission:`), los componentes (trait `ExigePermiso`, policies) y el menú.

Un usuario puede estar **bloqueado** (`users.bloqueado_at`): no puede iniciar sesión y pierde la sesión abierta en su siguiente petición.

---

## 3. Stack y entorno

### Versiones fijadas (verificadas en `composer.lock`; no se actualizan sin acuerdo)

| Pieza | Versión |
|---|---|
| PHP | 8.3.x (`^8.3`; Laragon 8.3.36) |
| Laravel | 13.43.0 |
| Livewire | 4.4.8 |
| Volt | 1.11.2 (solo la pantalla de login) |
| Flux | 2.21.0 (instalado; **ya no lo usa ninguna pantalla**: "Mi cuenta" es Livewire + Tailwind) |
| spatie/laravel-permission | 8.5.0 |
| barryvdh/laravel-dompdf | 3.1.2 (PDF de OT y de auditoría) |
| simplesoftwareio/simple-qrcode | 4.2.0 (QR de vehículos) |
| barryvdh/laravel-debugbar | 4.4.5 (solo `require-dev`) |
| brianium/paratest | 7.8.6 (solo `require-dev`; tests en paralelo) |
| MySQL | 8.4.3 |
| CSS | Tailwind 4 (plano) |

`composer.lock` y `package-lock.json` se commitean. Instalar siempre con `composer install` y `npm ci`. Extensión **BCMath** cargada (la usa `App\Support\Dinero`; tiene respaldo sin ella).

### Entorno local (Laragon, Windows)

| Elemento | Valor |
|---|---|
| Ruta | `C:\laragon\www\Taller-Automotriz` |
| URL | `http://taller-automotriz.test:8080` (Apache, vhost de Laragon) |
| Servidor | Apache **8080**. No se usa `php artisan serve` |
| MySQL | puerto **3307**. BD `taller_automotriz` (desarrollo) y `taller_automotriz_test` (tests en MySQL) |
| Sesiones / caché | `SESSION_DRIVER=database`, `CACHE_STORE=database` |
| Zona horaria / idioma | `America/Guayaquil` / `es` |
| OPcache (Apache) | Activo con valores de desarrollo desde el 2026-11-21; producción aparte. Ver `docs/RENDIMIENTO_PHP.md` |
| MySQL (`my.ini`) | `C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini` (el único que lee el `mysqld` de Laragon). Recomendado en desarrollo: `innodb_buffer_pool_size=1G` en `[mysqld]` (aplicado el 2026-11-21; antes 128 MB). Cambiarlo exige reiniciar MySQL desde Laragon. No usar `SET PERSIST` (crea `mysqld-auto.cnf`, una segunda fuente de configuración) |

Trampa conocida: variables de entorno "fantasma" (`DB_*`, `APP_KEY`) de otro proyecto pueden pisar el `.env`. Revisar con `Get-ChildItem Env:` y limpiar con `Remove-Item Env:DB_*,Env:APP_KEY`.

---

## 4. Arquitectura en capas

El sistema es un **monolito Laravel** con componentes Livewire de página completa. No hay API REST ni SPA: la interactividad la da Livewire (y Alpine para lo puramente visual), y la navegación sin recarga la da `wire:navigate` con el marco del panel persistente (`@persist`).

```mermaid
flowchart TB
    R[Rutas por módulo<br/>routes/*.php] --> LW[Componentes Livewire<br/>app/Livewire/Modulo/*]
    LW --> V[Vistas Blade<br/>resources/views/livewire/*]
    LW --> S[Servicios de dominio<br/>app/Services/*]
    LW --> M[Modelos Eloquent<br/>app/Models/*]
    S --> M
    M --> O[Observers y traits<br/>Auditable, InvalidaCatalogos]
    O --> AU[(auditorias)]
    M --> DB[(MySQL)]
    LW --> RU[Reglas de validación<br/>app/Rules/*]
    CFG[config/taller.php<br/>tabla empresa<br/>catálogos en caché] --> LW
    CFG --> S
```

| Capa | Responsabilidad | No debe |
|---|---|---|
| **Rutas** (`routes/{modulo}.php`) | Asociar URL → componente Livewire, con middleware `auth` + `role:` | Tener lógica |
| **Componentes Livewire** | Estado de la pantalla, validación, orquestar llamadas | Contener reglas de negocio complejas (van a Services) ni SQL crudo disperso |
| **Vistas Blade** | Presentación con Tailwind y la paleta ERP | Hacer consultas (con `preventLazyLoading` un lazy load lanza excepción en desarrollo) |
| **Services** | Reglas de negocio reutilizables y transaccionales (código OT, totales, eliminar convenios) | Conocer la UI |
| **Models** | Relaciones, casts, scopes, accessors, transiciones de estado de OT | Lógica de pantalla |
| **Observers / traits** | Efectos automáticos al guardar: código OT, IVA histórico, traza de estados, km, `qr_token`, invalidar caché de catálogos, auditoría | Lógica que dependa de la pantalla |
| **Rules** | Validaciones ecuatorianas reutilizables | — |
| **Config** | Parámetros del negocio y del sistema | — |

Regla práctica: si una regla se usa en más de un componente, o necesita transacción o bloqueo, va a `app/Services/`.

---

## 5. Mapa de carpetas (qué hace cada cosa)

```
app/
  Livewire/
    Ordenes/          Listado (KPIs, búsqueda, cambio de estado con transiciones), Formulario (crear/editar OT,
                      alta rápida, ítems, técnico, asesor, checklist, totales, cobro; edición frecuente en Alpine: §8.10)
    Vehiculos/        Listado, Formulario (alta/edición), Ficha (historial, QR)
    Clientes/         Listado con modal de alta/edición y convenio
    Convenios/        Empresas colaboradoras: alta/edición y "Eliminar" (soft delete con modal)
    Citas/            Agenda interna (franjas de config), confirmar, cancelar, convertir en OT
    Empleados/        Personal, cargo (de él sale el acceso), sede; restablecer contraseña y eliminar (§8.12)
    Sedes/            Listado: CRUD de sedes con una sola principal (GestorSedes, §8.13)
    Configuracion/    DatosEmpresa (administrador y superadmin: razón social, RUC, logo; el IVA ya no se edita),
                      Catalogos (servicios con destacados por uso, checklist de recepción)
    Cuenta/           MiCuenta (settings/profile y settings/password: Perfil | Contraseña)
    Sistema/          Solo superadmin: Auditoria, Sesiones, Eliminados, Estado, Errores (registro de errores), Logs
                      (+ trait SoloSuperadmin)
    Concerns/         AvisaRegistroInexistente (toast en vez de 404 cuando el registro de una acción ya no existe)
    Publico/          Inicio (consulta por placa o cédula/RUC), VistaVehiculo (/q/{token}: ficha y solicitud de cita)
    Actions/          Logout (invocable: lo usa la ruta POST /logout)
    Inventario/       ⚠ ZONA DEL SEGUNDO DEV (vacío)
  Models/             Empresa, Sede, User, Empleado, EmpresaColaboradora (SoftDeletes), Cliente, Marca, Modelo,
                      Vehiculo, Servicio, ChecklistItem, OtEstado (historial), OrdenTrabajo, OtItem, Cita,
                      Factura, FacturaDetalle, Auditoria, RegistroError (registro de errores, sin Auditable)
    Concerns/         Auditable (auditoría automática), InvalidaCatalogos (borra la caché al guardar)
    Inventario/       ⚠ ZONA DEL SEGUNDO DEV (CategoriaProducto, Proveedor, Producto, Inventario, MovimientoInventario)
  Observers/          OrdenTrabajoObserver (código, IVA, traza de estados, km), VehiculoObserver (qr_token)
  Services/           GeneradorCodigoOT, CalculadorDescuento, GestorConvenios, GestorEmpleados, GestorSedes,
                      ServiciosDestacados, LogoEmpresa, BorradoDefinitivo, FotosVehiculo
  Listeners/          AuditarAcceso (login, logout, login fallido)
  Http/Middleware/    BloquearUsuarioInhabilitado (cierra la sesión de un usuario bloqueado)
  Http/Controllers/   OrdenPdfController, EtiquetaQrController
  Rules/              CedulaRucEcuador, PlacaEcuador
  Support/            Catalogos (caché), Dinero (BCMath), Placa, Mascara (portal), LectorLog (visor de logs),
                      RegistroErrores (captura, agrupación y redacción de errores; §8.9)
  Console/Commands/   PurgarErrores (errores:purgar, programado a diario en routes/console.php),
                      GenerarIconoVehiculo (taller:icono-vehiculo: WebP/PNG de 32, 64 y 128 px del ícono de vehículo)

config/
  taller.php          Parámetros del sistema (ver §12)
  livewire.php        component_layout + barra de progreso de navegación (amarillo corporativo). No borrar.

resources/
  css/app.css         Tailwind 4 + @theme con los colores corporativos (--color-azul-*, amarillo-*, gris-*, grafito, estados): §11
  css/panel.css       Componentes del panel y del portal (alias --c-* y color-mix sobre los tokens; sin hex)
  css/movimiento.css  Utilidades de animación (únicas, reutilizadas)
  js/app.js           Componentes Alpine: indicadorNav, toasts (con acción), segmentado, x-contador, cerrarSesion;
                      Taller.toast / Taller.borrarDiferido (borrado con "Deshacer"); resaltado de fila nueva
  views/components/boton, tarjeta, segmentado, icono, icono-vehiculo, estado   Sistema de diseño (§11): un componente por tipo
  views/components/selector-convenio.blade.php  Select "Empresa colaboradora" (único; Clientes y registro rápido de la OT)
  views/components/marca-empresa.blade.php    {logo} Nombre del taller (barra del panel, portal y acceso)
  views/partials/iconos.blade.php             favicon + apple-touch-icon (todos los layouts y la página de error)
  views/components/layouts/
    panel.blade.php   Layout del panel: marco persistente @persist('marco-panel') = topbar blanca + sidebar azul con íconos
                      (bajo 1024 px se desliza con un fondo oscuro)
    app.blade.php     Layout por defecto de Livewire (config/livewire.php): envuelve el del panel
    publico.blade.php Layout del portal (encabezado azul, pie con la sede principal)
    auth/simple.blade.php  Login
  views/livewire/<modulo>/…   Vistas de cada componente (inventario/: ⚠ segundo dev)
  views/pdf/          orden.blade.php, auditoria.blade.php, errores.blade.php
  views/errors/       pagina.blade.php (403/404/419/429/500/503, 4xx, 5xx): paleta del panel, código ERR y enlace para volver
  views/partials/toasts.blade.php  Toasts abajo a la derecha (panel, portal y login; ok/error/info, acción opcional); también muestran los fallos de Livewire (§8.9)

routes/
  web.php             settings/* (Mi cuenta; auth + rol del panel; appearance/verify-email/confirm-password redirigen) y carga los demás
  ordenes.php         /panel, /panel/ordenes…, PDF
  clientes.php        /panel/clientes y /panel/empresas-colaboradoras
  vehiculos.php       /panel/vehiculos…, etiqueta QR
  citas.php           /panel/citas
  empleados.php       /panel/empleados, /panel/sedes, /panel/catalogos, /panel/configuracion
  sistema.php         /panel/sistema/* (solo superadmin)
  publico.php         /, /q/{token} (throttle)
  auth.php            login y POST /logout (forgot-password y reset-password/* redirigen al login)
  inventario.php      ⚠ ZONA DEL SEGUNDO DEV (hoy vacío)

database/
  migrations/         2026_11_20_1000xx_* (esquema base) + 2026_11_21/22/23/24_* (ver §7.5; la del 24 es de DATOS)
  seeders/            RolesSeeder, OrganizacionSeeder, CatalogosSeeder, DemoOperacionSeeder

lang/es/              validation.php, passwords.php, convenios.php (selector de convenio), errores.php, ordenes.php (formulario de OT), portal.php, sedes.php; el resto de las vistas sigue en Blade: ver §15
tests/Feature/        Ver §13
tests/Unit/           MovimientoCssTest (reglas de animación)
tests/Concurrencia/   Proceso hijo del test de concurrencia del código OT
```

---

## 6. Módulos funcionales

| Módulo | Dueño | Qué hace | Tablas principales | Estado |
|---|---|---|---|---|
| Autenticación | Sebastian | Login por cédula + contraseña, sin registro público, bloqueo de usuarios, auditoría de accesos | `users`, Spatie, `sessions` | Hecho |
| Layout / navegación | Sebastian | Marco persistente, `wire:navigate`, toasts, animaciones | — | Hecho |
| Clientes | Sebastian | Alta/edición, búsqueda, convenio asociado | `clientes` | Hecho |
| Empresas colaboradoras | Sebastian | Convenios; "Agregar" asigna o quita clientes; eliminar = soft delete (no si tiene clientes) | `empresas_colaboradoras` | Hecho |
| Vehículos / QR | Sebastian | Registro (rápido y completo), placa única normalizada, QR por `qr_token` | `vehiculos`, `marcas`, `modelos` | Hecho |
| Órdenes de trabajo | Sebastian | Crear OT, líneas (servicio fijo, libre; producto = Inventario), técnico, asesor, estados con transiciones, checklist, totales con descuento e IVA histórico, cobro simple, PDF | `ordenes_trabajo`, `ot_items`, `ot_estados`, `servicios`, `checklist_items` | Hecho |
| Citas | Sebastian | Agenda en franjas configurables (08–14, 60 min) | `citas` | Hecho |
| Empleados | Sebastian | Personal, tres cargos (el acceso sale del cargo), sede, restablecer contraseña, eliminar u ocultar | `empleados`, `users` | Hecho |
| Configuración | Sebastian | Datos del taller y logo/favicon (administrador y superadmin; el IVA no se edita en pantalla); catálogos (servicios con destacados por uso y checklist; las marcas se alimentan solas) | `empresa`, catálogos | Hecho |
| Sedes | Sebastian | CRUD con una sola sede principal; eliminar solo sin empleados, OT, citas ni inventario (§8.13) | `sedes` | Hecho |
| Mi cuenta | Sebastian | Perfil (nombre, correo) y contraseña del usuario conectado | `users` | Hecho |
| Sistema | Sebastian | Auditoría (filtros, diff, PDF), usuarios y roles, sesiones activas, registros eliminados, estado del sistema, registro de errores (filtros, detalle con traza, resolver, PDF) y visor de logs | `auditorias`, `registros_error`, `users`, `sessions` | Hecho |
| Portal público | Sebastian | Consulta por placa / cédula-RUC / QR; solicitud de cita | lectura de varias | Hecho |
| **Inventario** | **Segundo dev** | Productos, categorías, proveedores, stock por sede, kardex | 6 tablas de inventario | Por hacer |
| Facturación | — | UI de facturas y SRI | `facturas`, `factura_detalles` | Diferido |

---

## 7. Modelo de datos

24 tablas de negocio (22 del esquema base + `auditorias` + `registros_error`), más las de Laravel (`users`, `sessions`, `cache`, `jobs`…) y Spatie.

### 7.1 Grupos

- **Organización y personas:** `empresa`, `sedes`, `users`, `empleados`, `empresas_colaboradoras` (soft delete), `clientes`
- **Vehículos:** `marcas`, `modelos`, `vehiculos`
- **Catálogos de operación:** `servicios`, `checklist_items`
- **Órdenes:** `ordenes_trabajo`, `ot_items`, `ot_estados` (historial de cambios de estado)
- **Inventario:** `categorias_producto`, `proveedores`, `productos`, `producto_proveedor`, `inventarios`, `movimientos_inventario`
- **Facturación (diferida):** `facturas`, `factura_detalles`
- **Citas:** `citas`
- **Sistema:** `auditorias`, `registros_error`

### 7.2 Diagrama entidad-relación (simplificado)

Solo claves y campos relevantes. La verdad está en las migraciones.

```mermaid
erDiagram
    EMPRESA ||--o{ SEDES : tiene
    SEDES ||--o{ EMPLEADOS : trabaja_en
    USERS |o--o| EMPLEADOS : "empleados.user_id nullable"
    EMPRESAS_COLABORADORAS |o--o{ CLIENTES : "convenio (null = No aplica)"
    CLIENTES ||--o{ VEHICULOS : posee
    MARCAS ||--o{ VEHICULOS : es
    VEHICULOS ||--o{ VEHICULO_FOTOS : tiene
    VEHICULOS ||--o{ ORDENES_TRABAJO : recibe
    CLIENTES ||--o{ ORDENES_TRABAJO : solicita
    SEDES ||--o{ ORDENES_TRABAJO : atiende
    EMPLEADOS ||--o{ ORDENES_TRABAJO : "asesor_id / tecnico_id (uno)"
    ORDENES_TRABAJO ||--o{ OT_ESTADOS : "historial de estados"
    ORDENES_TRABAJO ||--o{ OT_ITEMS : contiene
    SERVICIOS |o--o{ OT_ITEMS : "si tipo = servicio_fijo"
    PRODUCTOS |o--o{ OT_ITEMS : "si tipo = producto"
    SEDES ||--o{ CITAS : en
    VEHICULOS |o--o{ CITAS : "vehiculo_id nullable + placa"
    ORDENES_TRABAJO |o--o| CITAS : "orden_id al convertir"
    CATEGORIAS_PRODUCTO ||--o{ PRODUCTOS : agrupa
    PRODUCTOS }o--o{ PROVEEDORES : producto_proveedor
    PRODUCTOS ||--o{ INVENTARIOS : "stock por sede"
    SEDES ||--o{ INVENTARIOS : guarda
    PRODUCTOS ||--o{ MOVIMIENTOS_INVENTARIO : kardex
    ORDENES_TRABAJO |o--o{ MOVIMIENTOS_INVENTARIO : "salida (orden_id)"
    ORDENES_TRABAJO |o--o| FACTURAS : diferido
    FACTURAS ||--o{ FACTURA_DETALLES : contiene
    USERS |o--o{ AUDITORIAS : "user_id nullable"

    VEHICULOS {
        string placa UK "mayúsculas, sin guion"
        uuid qr_token UK
        string vin "oculto en registro rápido"
    }
    CLIENTES {
        enum tipo_documento "cedula | ruc | pasaporte"
        string numero_documento UK
    }
    ORDENES_TRABAJO {
        string codigo UK "OT-YYYY-NNNN"
        enum estado "recibido | en_proceso | entregado (el enum de la BD aún admite listo_entrega y cancelado; no se usan)"
        decimal iva_porcentaje "IVA con que se calculó (se guarda aunque no se aplique)"
        boolean incluye_iva "interruptor Incluir IVA (default true)"
        json checklist "[{nombre, ok, nota, manual}]"
        enum estado_cobro "pendiente | pagado"
        enum forma_cobro "efectivo | transferencia | tarjeta (solo OT antiguas)"
    }
    OT_ESTADOS {
        string estado_anterior
        string estado_nuevo
        bigint empleado_id
    }
    OT_ITEMS {
        enum tipo "servicio_fijo | libre | producto"
    }
    EMPRESA {
        decimal iva_porcentaje "vigente (15)"
    }
    CITAS {
        date fecha_deseada
        time hora_inicio "franja de config"
    }
    EMPRESAS_COLABORADORAS {
        timestamp deleted_at "soft delete"
    }
    AUDITORIAS {
        string accion
        string auditable_type
        bigint auditable_id
        json valores_antes
        json valores_despues
    }
```

### 7.3 Decisiones de modelado

- **Multi-sede desde el inicio.** OT, citas, empleados e inventario cuelgan de una sede.
- **Placa única global**, normalizada (mutator en `Vehiculo`: mayúsculas, sin guion) antes de guardar y antes de buscar.
- **`qr_token` (UUID)** en cada vehículo (lo genera `VehiculoObserver`). El QR apunta a `/q/{qr_token}`, nunca al `id`.
- **Un técnico por OT** (`ordenes_trabajo.tecnico_id`, nullable) y un asesor (`asesor_id`).
- **Estados de OT**: columna `enum` + constantes `OrdenTrabajo::ESTADOS`; las transiciones permitidas en `config/taller.php`. `ot_estados` **no es un catálogo**: es el historial (quién cambió qué y cuándo).
- **IVA histórico**: cada OT guarda `iva_porcentaje`.
- **Eliminar = soft delete** (`deleted_at`) en vez de `activo`: hoy en `empresas_colaboradoras`.
- **Excepción: clientes y vehículos se eliminan DEFINITIVAMENTE** (sin `SoftDeletes`, no aparecen en Registros eliminados) y solo si no tienen historial: con órdenes de trabajo o citas el borrado se bloquea con un aviso. `App\Services\BorradoDefinitivo` revisa el historial otra vez dentro de la transacción (fila bloqueada), borra filas de fotos, vehículos y cliente, y después del commit borra los archivos de fotos (si el disco falla, solo queda un error en el log).
- **Inventario no se vincula a clientes.** Salidas llevan `orden_id`; entradas `proveedor_id`; siempre `empleado_id`, `producto_id`, `sede_id`.
- **Facturación** tiene tablas con campos SRI nullable, sin UI en v1.

### 7.4 Índices (verificados en las migraciones)

| Tabla | Índice | Por qué |
|---|---|---|
| `vehiculos` | UNIQUE `placa`, UNIQUE `qr_token`, FK `cliente_id` | Consulta pública y listado por cliente |
| `clientes` | UNIQUE `numero_documento`, `nombres` | Consulta pública por cédula/RUC, búsqueda |
| `ordenes_trabajo` | UNIQUE `codigo`, `fecha_ingreso`, `(estado, fecha_ingreso)`, `(vehiculo_id, fecha_ingreso)` + FKs | Listado de activas, historial del vehículo |
| `ot_items` | FK `orden_id` | Detalle de OT |
| `citas` | `placa`, `(fecha_deseada, hora_inicio)`, `(estado, fecha_deseada, hora_inicio)`, `citas_agenda_idx (sede_id, fecha_deseada, hora_inicio)` | Agenda, cupo por franja y sede, KPI de pendientes |
| `inventarios` | UNIQUE `(producto_id, sede_id)` | Stock por sede |
| `movimientos_inventario` | `(producto_id, sede_id, created_at)` | Kardex |
| `users` | UNIQUE `cedula` | Login |
| `empresas_colaboradoras` | UNIQUE `ruc`, UNIQUE `nombre_normalizado` | Sin convenios repetidos (incluye eliminadas) |
| `auditorias` | `(auditable_type, auditable_id)`, `(user_id, created_at)`, `created_at` | Historial de un registro, filtros por usuario y fecha |
| `registros_error` | UNIQUE `huella_abierta`, `huella`, `(tipo, ultima_vez)`, `(user_id, ultima_vez)`, `ultima_vez` | Una sola fila abierta por error (upsert), búsqueda por código ERR, filtros (§8.9) |

No hay índice compuesto `(sede_id, estado)` en OT: el listado no filtra por sede (ver §15, filtrado por sede).

### 7.5 Migraciones posteriores al esquema base

| Migración | Qué hace |
|---|---|
| `2026_11_21_000001_add_cedula_to_users_table` | `users.cedula` UNIQUE (login), correo opcional |
| `2026_11_22_000001_add_performance_indexes` | Índices de OT y citas medidos en `RendimientoConsultasTest` |
| `2026_11_23_000001_soft_delete_empresas_colaboradoras` | `deleted_at`; las inactivas pasan a eliminadas y sus clientes a "No aplica"; elimina `activo` |
| `2026_11_23_000002_create_auditorias_table` | Tabla de auditoría |
| `2026_11_23_000003_add_bloqueado_at_to_users_table` | Bloqueo de acceso |
| `2026_11_23_000004_add_iva_porcentaje_to_ordenes_trabajo_table` | IVA histórico (rellenado con el % vigente) |
| `2026_11_24_000001_insertar_empresas_colaboradoras_iniciales` | **Migración de datos**: crea las 13 empresas colaboradoras reales con 0 % (ver §7.6) |
| `2026_11_25_000001_add_nombre_normalizado_to_empresas_colaboradoras` | `nombre_normalizado` NOT NULL + UNIQUE (ver §7.6). Antes de cualquier ALTER verifica duplicados y, si los hay, se detiene listándolos (no fusiona ni borra). `down()`: quita índice y columna |
| `2026_11_26_000001_create_registros_error_table` | Registro de errores (§8.9). `down()`: borra solo esa tabla |
| `2026_11_27_000001_add_incluye_iva_to_ordenes_trabajo_table` | `incluye_iva` boolean default `true` (las OT existentes quedan con IVA). `down()`: borra solo esa columna (§8.10) |
| `2026_11_28_000001_vehiculos_modelo_en_texto_libre` | `vehiculos.marca_id` + `modelo` (texto libre; se quitan `modelo_id` y la tabla `modelos`); GLP → gasolina; intervalo nullable |
| `2026_11_28_000002_create_vehiculo_fotos_table` | Fotos de vehículos (archivos en el disco privado) |
| `2026_11_28_000003_descuento_por_orden` | `descuento_tipo` y `descuento_porcentaje`; las OT con descuento pasan a tipo porcentaje con el % que resulta de sus montos |
| `2026_11_28_000004_quita_descuento_y_telefono_…` | Quita `porcentaje_descuento` y `telefono` de `empresas_colaboradoras` |
| `2026_11_28_000005_checklist_items_nombre_unico` | `checklist_items.nombre_normalizado` UNIQUE |
| `2026_11_28_000006_servicios_categoria_destacado_orden` | Servicios por categoría, destacados y orden |
| `2026_11_28_000007_sedes_es_principal` | Sede principal |
| `2026_11_28_000008_cargos_y_roles_finales` | Cargos finales, rol `admin` → `administrador`, permisos por módulo, empleado para cada usuario |
| `2026_11_28_000009_indices_de_busqueda` | `vehiculos.modelo`, `empleados(activo, apellidos, nombres)` |
| `2026_11_29_000001_vacia_catalogo_checklist` | Datos: borra los 8 ítems de checklist precargados (por nombre normalizado; los agregados por usuarios se quedan). Las OT guardan su checklist en JSON por nombre: no cambian |
| `2026_11_29_000002_reduce_catalogo_servicios` | Datos: deja solo 3 servicios destacados (Cambio de aceite de motor, Lavado exterior, Limpieza interior completa) y **borra** el resto. Conserva el precio si ya existía; si no, 0.00. Pone `ot_items.servicio_id = null` antes de borrar (la FK ya es `nullOnDelete`): las líneas conservan descripción, cantidad y precio |
| `2026_11_29_000003_eliminar_clientes_y_vehiculos_solo_administrador` | Re-sincroniza permisos: el asesor pierde `clientes.eliminar` y `vehiculos.eliminar` |
| `2026_11_30_000001_limpia_forma_cobro_de_ot_pendientes` | Datos: forma de cobro `null` en las OT con cobro pendiente |
| `2026_12_01_000001_deja_solo_avianca_como_empresa_colaboradora` | Datos: borra definitivamente (también las eliminadas) las empresas que no son Avianca y no tienen clientes; las que tienen clientes se conservan y quedan en el log. Sin `down()` |
| `2026_12_01_000002_tres_cargos_sin_rol_asesor` | Datos: cargo asesor → admin; cargo `superadmin` para quien tiene ese rol; usuarios con rol asesor → administrador; borra el rol asesor y re-sincroniza permisos; crea el usuario (cédula = contraseña) a los empleados activos con cargo de acceso que no lo tenían. Sin `down()` |
| `2026_12_01_000003_servicios_sin_categoria_estado_destacado_ni_orden` | Borra los servicios inactivos (sus líneas de OT quedan con `servicio_id = null`) y quita `categoria`, `activo`, `destacado`, `orden` y su índice. `down()` repone las columnas |
| `2026_12_01_000004_add_iconos_to_empresa_table` | `empresa.favicon` y `empresa.apple_touch_icon` (el logo de la barra usa la columna `logo` que ya existía) |
| `2026_12_02_000001_permisos_sedes` | Re-sincroniza permisos: `sedes.ver/crear/editar/eliminar` para administrador (y superadmin) |
| `2026_12_03_000001_ot_solo_tres_estados` | Datos: `listo_entrega` → `en_proceso`; `cancelado` → `entregado` con "- Orden cancelada (estado migrado)" en observaciones. Auditoría `estado_migrado` y traza en `ot_estados`. Sin `down()` |
| `2026_12_03_000002_indice_agenda_citas` | Índice `citas_agenda_idx`. `down()` da a la FK de `sede_id` su propio índice antes de quitarlo (MySQL quita el implícito) |
| `2026_12_03_000003_limpia_sedes_y_empleados_de_prueba` | Datos: queda solo la sede Matriz (todo lo de las otras sedes pasa a ella; inventario solo en datos, sumando stock si el producto ya estaba) y solo los empleados de los dos superadmin (técnicos de prueba → OT sin técnico; asesores de prueba → Super Administrador 1; se borran sus usuarios, roles y sesiones). Auditado. Sin fila `empresa` o sin el superadmin no hace nada. Sin `down()` (respaldo previo en `storage/app/respaldos/`) |
| `2026_12_02_000002_sede_matriz_principal` | Datos: "Matriz — Av. 10 de Agosto N45-120 y Río Palora, Quito" queda como la única principal (se crea si no existe, comparando con `NombreNormalizado`; no borra otras sedes). Sin fila `empresa` no hace nada. Sin `down()` |

### 7.6 Datos iniciales que vienen de migraciones (no de seeders)

Las 13 empresas colaboradoras reales (Avianca, Colegio Fernandez Madrid, ALAMBREC, Canada School LIEDNEL, AGRIPAC, Foot Print LIEDNEL, DEPRATI, QUIFATEX, PICHINCHA, LEVAPAN, Amable Arauz, Hauwei, CFN) las crea la migración `2026_11_24_000001_insertar_empresas_colaboradoras_iniciales`, con 0 % de descuento hasta que el admin o el superadmin les ponga su porcentaje.

- **Por qué migración y no seeder:** en cualquier máquina (y en producción) siempre se corre `migrate`, no siempre `db:seed`; y la tabla `migrations` garantiza que corre **una sola vez por BD**. Si luego el admin renombra (p. ej. corrige "Hauwei") o elimina una, no vuelve a aparecer.
- Usa el query builder (no el modelo): es una foto del momento. La lista va escrita en la migración, tal cual la dio el taller.
- `up()`: compara por nombre con TRIM y sin distinguir mayúsculas, **incluidas las eliminadas** (soft delete). Si existe, no la toca (ni porcentaje, ni restaura). Si no, la inserta. Al final invalida la caché de catálogos (el insert por query builder no dispara eventos).
- `down()`: borra solo las que siguen intactas (0 %, sin RUC/contacto/teléfono, sin clientes, sin eliminar, nunca editadas ni auditadas). Las demás se quedan y lo anota en el log.
- **Desde el 2026-12-01 la BD migrada deja solo Avianca** (`2026_12_01_000001`, salvo empresas con clientes). **Desde el 2026-11-24, `db:seed` deja solo Avianca**: `OrganizacionSeeder` borra las otras 12 si no tienen clientes. `DemoOperacionSeeder` vincula clientes de demo a las reales **buscándolas por nombre** y no les cambia el porcentaje.
- **Nombre único normalizado** (desde `2026_11_25_000001`): columna `nombre_normalizado` con UNIQUE. La calcula **solo** `App\Support\NombreNormalizado::de()` (trim → espacios colapsados → sin tildes con `Str::ascii` → mayúsculas: `"  Colegio   Fernández Madrid "` → `COLEGIO FERNANDEZ MADRID`) en el evento `saving` del modelo. `nombre` se guarda como lo escribió el usuario, solo con trim y espacios colapsados (`NombreNormalizado::limpio()`). No es columna generada de MySQL, para que funcione igual en SQLite. No se muestra ni se audita.
- **La unicidad incluye las eliminadas**: un nombre eliminado no se recrea, se restaura desde *Sistema > Registros eliminados* (la pantalla lo dice). Por eso restaurar nunca choca. La validación de la pantalla hace 1 consulta (`withTrashed`), y una carrera entre dos guardados (SQLSTATE 23000 sobre `nombre_normalizado`) se convierte en el mismo error de validación, sin 500.
- Consecuencia: la migración de datos `2026_11_24_000001` inserta sin `nombre_normalizado`, así que solo funciona en su orden natural (antes de `2026_11_25_000001`). `migrate:fresh` y `migrate:rollback --step=2` + `migrate` están probados (`NombreNormalizadoMigracionTest`).
- **Empresas de demo retiradas**: "Corporación Petroandina S.A." y "Cooperativa de Taxis Pichincha Unidos" no vienen en ningún seeder. En la BD de desarrollo se eliminaron (soft delete, 2026-11-21) con `GestorConvenios` y sus 3 clientes quedaron en "No aplica". En otras máquinas nunca existieron.

---

## 8. Flujos clave

### 8.1 Consulta pública (placa, cédula/RUC o QR)

```mermaid
sequenceDiagram
    actor C as Cliente
    participant P as Livewire Publico\Inicio
    participant R as Rules (PlacaEcuador / CedulaRucEcuador)
    participant DB as MySQL
    C->>P: elige tipo y escribe (acción "consultar")
    P->>P: RateLimiter por IP (config taller.portal)
    P->>P: normaliza (placa: mayúsculas sin guion; documento: sin espacios)
    P->>R: valida formato / módulo 10
    alt Placa
        P->>DB: qr_token por placa (índice único)
        P-->>C: wire:navigate a /q/{qr_token}
    else Cédula/RUC
        P->>DB: vehículos del cliente (coincidencia exacta del documento)
        P-->>C: uno → ficha; varios → lista para elegir
    end
    Note over C,P: QR: /q/{qr_token} (Publico\VistaVehiculo) abre la ficha directamente
```

Qué muestra la ficha (`VistaVehiculo`): placa, marca, modelo, año, color, VIN **enmascarado**, propietario con nombre y documento **enmascarados** (`App\Support\Mascara`), kilometraje actual y próximo mantenimiento, la OT en curso con su estado, y el historial (fecha, km y descripción de los servicios). **No muestra precios, notas internas, diagnóstico ni datos de terceros.** Desde la ficha se solicita cita (límite por IP) o se escribe al taller por WhatsApp.

Seguridad: throttle de las rutas públicas (`taller.portal.throttle_por_minuto`, 30/min) + limitador propio de las acciones Livewire de consulta (15/min) y de cita (3 cada 10 min).

### 8.2 Ciclo de vida de una orden de trabajo

Transiciones en `config/taller.php → ordenes.transiciones` (el listado solo ofrece las válidas y el backend las valida):

```mermaid
stateDiagram-v2
    [*] --> recibido: asesor crea OT (código OT-YYYY-NNNN, IVA vigente guardado)
    recibido --> en_proceso
    en_proceso --> recibido
    en_proceso --> entregado: si el cobro está pendiente, el modal advierte
    entregado --> en_proceso: solo superadmin (reabrir, auditado)
```

Desde el 2026-12-03 la OT tiene **tres estados** (`OrdenTrabajo::ESTADOS`). La migración de datos `2026_12_03_000001` pasó `listo_entrega` → `en_proceso` y `cancelado` → `entregado` (con la línea "- Orden cancelada (estado migrado)" en las observaciones). `ot_estados` conserva los nombres viejos como historia.

Pasos de creación:

1. Buscar o registrar vehículo (alta rápida, VIN oculto). En el registro rápido el campo **Empresa colaboradora** (`<x-selector-convenio>`) arranca en "No aplica" (`empresa_colaboradora_id = null`) y lista las empresas vigentes desde la caché ("Avianca — 0 %"). Si el documento escrito ya es de un cliente (se detecta al salir del campo), el vehículo se registra a su nombre y su convenio se muestra **de solo lectura** con enlace a *Clientes* (`?editar=ID`): el registro rápido nunca cambia el convenio de un cliente existente.
2. El cliente sale del vehículo; su convenio determina el descuento.
3. Líneas en `ot_items`: `servicio_fijo` (precio de `servicios`), `libre` (manual), `producto` (**integración Inventario**, `// TODO INVENTARIO` en `app/Livewire/Ordenes/Formulario.php`). Se editan en el navegador y el servidor las valida y recalcula al guardar (§8.10).
4. Sección **4. Resumen** (5 si hay Descuento): técnico (empleado activo con cargo en `cargos_tecnico`), estado de cobro, forma de cobro y totales. El asesor ("quién recibe") no se elige: es el empleado del usuario que crea la OT y no cambia al editar; solo un usuario sin empleado vinculado elige "Registrar a nombre de" entre `cargos_asesor` (`asesor_id` es NOT NULL). El **estado** tampoco se elige: la OT nace en `OrdenTrabajo::estadoInicial()` (la primera clave de `ESTADOS`, hoy `recibido`) y cambia desde el listado de OT (transiciones de `config/taller.php`, traza en `ot_estados`, reapertura auditada).
5. Checklist de recepción: copia del catálogo `checklist_items` + ítems propios de la OT, en el JSON `ordenes_trabajo.checklist` (§8.10).
6. Totales: subtotal → descuento (`CalculadorDescuento`) → IVA (de la OT o el vigente; 0 si la OT tiene `incluye_iva = false`) → total.
7. Guardar en transacción. `GeneradorCodigoOT` asigna el código de forma atómica; el observer guarda la traza en `ot_estados`.
8. Cobro simple: `estado_cobro` (`OrdenTrabajo::ESTADOS_COBRO`) y `forma_cobro` (Efectivo o Transferencia): obligatoria si está pagado; con cobro pendiente va deshabilitada y se guarda `null` (migración `2026_11_30_000001` limpió las OT antiguas). PDF con dompdf (usa el IVA guardado y muestra "Sin IVA").

### 8.3 Generación del código de OT (concurrencia)

```mermaid
sequenceDiagram
    participant F as Formulario OT
    participant G as GeneradorCodigoOT
    participant DB as MySQL
    F->>DB: BEGIN
    F->>G: siguiente código
    G->>DB: SELECT empresa ... FOR UPDATE (mutex global)
    alt no hay fila empresa
        G-->>F: RuntimeException (mensaje claro)
    end
    G->>DB: SELECT último código del año ... FOR UPDATE
    G-->>F: OT-2026-0042
    F->>DB: INSERT orden + items
    F->>DB: COMMIT
```

El orden de bloqueo (primero `empresa`, luego OT) evitó los deadlocks. **No cambiarlo.** `ConcurrenciaCodigoOtTest` (grupo `mysql`) lanza 4 procesos PHP × 10 OT en paralelo y verifica cero duplicados, cero deadlocks y secuencia continua.

### 8.4 Citas

- **Agenda (2026-12-03)**: solo los días de `config/taller.php → citas.dias_permitidos` (`[6, 7]`, sábado y domingo, ISO-8601), hasta `dias_anticipacion_max` (60) días, franjas de `duracion_franja_min` (60) entre `hora_apertura` (8) y `hora_cierre` (14) (`Cita::franjas()`), con `capacidad_por_franja` (2) vehículos por franja **y sede**. Ocupan cupo las citas en `estados_que_ocupan` (pendiente, confirmada).
- **Un solo selector** para "Nueva cita (recepción)" y el portal: `<x-selector-cita fecha="…" franja="…">` (Alpine `selectorCita`, `wire:ignore`). Calendario mensual propio (LU…DO; solo los días permitidos se eligen; días llenos tachados) y grilla de franjas con "2 cupos / 1 cupo / Lleno". Elegir día y franja escribe en `$wire` diferido (0 peticiones). La ocupación del mes llega con `$wire.disponibilidadCitas('Y-m')` (trait `App\Livewire\Concerns\DisponibilidadCitas`, `#[Renderless]`): **una consulta agregada** por mes (`AgendaCitas::ocupacionMes`, índice `citas_agenda_idx`).
- **Servidor**: `App\Services\AgendaCitas::errores()` valida día permitido, fecha no pasada, anticipación, franja existente y que no haya empezado (si es hoy). `AgendaCitas::reservar()` inserta en una transacción que bloquea **primero la fila de la sede** (serializa las reservas aunque la franja esté vacía) y luego las citas de la franja (`lockForUpdate`), cuenta y solo inserta si hay cupo; si no, lanza `App\Exceptions\FranjaCitaLlena` ("Esa franja se acaba de llenar. Elija otra."), el componente limpia la franja y emite `citas-disponibilidad` para que el calendario recargue. Probado con procesos reales en `ConcurrenciaCitasTest` (grupo `mysql`).
- El portal además evita la cita duplicada del mismo vehículo en la misma fecha y franja. Textos en `lang/es/citas.php`.

### 8.5 Inventario (segundo dev)

```mermaid
flowchart LR
    PR[Proveedor] -->|entrada: proveedor_id| MI[movimientos_inventario]
    MI -->|actualiza| INV[inventarios<br/>producto × sede]
    OT[Orden de trabajo] -->|salida: orden_id| MI
    E[Empleado] -->|registra siempre| MI
```

- El stock vive en `inventarios`; el historial en `movimientos_inventario` (kardex).
- Cada movimiento actualiza el stock en la misma transacción, con `lockForUpdate` sobre `inventarios`.
- Para auditar sus modelos basta `use Auditable;` y agregarlos a `Auditoria::MODULOS`.
- Integración con OT: el momento de descontar stock sigue abierto (§15).

### 8.6 Autenticación

```mermaid
flowchart LR
    L[/login/] -->|cédula + contraseña| A{Auth::attemptWhen<br/>bloqueado_at = null}
    A -->|ok| D[Panel]
    A -->|falla| F[auditoría: login_fallido<br/>cédula + IP, nunca la contraseña]
    F --> L
    D -->|permission:modulo.accion| M[Módulos]
    D -->|role:superadmin| S[Sistema]
```

- Login es una página Volt sobria; 5 intentos por cédula+IP. La etiqueta del campo es "Cédula" (solo dígitos, 10); el campo del backend sigue siendo `cedula`.
- Sin registro público ni "¿Olvidó su contraseña?": la contraseña la restablece un administrador o superadmin desde *Empleados* (vuelve a ser la cédula). `/forgot-password` y `/reset-password/*` redirigen al login.
- Usuarios desde *Empleados* (pantalla unificada; `/panel/sistema/usuarios` redirige 301) o seeders. Al crear un Administrador o Superadmin, usuario = cédula y contraseña inicial = cédula; *Mi cuenta* avisa mientras siga igual.
- Logout: `fetch` POST `/logout` (Alpine) + `Livewire.navigate('/')`.
- Seeders: 2 `superadmin` y 2 `administrador` (Diego, el antiguo asesor). Usuario = contraseña = cédula, como al crear un empleado. **Cambiar antes de producción.**

### 8.7 Auditoría

```mermaid
flowchart LR
    M[Modelo con Auditable] -->|created / updated / deleted / restored| AU[(auditorias)]
    EV[Login / Logout / Failed] --> L[AuditarAcceso] --> AU
    AC[Acciones especiales<br/>bloquear, reabrir OT, cerrar sesión,<br/>limpiar caché, exportar] -->|Auditoria registrar| AU
    AU --> P[Sistema › Auditoría<br/>filtros, diff, PDF]
```

- 1 INSERT por evento, sin SELECT (usa los atributos en memoria; `sede_id` sale del propio registro).
- `actualizado` guarda solo los campos que cambiaron (antes/después). `password` y secretos se registran como `[oculto]`; `remember_token` no se registra.
- Los updates masivos por query builder no disparan eventos (no quedan auditados).


### 8.8 El modal "404 Not Found" en Nueva OT (causa y cómo se evita)

**Síntoma:** en `/panel/ordenes/nueva`, a veces una acción de Livewire (`POST /livewire-357b71be/update`) abría el modal "404 Not Found". La página cargaba bien y al reintentar funcionaba.

**Causa (demostrada):** el entorno, no el componente. Apache de Laragon corre PHP como módulo con hilos (`mod_php` ZTS + `mpm_winnt`: un proceso, muchos hilos). Laravel cargaba el `.env` con `putenv()` y lo leía con `getenv()`, que usan el entorno **del proceso**, compartido por las peticiones concurrentes; además PHP lo restaura al terminar cada petición. Como el repositorio de Dotenv es inmutable, una petición veía `APP_KEY` puesto por otro hilo, no lo escribía en la suya y, cuando ese hilo terminaba, se quedaba sin `APP_KEY`, `APP_DEBUG` ni `DB_*`. Sin `APP_KEY`, el endpoint de Livewire (`livewire-<8 hex del sha256 de APP_KEY>/update`) pasa a otro hash, la ruta pedida no existe y la respuesta es **404**. Sin `APP_DEBUG` tampoco hay Debugbar, por eso no quedaba rastro. Pasaba cuando dos peticiones coincidían: un clic que dispara una acción mientras corre otra, o el `GET /_debugbar/open` en paralelo.

Pruebas: el `access_log` de Apache tenía `POST /livewire-357b71be/update 404 6586` sin su `GET /_debugbar/open` detrás. Una ráfaga de 12 peticiones concurrentes reprodujo 4 × 404 y 6 × 500, con `production.ERROR: No application encryption key has been specified` y conexiones a `3306 / laravel` (los valores por defecto) en `laravel.log`. Con el arreglo, 1.680 peticiones concurrentes respondieron 200.

**Arreglo:** `Env::disablePutenv()` al principio de `bootstrap/app.php`. Así el `.env` se lee solo de `$_SERVER`/`$_ENV`, que son propios de cada petición. **No quitarlo.** `tests/Feature/EntornoConcurrenteTest.php` reproduce la carrera de forma determinista. Efecto secundario bueno: otra app Laravel servida por el mismo Apache ya no puede "prestarnos" sus variables.

**Descartado (con prueba):**
- Caché de rutas o de config vieja: no hay `routes-v7.php` ni `config.php` en `bootstrap/cache`, y `route:list` da el mismo hash.
- `.htaccess` y VirtualHost: los POST llegan a `index.php`.
- Modelo que ya no existe al rehidratar, o `findOrFail` en acciones: todas las interacciones del formulario por HTTP real dieron 200.
- Componente `#[Lazy]` o caché de componentes: el formulario no tiene hijos diferidos.
- Debugbar: no causa el 404, pero su `GET /_debugbar/open` es una de las peticiones concurrentes que lo disparaban.

**Lo que se endureció además (eran 404 posibles):**
- **Propiedades públicas de Livewire como ids, no modelos.** `Ordenes\Formulario::$ordenId`, `Vehiculos\Formulario::$vehiculoId` y `Vehiculos\Ficha::$vehiculoId` son `#[Locked]`. El modelo sale de un `#[Computed]` que reutiliza el que ya resolvió la ruta (`PersistentMiddleware::getResolvedRouteModel`), así que no suma consultas. Un modelo público se vuelve a buscar con `findOrFail` en cada petición y, si ya no existe, Livewire responde 404.
- **Nada de `findOrFail`/`abort(404)` en acciones de Livewire**: se usa `find()` y, si no está, un toast (`AvisaRegistroInexistente`) o un error en el campo. El caso más grave era `Convenios\Listado::render()`: si otro usuario eliminaba el convenio con el modal abierto, cada render daba 404.
- El `@click.outside` del buscador de la OT solo va al servidor si hay texto. Antes, cada clic en la página era una petición.
- En desarrollo **no** se usa `route:cache`, `config:cache` ni `optimize`: el hash del endpoint depende de `APP_KEY` y una caché vieja daría el mismo 404. Si alguien los corrió: `php artisan optimize:clear`.

### 8.9 Registro de errores (Sistema › Registro de errores)

Inspirado en el aviso de errores de otro sistema de la casa (ver el reporte de la sesión), reescrito con nuestras convenciones y con tabla propia.

```mermaid
flowchart LR
    EX[Excepción] -->|render| C[RegistroErrores::capturar]
    EX -->|report: comandos, colas| C
    C -->|huella sha256| U{¿transacción abierta?}
    U -->|no| UP[(upsert registros_error)]
    U -->|sí| T[al terminar la petición] --> UP
    C -.BD caída o error de conexión.-> LOG[laravel.log]
    C -->|código ERR-XXXXXX| R[respond: cabecera X-Codigo-Error]
    R --> TO[Toast de Livewire / página de error]
    UP --> P[Sistema › Registro de errores]
    P -->|resolver / reabrir| AU[(auditorias)]
    S[scheduler 03:15] --> PU[errores:purgar]
```

- **Captura** (`bootstrap/app.php → withExceptions`):
  - `render` registra toda excepción que termina en una respuesta, también los 404/403/419 que Laravel no reporta.
  - `respond` pone el código en la cabecera `X-Codigo-Error`.
  - `report` cubre lo que no pasa por una respuesta (comandos, colas, `report()` manual).
  - Una misma excepción se registra una sola vez. Se ignoran la validación, el 401 (login), el 429 y `HttpResponseException` (config `taller.errores.ignorar`), y todo 4xx que no sea 403, 404 o 419.
- **Qué guarda:** nivel (`critical` para errores de PHP, de BD o falta de APP_KEY; `error`; `warning` para 4xx), tipo (`excepcion`, `livewire`, `http_404/403/419/500`), código HTTP, mensaje redactado, clase, archivo y línea (si nace en `vendor`, la primera línea **del proyecto** que llamó), traza **sin argumentos** y truncada, método, URL (en Livewire, la de la pantalla), ruta, componente y acción de Livewire (sacados del payload sin guardarlo), usuario, sede (solo si ya estaba cargada), IP y navegador.
- **Agrupación:** la huella es el sha256 de tipo + clase + archivo + línea + (componente@acción, o ruta, o path normalizado); nunca el mensaje. Un mismo error es **una fila**: el upsert suma `ocurrencias` y mueve `ultima_vez`. `huella_abierta` vale la huella mientras el error está sin resolver y NULL al resolverlo, y tiene índice UNIQUE: una sola fila abierta por error, igual en MySQL y en SQLite. Si un error resuelto vuelve, nace una fila nueva y la vieja queda como historial.
- **404 de bots:** los 404 de visitantes **sin sesión** fuera de `/panel`, `/settings` y Livewire se cuentan en **una sola fila agregada**, con la última URL. Los del panel y los de usuarios con sesión se registran agrupados por error. Limitación: en una ruta que no existe Laravel no inicia la sesión, así que ese 404 queda sin usuario.
- **Privacidad:** no guarda payload, snapshot, cookies ni cabeceras. En la URL y el mensaje redacta toda clave que contenga `password`, `token`, `secret`, `key`, `authorization`, `cookie`, `signature` o `credential`, los hashes bcrypt y los valores secretos de la configuración (APP_KEY, contraseñas de BD, de correo y de redis).
- **Nunca rompe la petición:** todo va en `try/catch`. Si la BD del registro falla, o el error es de conexión a la BD, o falta APP_KEY, se escribe una línea en `laravel.log` y la respuesta sale igual.
  - Coste: 1 upsert por error y **ninguna consulta** en las peticiones sin error.
  - Si hay una transacción abierta, la escritura espera al final de la petición para no deshacerse con ella.
  - `taller.errores.conexion` permite escribir en otra conexión.
- **Código de referencia:** `ERR-` + los 6 primeros hex de la huella (`ERR-7F3A9C`). Es estable para el mismo error y se puede buscar en la pantalla.
- **Cara al usuario:** `resources/js/app.js` registra `Livewire.interceptRequest(...).onError` y cambia el modal por un toast: "No se pudo completar la acción. Código ERR-…".
  - 419: "Su sesión expiró", con enlace para iniciar sesión.
  - 403: "No tiene permiso".
  - Sin red: aviso de conexión.
  - En local se puede volver al modal de detalle con `TALLER_ERRORES_MODAL_LOCAL=true`.
  - Las páginas 403/404/419/429/500/503 (`resources/views/errors/`) usan la paleta y muestran el código y un enlace para volver (`wire:navigate`).
- **Pantalla** (`/panel/sistema/errores`, `Sistema\Errores`, solo superadmin):
  - Filtros por tipo, nivel, usuario, fechas y estado; búsqueda con debounce por mensaje, URL, componente, ruta o código ERR.
  - Detalle en modal con la traza (líneas del proyecto resaltadas, las de vendor plegadas) y "Copiar detalle" como texto.
  - Marcar resuelto / reabrir (auditado como `error_resuelto` / `error_reabierto`) y exportar el filtro a PDF (auditado).
  - El ítem del menú muestra los **errores** (`error`/`critical`) sin resolver de las últimas 24 h, de caché (60 s). Los avisos (404/403/419) no cuentan.
  - El visor de archivos de `storage/logs` sigue como pestaña "Archivos de log".
- **Purga:** `php artisan errores:purgar [--simular]` borra los resueltos con más de `dias_resueltos` (30) y todo lo que no se repite hace más de `dias_retencion` (90), en lotes de 500. Está programado a las 03:15 en `routes/console.php`. **El scheduler no corre solo.** En Laragon: Programador de tareas de Windows → una tarea que se repite cada minuto y ejecuta `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe artisan schedule:run`, iniciando en la carpeta del proyecto. En Linux: cron `* * * * * php artisan schedule:run`.

### 8.10 Formulario de OT: edición en el navegador, validación en el servidor

**Regla:** las interacciones de edición frecuentes viven en Alpine, sobre el estado de Livewire (`$wire`), sin ida al servidor. El servidor valida y recalcula todo al guardar. Lo que calcula el navegador es solo para mostrar.

| Parte | En el navegador (0 peticiones) | En el servidor (al guardar) |
|---|---|---|
| **Checklist de recepción** (`checklistRecepcion`) | Clic en la fila (o Espacio/Enter) marca el ítem y agrega `- Nombre` en línea propia a Observaciones; desmarcar quita solo esa línea si sigue igual. "+ Agregar ítem de checklist": ítem propio de esta OT (Enter agrega, Esc cancela, "×" lo quita) | `checklist.*.nombre` obligatorio, sin `<` ni `>`, ≤ `nombre_max`; ≤ `manuales_max` propios y ≤ `items_max` en total. Se guarda en el JSON de la OT con `manual: true`; **nunca** en `checklist_items`. Las notas por ítem de OT antiguas se conservan y se muestran de solo lectura (detalle y PDF); el formulario ya no las edita |
| **Presupuesto** (`presupuestoOt`) | Catálogo de servicios activos entregado una vez con la página (caché de `Catalogos`, invalidada por `InvalidaCatalogos`). Chip: agrega la línea o suma 1 si ya está (destello en la fila); chip agregado en el acento. Sin buscador de servicios. "+ Agregar ítem libre" queda deshabilitado (gris, con tooltip) mientras haya un ítem libre incompleto (`faltaLineaLibre`); el campo que falta se marca en rojo al salir de él o al intentar guardar. Cantidad, precio (filtro decimal, 2 decimales), descripción y quitar sobre `$wire.items` | Servicio fijo/producto: servicio existente y activo (o uno que la OT ya tenía), cantidad > 0, precio ≥ 0, descripción. Ítem libre (`Formulario::reglasLineas`): descripción recortada de 3 a 255, cantidad entera ≥ 1, precio > 0 con hasta 2 decimales. Totales con `CalculadorDescuento` (BCMath). `guardar(?string $totalNavegador)`: si el total del navegador no coincide, se guarda el del servidor y queda `Log::warning` |
| **Resumen y progreso** (`resumenOt`, `progresoOt`) | Totales en vivo en centavos enteros (mismo redondeo que `Dinero`); interruptor "Incluir IVA (x%)"; línea "Falta: …"; 5 pasos (vehículo y cliente, recepción, diagnóstico, técnico y estado, cobro) con estado pendiente / completo / con error y clic que lleva a la sección. Tras un Guardar con errores, scroll al primer campo con error | `incluye_iva` (columna boolean, default true; auditada con `Auditable`). `iva_porcentaje` se guarda siempre (tasa del día de la OT) |
| **Cobro** | Estado de cobro diferido: Pendiente deshabilita la forma de cobro y la deja en `null` en `$wire` (0 peticiones) | Se normaliza a `null` si no está pagado; `forma_cobro` ∈ `OrdenTrabajo::FORMAS_COBRO` (efectivo, transferencia), `required_if` pagado y `prohibited` si no. Al editar se acepta la forma que la OT ya tenía (`tarjeta` en OT antiguas: "ya no se ofrece") |

Detalles que no se rompen:
- **`wire:ignore`** en las zonas que dibuja Alpine (checklist, chips + tabla, resumen, progreso): el morph de Livewire no pisa lo que el usuario edita. Los errores de esas zonas se leen de `$wire.$errors` cada vez que Livewire responde (`$wire.$interceptMessage`).
- `$wire.entangle()` y `$wire.prop = …` son **diferidos**: viajan con la siguiente acción. No usar `.live` para estas interacciones.
- Propiedades `#[Locked]` solo para mostrar: `presupuesto` (% de descuento del convenio, % de IVA, subtotal de líneas de Inventario, nombre del convenio) y `guia` (cliente y placa). Se actualizan al cambiar de cliente o vehículo, sin consultas extra.
- Coma decimal en cantidad y precio: se cambia a punto al salir del campo.
- Al editar, si el checklist es el mismo salvo el orden de las claves (el JSON de MySQL las reordena), no se reescribe: si no, cada guardado dejaba una auditoría falsa.
- Diseño: una tarjeta por sección (`<x-seccion-ot>`: número, título en mayúsculas pequeñas y ayuda), columna derecha sticky con scroll propio, barra inferior sticky con Cancelar y Guardar.

Medición (`MedicionFormularioOtTest`, `docs/REPORTE_2026-11-22_formulario_ot.md`): clic en un chip de 1 petición (24–34 KB, 163–201 ms en Apache con OPcache) a 0; carga inicial 1 consulta (igual).

> Lo anterior describe el mecanismo (vigente). El **diseño** del formulario cambió el 2026-11-24: una sola columna, sin Progreso, Ingreso, nivel de combustible ni diagnóstico. Ver §8.11.

### 8.11 Ajustes del panel v2 (2026-11-24)

**Modal único** (`<x-modal>`, `Alpine.data('modal')`): se teletransporta a `<body>`, se muestra con `x-show` (el DOM no se recrea), bloquea el scroll de fondo con compensación de la barra, atrapa el foco, cierra con Esc/× y lleva al primer campo con error tras un envío fallido. Dos causas que no deben volver (las vigila `tests/Unit/ModalGlobalTest`):
- Un `transform` o una animación con relleno (`both`/`forwards`) en el contenedor de la página convierte a ese contenedor en la referencia de los `position: fixed`: el fondo del modal quedaba recortado (franja blanca).
- `wire:transition` hace que Livewire 4 lance una View Transition de **toda la página** en cada respuesta: con el fondo oscuro abierto se veía el "microcorte negro".

**Formulario de OT** (`Ordenes\Formulario`): 1 Cliente y vehículo · 2 Recepción · 3 Presupuesto · 4 Descuento (solo con empresa colaboradora) · 5 Técnico, estado y cobro · 6 Resumen. `fecha_ingreso = now()` al crear; `sede_id` = la del empleado del usuario o la principal (selector solo si hay más de una activa).

**Registro rápido** (`Ordenes\RegistroRapido`): componente hijo; se abre con `abrir-registro-rapido` y al guardar emite `cliente-registrado` (ids). Así no re-renderiza la OT.

**Checklist**: arranca vacío; el catálogo lo construyen los usuarios (`crearItemChecklist`, `#[Renderless]`). Un ítem marcado en alguna orden no se elimina, se desactiva.

**Observaciones con viñetas**: el textarea lleva la directiva Alpine `x-vinetas` (`resources/js/app.js`, reutilizable): antepone `- ` al escribir, Enter abre una viñeta nueva (sobre una viñeta vacía la quita), pegar pone `- ` a cada línea y Backspace tras `- ` borra el guion. 0 peticiones por tecla. Al guardar el servidor normaliza con `App\Support\TextoVinetas` (sin líneas vacías ni viñetas sueltas). Una línea de un servicio ya borrado (`servicio_fijo` con `servicio_id = null`) se edita como ítem libre.

**Descuento por orden**: `descuento_tipo` (`ninguno | rol | porcentaje`, `App\Enums\TipoDescuento`) y `descuento_porcentaje`. Sin empresa colaboradora el servidor lo fuerza a ninguno; una OT que ya lo tenía lo conserva.

**Servicios**: ~~por categoría, destacados a mano~~ (reemplazado el 2026-12-01, ver §8.12). La OT no tiene buscador de servicios: muestra todos los servicios como botones y el ítem libre. El catálogo de fábrica trae 3 (ver migración `2026_11_29_000002`).

**Marcas**: `<x-combobox-marca>`; la marca nueva se crea al guardar (`Marca::resolver`, sin duplicar por mayúsculas o tildes). El modelo es texto libre.

**Fotos**: navegador (canvas → WebP) → temporal de Livewire → `FotosVehiculo` (GD, sin EXIF, miniatura) en `storage/app/private/vehiculos/{id}`. Solo se sirven por `vehiculos.fotos.show` (auth + permiso + scopeBindings + policy, caché privada). El portal no las muestra.

**Etiqueta QR**: `<x-boton-etiqueta>` abre `<x-modal-etiqueta>` (en el layout): un iframe con la misma página que se imprime.

**Empleados**: pantalla unificada con el acceso al sistema (`GestorEmpleados`, `EmpleadoPolicy`). Desde el 2026-12-01 el acceso sale del cargo (§8.12).

**Filtros de teclado**: `x-filtro="'digitos'"` (`resources/js/app.js → FILTROS`). Ojo en Livewire 4: `wire:model.blur` solo sincroniza en el navegador; para ir al servidor al salir del campo es `wire:model.live.blur`.

### 8.12 Ajustes de administración (2026-12-01)

**Empresas colaboradoras**: tabla Empresa · RUC · Contacto · Clientes · Acciones (Editar · Agregar · Eliminar). "Agregar" abre el modal *Agregar clientes a {Empresa}*: buscador por cédula/RUC, nombre o placa (`Cliente::buscar`, debounce 300 ms, máx. `taller.convenios.buscador_max`, **1 consulta**; el nombre de la otra empresa sale de la caché de catálogos) y la lista de sus clientes (máx. `clientes_modal_max`) con "Quitar" (→ "No aplica"). Exige `empresas.editar`; cada cambio queda auditado por `Auditable` de `Cliente`.

**Empleados**:
- Cargos `tecnico`, `admin`, `superadmin`; el rol sale del cargo. Formulario: Nombres, Apellidos, Cédula (módulo 10), Teléfono (opcional, `09` + 8 dígitos), Cargo, Sede (texto si hay una sola). Sin especialidad, sin "activo", sin contraseña: el componente solo guarda esos seis campos.
- `GestorEmpleados::guardar`: con cargo de acceso crea (contraseña = cédula) o actualiza el usuario y sincroniza el rol; al pasar a Técnico **borra** el usuario y sus sesiones. Cambiar la cédula cambia `users.cedula` (único) y no la contraseña.
- `restablecerContrasena`: contraseña = cédula, `remember_token` nuevo, sesiones cerradas, auditoría `password_restablecida`.
- `eliminar`: sin historial (no figura como asesor ni técnico de una OT ni en `ot_estados`) borra empleado y usuario; con historial quita el acceso (borra el usuario) y deja `activo = false`, marca **interna**: el empleado sale de la tabla y de los selectores (`scopeVisibles`, `tecnicosActivos`, `asesoresActivos`) y las OT siguen mostrando su nombre. Las citas no guardan empleado.
- `EmpleadoPolicy`: `update`/`delete`/`restablecerContrasena` niegan a un administrador sobre un superadmin; `asignarCargo` niega el cargo Superadmin a quien no es superadmin (403 si se fuerza). Nadie se cambia su propio cargo ni se elimina.

**Catálogos — servicios**: una sola tabla (Orden · Servicio · Descripción · Precio ref. · Destacado · Acciones); "Orden" es el número de fila según el uso. Formulario: servicio, descripción y precio (≥ 0, 2 decimales). Eliminar es definitivo (la FK `ot_items.servicio_id` es `nullOnDelete`: la línea conserva descripción y precio; al editar esa OT se trata como ítem libre). `App\Services\ServiciosDestacados`: uso = OT distintas con una línea `servicio_fijo` del servicio en los últimos `servicios_destacados_dias` (90); destacados = los `servicios_destacados_cantidad` (3) más usados con uso > 0, empates por nombre. Una consulta agregada en caché (`taller:servicios:usos:v1`), invalidada al guardar o eliminar una OT (`OrdenTrabajoObserver::saved/deleted`) o un servicio. La OT muestra **todos** los servicios como botones, más usados primero, con la etiqueta "Destacado".

**Datos del taller — logo**: sin campo IVA (sigue `empresa.iva_porcentaje`). `App\Services\LogoEmpresa` acepta PNG, JPG, WEBP e ICO (≤ 2 MB; ICO: toma la imagen más grande, PNG o DIB), **no SVG**, re-codifica con GD y guarda en el disco `public` (`storage/app/public/empresa/`): `logo.png` (alto 64, ancho proporcional), `favicon-32.png` y `apple-touch-icon.png` (180, fondo blanco). URLs con `?v={updated_at}`. `<x-marca-empresa>` en la barra del panel, el portal y el login (escucha `marca-empresa-actualizada` para cambiar el logo sin recargar: la barra es persistente); `partials/iconos` en todos los layouts. Requiere `public/storage` (`php artisan storage:link`).

**Mi cuenta** (`App\Livewire\Cuenta\MiCuenta`, layout del panel, sin Flux): `/settings/profile` (Perfil: nombre solo letras, cédula de solo lectura, correo opcional en minúsculas) y `/settings/password` (actual, nueva ≥ 8 y confirmación; cierra las demás sesiones). El aviso "Su contraseña inicial es su cédula…" se calcula con `Hash::check` al cargar. El menú de usuario dice "Mi cuenta".

### 8.13 Rediseño corporativo, borrado rápido y sedes (2026-12-02)

**Borrado rápido con "Deshacer"** (formulario de OT): el × de un ítem del checklist o de un botón de servicio (solo con `catalogos.eliminar`; aparece al pasar el cursor, siempre visible en pantallas táctiles) no abre modal. El navegador quita el elemento (animación `.saliendo`), quita su línea "- Nombre" de Observaciones si estaba marcado y, si era un servicio con línea en la OT abierta, la convierte en ítem libre. `Taller.borrarDiferido` (`resources/js/app.js`) muestra el toast "· Deshacer" 5 s: si nadie deshace, llama a `Formulario::eliminarItemChecklist(nombre)` / `eliminarServicioCatalogo(id)` (`#[Renderless]`, `authorize('catalogos.eliminar')` → 403). Deshacer restaura todo en el navegador y el servidor no se entera. Al navegar (`livewire:navigating`) los pendientes se ejecutan antes de salir; si se cierra la pestaña dentro de los 5 s, el borrado puede no llegar (queda el ítem: lo conservador). Un ítem del checklist marcado en alguna orden se **desactiva** en vez de borrarse (sale del catálogo igual).

**Resumen de la OT** (reemplazado por las dos columnas de §8.14): técnico (solo el nombre) arriba → totales con "Incluir IVA" → junto al TOTAL, `<x-segmentado modelo="estado_cobro">` (diferido) y la forma de cobro (deshabilitada y en "—" con Pendiente) → aviso "Falta: …" al final.

**Facturar** (listado de OT): botón sin lógica; toast info en el navegador. `// TODO FACTURACION` en `Ordenes\Listado` y en la vista. No hay rutas de facturación.

**Sedes** (`/panel/sedes`, `App\Livewire\Sedes\Listado`, `App\Services\GestorSedes`):
- Siempre exactamente una principal: marcar otra desmarca la anterior en una transacción (filas bloqueadas); la única principal no se desmarca (error en el campo) ni se elimina. La primera sede del taller es principal aunque no se marque.
- Eliminar solo sin `empleados`, `ordenes_trabajo`, `citas`, `inventarios`, `movimientos_inventario` ni `facturas` (conteos con el query builder: no se usa código de Inventario ni de Facturación). El toast dice cuáles y cuántos ("1 empleado, 2 órdenes de trabajo y 1 cita").
- `codigo` (NOT NULL UNIQUE) se genera de las iniciales del nombre. `activa` no se edita en pantalla (todas las de la pantalla son activas).
- Sede usa `InvalidaCatalogos`: al guardar o borrar se invalida la caché (selector de la OT, portal, citas).

### 8.14 Pulido: listado de OT, agenda de citas, resumen y datos (2026-12-03)

- **Listado de OT** (`.tbl-ot` en `panel.css`): `table-layout: fixed` con anchos para 1366 px (sin scroll horizontal), fecha y hora apiladas, textos truncados con `title`, acciones de ícono de 32 px con tooltip (Facturar · Ver / Editar · Etiqueta QR; `<x-boton-etiqueta :icono="true">`). 1024–1279 px: técnico bajo el cliente e ingreso bajo el código (`.solo-compacto`). < 1024 px: cada `<tr>` se dibuja como tarjeta con CSS grid (una sola marca HTML). Tarjetas: OT activas · Recibidas · En proceso · Citas pendientes.
- **Agenda de citas**: §8.4.
- **Resumen de la OT**: dos columnas desde 1024 px (`.resumen-ot`): "Asignación y cobro" (técnico, segmentado Pendiente | Pagado, forma de cobro deshabilitada en "—" con Pendiente) y "Totales" (IVA, subtotal, descuento, IVA, TOTAL). En móvil primero los totales (`order`).
- **Formularios**: Clientes usa la grilla alineada del registro rápido (`<x-campos-cliente :alineado="true">`, modal md); servicio y precio en una fila; empresas y datos del taller con `form-alineado`. Se quitó el aviso de "contraseña inicial = cédula" de Mi cuenta.
- **Datos**: una sola sede (Matriz) y solo los empleados de los dos superadmin (migración `2026_12_03_000003`). Los seeders siembran solo eso; los tests crean el personal con `Database\Factories\EmpleadoFactory` y el trait `Tests\Concerns\PersonalDePrueba` (`administrador()`, `segundoAdministrador()`, `tecnico()`, `tecnicos()`).

---

## 9. Lógica de negocio

| Pieza | Ubicación | Qué hace |
|---|---|---|
| `GeneradorCodigoOT` | `app/Services/` | Código atómico por año (formato en config); excepción clara sin fila `empresa` |
| `CalculadorDescuento` | `app/Services/` | Totales de OT con `Dinero` (exacto) según el **tipo y % de la orden** y el interruptor de IVA |
| `GestorConvenios` | `app/Services/` | Eliminar (soft delete; no si tiene clientes) y restaurar |
| `BorradoDefinitivo` | `app/Services/` | Eliminar cliente (con sus vehículos y fotos) o vehículo, definitivo; bloqueado si hay OT o citas. Policies `ClientePolicy` / `VehiculoPolicy` (`delete`) |
| `GestorEmpleados` | `app/Services/` | Empleado + usuario + rol (del cargo) en una transacción; restablecer contraseña; eliminar u ocultar con historial (§8.12) |
| `GestorSedes` | `app/Services/` | Una sola sede principal (transacción), borrado protegido por registros, código interno (§8.13) |
| `ServiciosDestacados` | `app/Services/` | Uso de servicios en las OT de los últimos D días (1 consulta en caché) y orden por uso |
| `LogoEmpresa` | `app/Services/` | Logo, favicon y apple-touch-icon re-codificados con GD en el disco público |
| `FotosVehiculo` | `app/Services/` | Recodifica con GD a WebP (sin EXIF), miniatura y guardado en disco privado |
| `ReglasCliente` / `ReglasVehiculo` | `app/Support/` | Normalización y validación únicas (pantallas y registro rápido) |
| `Permisos` | `app/Support/` | Roles y permisos; `sincronizar()` idempotente |
| `Dinero` | `app/Support/` | Redondeo half-up a 2 decimales con BCMath; respaldo en centavos enteros |
| `Catalogos` | `app/Support/` | Catálogos en UNA clave de caché; se invalida al guardar (`InvalidaCatalogos`). `asignarConvenios()` carga el convenio de clientes desde la caché (0 consultas) |
| IVA | `empresa.iva_porcentaje` / `ordenes_trabajo.iva_porcentaje` | Vigente / histórico |
| `OrdenTrabajoObserver` | `app/Observers/` | Código, IVA histórico, traza en `ot_estados`, `fecha_entrega`, km del vehículo |
| `VehiculoObserver` | `app/Observers/` | Genera `qr_token` |
| `Auditable` | `app/Models/Concerns/` | Auditoría automática |
| `CedulaRucEcuador` | `app/Rules/` | Cédula módulo 10; RUC natural = cédula + 001; sociedades por estructura |
| `PlacaEcuador` | `app/Rules/` | `AAA1234`, `AAA123`, motos `AB123C`; se guarda en mayúsculas sin guion |

Orden de cálculo (verificado en `CalculadorDescuento`): `subtotal = Σ round(cant × precio, 2)`, `descuento = round(subtotal × %orden, 2)`, `base = subtotal − descuento`, `iva = round(base × iva%, 2)` (0 si la OT no incluye IVA), `total = base + iva`. El navegador repite el mismo cálculo en centavos enteros solo para mostrar (`resources/js/app.js → totalesOt`).

---

## 10. Rendimiento: "optimizado como un videojuego"

| Técnica | Dónde | Regla |
|---|---|---|
| `wire:navigate` en todos los enlaces internos | Panel, portal, login | Lo vigila `NavegacionTest` (salvo PDF/etiquetas en otra pestaña) |
| `@persist('marco-panel')` | Cabecera + menú del panel | No se re-renderiza en el navegador al navegar; el ítem activo lo marca Alpine |
| Barra de progreso | `config/livewire.php` | Amarillo corporativo (`taller.colores.amarillo`) |
| `wire:model.live.debounce.300ms` | Buscadores | Nunca `.live` sin debounce en texto |
| `wire:key` | Todo `@foreach`, incluidos `<option>` | Obligatorio |
| `#[Computed]` | Datos derivados | En vez de propiedades públicas pesadas |
| `#[Lazy]` + placeholder | Auditoría, Estado del sistema, Logs | La página abre al instante con el skeleton; el bloque llega en una segunda petición y aparece con fundido |
| Datos por pestaña | Catálogos | Solo se consulta la pestaña visible (de 4 a 1 consulta) |
| Bajo demanda | Diff de auditoría | Se renderiza solo la fila abierta (de 245 KB a 72 KB) |
| Eager loading + `preventLazyLoading` | Consultas | Un N+1 lanza excepción fuera de producción |
| Paginación (`config/taller.php → paginacion`) | Listados | Nunca `->get()` de tablas que crecen |
| Caché de catálogos con invalidación | Catálogos, empresa | Una lectura por request |
| `wire:loading` / `wire:dirty` | Botones y formularios | "Guardando…", "Cambios sin guardar" |
| Ids en propiedades públicas | Componentes que reciben un modelo | `#[Locked]` id + `#[Computed]` que reutiliza el modelo de la ruta: snapshot chico, sin 404 al rehidratar, sin consultas extra (§8.8) |

Medición: `php vendor/bin/phpunit --group=medicion` (consultas, ms, HTML y payload Livewire por pantalla; `MedicionAccionesTest`: KB, consultas y ms de cada petición de update) y `RendimientoConsultasTest` (topes y N+1).

---

## 11. Diseño visual y movimiento

Colores corporativos (2026-12-02). Única fuente de los hex: el `@theme` de `resources/css/app.css`; `panel.css` y las vistas usan tokens (`bg-azul-800`, `var(--color-gris-200)`, alias `--c-*`, `color-mix` para transparencias). Lo que no lee variables CSS (PDF de dompdf, etiqueta QR imprimible, `theme-color`, barra de Livewire) usa `config('taller.colores')`, que `tests/Unit/ColoresCorporativosTest` compara con el `@theme`. El mismo test vigila que no vuelva la paleta anterior (`#1E40AF`, `#1F2937`, `#D1D5DB`, `#F4F5F7`…) ni hex sueltos en vistas y `panel.css`.

| Token | Valor | Uso |
|---|---|---|
| `azul-800` (corporativo) | `#0B2D5B` | Sidebar, encabezado del portal, títulos, botón primario, enlaces, totales |
| `azul-900 / 700 / 600 / 100 / 50` | `#071E3D` / `#123E7A` / `#1A4F96` / `#E3EAF4` / `#F1F5FA` | Fondo de modal y menú móvil / hover y activo / info / fondos de info y hover de fila |
| `amarillo-500` (dinámico) | `#F4B400` | Botón acento (CTA de cada pantalla), barra del ítem activo, anillo de foco, número de sección. Siempre con texto `grafito` |
| `amarillo-600 / 100 / 50` | `#D99F00` / `#FDF1CC` / `#FFF9E6` | Hover del acento / etiqueta Destacado, fila nueva |
| `gris-700 / 500 / 400 / 200 / 100 / 50` | `#4B5259` / `#6B7280` / `#9FA6AD` / `#D9DDE1` / `#EEF0F2` / `#F6F7F8` | Texto secundario / placeholder e íconos / bordes y deshabilitados (nunca texto) / bordes / fondos / fondo de página |
| `grafito` | `#17191D` | Texto principal |
| `exito`, `peligro`, `advertencia` (+ `-suave`) | `#15803D`/`#DCFCE7`, `#B91C1C`/`#FEE2E2`, `#B45309`/`#FEF3C7` | Estados (separados del amarillo de marca). Info = azul 600 sobre azul 100 |

Contrastes verificados (WCAG AA) en `docs/PROGRESO-REDISENO.md`. Tipografía: pila de sistema; títulos 23 px, secciones 15–16 px, cuerpo 14 px, ayudas 12–13 px en gris 700. Radios: 8 px tarjetas y modales, 6 px botones e inputs; sombras cortas (`--shadow-corta`, `--shadow-elevada`).

**Componentes (uno por tipo):** `<x-boton>` (primario · acento · secundario · peligro · fantasma · icono; sm · md · lg; `accion` = spinner + deshabilitado), `<x-tarjeta>`, `<x-segmentado>` (radio con indicador deslizante; diferido o `live`), `<x-estado>` (OT, cobro y citas con los mismos colores; el select de estado del listado los usa), `<x-icono>` (SVG hechos a mano), `<x-icono-vehiculo>` (WebP 32/64/128 + PNG, `alt=""`), `<x-modal>`, `<x-skeleton-tabla>`, toasts. Las clases `.btn*`, `.inp`, `.panel`, `.tbl` existentes son la implementación de esos componentes: las 25 vistas de pantalla tomaron el diseño sin reescribirse.

Reglas: sin degradados salvo el brillo del botón acento y el shimmer del skeleton; sin emojis ni ilustraciones; el amarillo nunca como texto sobre blanco (1.85:1); el gris 400 nunca como texto; logo solo si el taller sube el suyo (en el encabezado azul va sobre una pastilla blanca).

### Movimiento (`resources/css/movimiento.css`)

| Elemento | Animación |
|---|---|
| Cambio de página | Fundido del contenedor (`.pagina-entra`, sin transform); los bloques `.escalonado > *` suben 4 px con 40 ms de escalonamiento |
| Botones | Hover `translateY(-1px)`, presionado `scale(.97)`, 150 ms; el acento con un brillo que cruza una vez por hover (450 ms) |
| Ítem activo del menú | Barra amarilla que se desliza (`transform`); sidebar bajo 1024 px entra con `translateX` |
| Segmentado | Indicador que se desliza (`transform`, 200 ms) |
| Modales | Fondo con fundido + caja `scale(.98 → 1)` 150 ms (`<x-modal>`, `x-show`). Prohibido `wire:transition` |
| Toasts | Abajo a la derecha, entran 8 px desde abajo, se van solos (4 s; error 8 s; "Deshacer" 5 s) |
| Contadores de resumen (OT) | Conteo ascendente de 400 ms (`x-contador`) |
| Ítem quitado (checklist, servicio) | `.saliendo`: fundido + `scaleY` 200 ms |
| Fila nueva | Resaltado amarillo 100 que se apaga en ~1 s |
| Skeleton | Barras grises con shimmer suave (bucle) |
| Spinner de carga | Giro de 700 ms (bucle) |
| Stepper del portal | Paso actual con un pulso (anillo que se expande y se apaga; bucle) |

Solo `opacity` y `transform` (los hover de color usan transiciones de color, que no fuerzan reflow); ease-out al entrar, ease-in al salir. `prefers-reduced-motion: reduce` → sin movimiento: cambios instantáneos, sin bucles ni brillo. `tests/Unit/MovimientoCssTest.php` lo verifica (duraciones, propiedades, bucles nombrados y apagados, degradados solo donde se permiten).

---

## 12. Configuración: nada quemado

| Dónde | Qué va |
|---|---|
| `.env` | Credenciales, URL, puertos (`DB_PORT=3307`), entorno, drivers |
| `config/taller.php` | `iva_por_defecto` (respaldo), `mantenimiento.intervalo_km`, `citas` (apertura, cierre, `duracion_franja_min`, días máx.), `portal` (throttle, límites y `historial_visible` de la línea de tiempo), `paginacion` (por listado), `codigo_ot` (prefijo, relleno), `ordenes` (`cargos_tecnico`, `cargos_asesor`, `transiciones`, `reabrir_a`, `items_max`, `checklist.nombre_max/items_max`), `servicios_destacados_cantidad` / `servicios_destacados_dias`, `logo` (disco, tamaños), `convenios` (buscador del modal Agregar), `auditoria.max_filas_pdf`, `cache.ttl_seg`, `errores` (activo, conexión, tamaños, días de purga, contador del menú, modal en local, excepciones ignoradas, claves sensibles) |
| `config/livewire.php` | Layout por defecto y barra de progreso |
| `config/taller.php → colores` | Hex corporativos para dompdf, la etiqueta QR y `theme-color` (mismos del `@theme`) |
| Tabla `empresa` | Nombre, RUC, dirección, teléfono, logo/favicon/apple-touch-icon, `iva_porcentaje` vigente (ya no se edita en pantalla) |
| Tablas de catálogo | Marcas, modelos, servicios, checklist |
| Constantes de modelo | Estados de OT/citas, cargos, formas de cobro, combustibles: el código ramifica por ellos (las **transiciones** sí están en config) |
| Spatie | Roles como datos |
| `lang/es/*` | Validación, contraseñas, `convenios.php`, `errores.php` (toast, páginas de error, avisos de registro inexistente) y `ordenes.php` (formulario de OT: secciones, checklist, presupuesto, resumen, progreso, formas de cobro). El resto de los textos de las vistas sigue en Blade (pendiente, §15) |

---

## 13. Pruebas y calidad

- **Por defecto SQLite en memoria** (`phpunit.xml`): `php artisan test` → 201 tests.
- **MySQL** (`phpunit.mysql.xml`, BD `taller_automotriz_test` en 3307): `php vendor/bin/phpunit --configuration=phpunit.mysql.xml` → 202 tests (incluye el grupo `mysql`: concurrencia real del código OT).
- **En paralelo** (paratest, 3 procesos: lo más rápido medido en esta máquina de 4 núcleos con MySQL local):
  - `composer test:rapido` → SQLite en paralelo (~25 s frente a ~50 s en serie).
  - `composer test:mysql` → MySQL en paralelo sin el grupo `mysql` (Laravel crea `taller_automotriz_test_test_1…3`) y luego `test:serie`.
  - `composer test:serie` → solo el grupo `mysql` (concurrencia del código OT: lanza sus propios procesos y no debe competir con otros).
  - Equivalentes: `php artisan test --parallel --processes=3` / `php artisan test --parallel --processes=3 --configuration=phpunit.mysql.xml --exclude-group=mysql --exclude-group=medicion` / `php vendor/bin/phpunit --configuration=phpunit.mysql.xml --group=mysql`. Alternativa con variables: `$env:DB_CONNECTION="mysql"; $env:DB_PORT="3307"; $env:DB_DATABASE="taller_automotriz_test"; php artisan test`.
- **Medición** (grupo `medicion`, fuera de la suite): `php vendor/bin/phpunit --group=medicion`.
- Suites nuevas: `ConveniosNombreUnicoTest` (variantes de mayúsculas/tildes/espacios, editar, eliminadas, restaurar, índice, carrera), `NombreNormalizadoMigracionTest` (`DatabaseMigrations`: BD nueva, rollback y migración detenida por duplicados), `EmpresasColaboradorasInicialesTest` (migración de datos: 13, sin duplicar, respeta cambios y eliminadas, `down()` conservador), `RegistroRapidoConvenioTest` (selector, validación, cliente existente, descuento en la OT, consultas).
- Suites del formulario de OT: `FormularioOtChecklistTest` (checklist con ítems propios, validación, notas antiguas, auditoría sin cambios falsos), `FormularioOtPresupuestoTest` (líneas, totales exactos, manipulación, servicio inactivo), `FormularioOtDisenoTest` (tarjetas, barra), `FormularioOtIvaCobroTest` (IVA por OT, formas de cobro, resumen guiado). Medición: `MedicionFormularioOtTest` (grupo `medicion`).
- Suites de la sesión de errores: `HumoAccionesLivewireTest` (**permanente**: cada componente con su rol, propiedades y acciones con casos borde, y POST real al endpoint de update por pantalla con los 4 perfiles; todo componente nuevo entra aquí), `EntornoConcurrenteTest` (la carrera de `putenv`), `NuevaOt404Test` (secuencia del usuario, ruta real de update, registros que ya no existen), `RegistroErroresTest` (captura, agrupación, bots, privacidad, BD caída, transacción, purga, páginas de error), `SistemaRegistroErroresTest` (pantalla). Helper `tests/Concerns/PeticionLivewire`: hace el POST de update como el navegador.
- Suites relevantes: `HumoRutasTest` (todas las rutas GET × invitado/sin rol/admin/superadmin), `MontajeComponentesTest` (cada componente con su rol + acciones), `NavegacionTest`, `RendimientoConsultasTest`, `AuditoriaTest`, `SistemaTest`, `ConveniosEliminarTest`, `BugsVerificacionTest`, `ConcurrenciaCodigoOtTest`, `TallerOrdenesTest`, `TallerModulosTest`, auth y settings, `MovimientoCssTest`.
- Suites del pulido (2026-12-03): `OtTresEstadosTest`, `OrdenesListadoCompactoTest`, `CitasAgendaTest` (días, anticipación, franja pasada, cupo, cancelada libera, disponibilidad del mes; panel y portal), `ConcurrenciaCitasTest` (grupo `mysql`), `LimpiezaDatosPruebaTest`.
- Toda funcionalidad nueva lleva un test Feature del camino feliz y uno de validación. Antes de un PR: ambas suites en verde.

---

## 14. Equipo, propiedad del código y Git

### Reparto

| Persona | Zona |
|---|---|
| **Sebastian** (dueño) | Todo excepto Inventario |
| **Segundo dev** | Solo Inventario: `app/Livewire/Inventario/`, `app/Models/Inventario/`, `resources/views/livewire/inventario/`, `routes/inventario.php` |

Cambios fuera de la zona propia: se coordinan por PR.

### Ramas

```mermaid
gitGraph
    commit id: "main (protegida)"
    branch develop
    commit id: "integración"
    branch feature/ordenes-vehiculos
    commit id: "OT, vehículos, login"
    branch feature/panel-sistema
    commit id: "Sistema, auditoría, bugs"
    checkout develop
    merge feature/panel-sistema
    branch feature/inventario
    commit id: "inventario"
    checkout develop
    merge feature/inventario
    checkout main
    merge develop tag: "release"
```

- `main`: protegida, solo por PR desde `develop`. `develop`: integración.
- `feature/panel-sistema` sale de `feature/ordenes-vehiculos` (contiene todo su trabajo); se integra a `develop` por PR.
- Commits pequeños en español; lock files commiteados.

### Próximos pasos

1. Revisión manual en el navegador (ver `docs/REPORTE_2026-11-20.md`).
2. PR `feature/panel-sistema` → `develop`; proteger `main`; invitar al segundo dev.
3. Segundo dev crea `feature/inventario` desde `develop` y aplica `Auditable` a sus modelos.

---

## 15. Supuestos, ambigüedades y riesgos

| # | Tema | Situación | Estado |
|---|---|---|---|
| 1 | **Quién hace el login** | Notas: el segundo dev; traspaso: hecho por Sebastian | **Abierto**: se sigue el traspaso, confirmar con el equipo |
| 2 | Campos públicos de la ficha | — | **Resuelto** (§8.1): sin precios, notas ni diagnóstico; nombre, documento y VIN enmascarados |
| 3 | Seguridad de la consulta por cédula | Sin verificación, alguien con la cédula ve los vehículos de otra persona | **Throttle resuelto** (rutas + acciones). **Abierto (negocio)**: si se pide verificación adicional |
| 4 | Estados de OT | — | **Resuelto**: `enum` + `OrdenTrabajo::ESTADOS` (5 estados); transiciones en config; `ot_estados` es historial |
| 5 | Técnicos por OT | — | **Resuelto**: uno (`tecnico_id`); cargos en `cargos_tecnico` |
| 6 | Capacidad de citas por franja | — | **Resuelto (hecho)**: hoy no hay límite; solo se evita la cita duplicada del vehículo. Definir capacidad es decisión de negocio (ver reporte) |
| 7 | Momento de descontar stock | No definido | **Abierto**: se acuerda por PR entre ambos devs |
| 8 | Nombres de columnas | — | **Resuelto**: `clientes.tipo_documento` + `numero_documento` (UNIQUE); vehículo: `placa`, `anio`, `color`, `vin`, `numero_motor`, `tipo_combustible`, `transmision`, `kilometraje_actual`, `intervalo_mantenimiento_km`, `qr_token`, `activo` |
| 9 | Versiones del stack | — | **Resuelto**: verificadas en `composer.lock` (§3) |
| 10 | Contraseñas de seeders | Usuario = contraseña en desarrollo | **Abierto**: cambiar antes de producción |
| 11 | Textos en `lang/es` | Las vistas tienen los textos en Blade | Pendiente (fuera de alcance de esta sesión) |
| 12 | Otros módulos con `activo` | Empleados, vehículos, checklist, sedes (la pantalla de Sedes borra definitivo y no edita `activa`) | Pendiente de decidir (ver reporte) |
| 13 | Filtrado por sede | Los listados muestran todas las sedes | Pendiente: definir si el admin ve solo su sede |
| 14 | Nombre de empresa colaboradora único | — | **Resuelto** (§7.6): `nombre_normalizado` UNIQUE, incluye eliminadas |
| 15 | Porcentajes reales de convenio | Ya no aplica: el descuento se elige por orden | Cerrado (2026-11-24) |
| 16 | Empresas de demo en BD de desarrollo | — | **Resuelto**: eliminadas (soft delete) el 2026-11-21, restaurables desde Sistema |
| 17 | CSS de Flux en el bundle del panel | — | **Resuelto** (2026-12-02): ninguna vista usa Flux; se quitaron su import y los restos del starter kit. CSS: 61 KB (12 KB gzip) |
| 18 | PHP como módulo con hilos en Apache | `mod_php` ZTS comparte el entorno del proceso: con `putenv` las peticiones concurrentes perdían APP_KEY (§8.8) | **Resuelto** con `Env::disablePutenv()`. En producción conviene PHP-FPM/FastCGI de todos modos |
| 19 | Usuario en 404 de rutas inexistentes | Laravel no inicia la sesión si la ruta no existe: el registro de errores no sabe quién era | Aceptado (registrarlo costaría una sesión por cada bot) |
| 21 | Sedes "Quito Norte" y "Quito Sur" en la BD local | — | **Resuelto** (2026-12-03): migración `2026_12_03_000003` las eliminó y pasó todo a Matriz |
| 23 | Enum `ordenes_trabajo.estado` | Sigue admitiendo `listo_entrega` y `cancelado` (no se alteró la columna) | Aceptado: la aplicación valida contra `OrdenTrabajo::ESTADOS`; quitarlos del enum es una migración de esquema aparte si se quiere |
| 22 | Bordes de inputs en gris 200 | Pedido por el diseño; contrastan 1.4:1 con el blanco (WCAG 1.4.11 pide 3:1 para el borde de un control) | Aceptado: el campo se identifica por su etiqueta, el hover oscurece el borde a gris 400 y el foco lleva anillo amarillo con contorno azul |
| 20 | APP_KEY real en `laravel.log` | `RegistroErroresTest` lanza a propósito una excepción con la APP_KEY para comprobar que `registros_error` la redacta; el log de Laravel (canal por defecto) sí la escribe en claro, porque los tests usan la APP_KEY del `.env` | **Abierto**: dar a `phpunit.xml`/`phpunit.mysql.xml` una APP_KEY propia de pruebas o un canal de log aparte. El archivo está en `.gitignore`, pero conviene vaciarlo |

---

## 16. Glosario

| Término | Significado |
|---|---|
| OT | Orden de trabajo (orden de servicio) |
| Asesor ("quién recibe") | Empleado (cargo Administrador o Superadmin) que recibe el vehículo y figura en la OT (`asesor_id`). Ya no es un cargo ni un rol |
| Convenio / empresa colaboradora | Empresa con acuerdo de descuento para sus clientes |
| Sede | Local físico del taller |
| Kardex | Historial de movimientos de inventario |
| SRI | Servicio de Rentas Internas (facturación electrónica en Ecuador) |
| Cédula / RUC | Identificación de persona (10 dígitos) / contribuyente (13 dígitos, termina en 001) |
| Registro rápido | Alta de vehículo con los mínimos datos (VIN oculto) |
| Soft delete | Marcar como eliminado (`deleted_at`) sin borrar la fila; se puede restaurar |
| Marco persistente | Cabecera + menú del panel que no se re-renderiza al navegar (`@persist`) |
