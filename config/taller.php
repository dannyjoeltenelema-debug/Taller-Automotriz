<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;

/*
|--------------------------------------------------------------------------
| Parámetros operativos del taller
|--------------------------------------------------------------------------
| Valores que antes estaban quemados en el código. Todos tienen un default
| igual al comportamiento original; se pueden ajustar por .env sin tocar código.
| El IVA vigente NO vive aquí: se toma de empresa.iva_porcentaje (Datos del
| taller); este archivo solo define el respaldo si aún no existe esa fila.
*/

return [

    'iva_por_defecto' => (float) env('TALLER_IVA_POR_DEFECTO', 15),

    // "km + intervalo" con el que se sugiere el próximo mantenimiento, si el vehículo no tiene uno propio.
    'intervalo_mantenimiento_km' => (int) env('TALLER_INTERVALO_KM', 5000),

    // Servicios "Destacado": los N más usados (OT distintas) en los últimos D días. Calculado, no se marca a mano.
    'servicios_destacados_cantidad' => (int) env('TALLER_SERVICIOS_DESTACADOS', 3),
    'servicios_destacados_dias' => (int) env('TALLER_SERVICIOS_DESTACADOS_DIAS', 90),

    'vehiculos' => [
        // Año admitido: desde anio_min hasta el actual + anio_extra.
        'anio_min' => 1950,
        'anio_extra' => 1,
        'modelo_max' => 80,
    ],

    // Logo del taller (Datos del taller): disco público (se ve en el portal), PNG re-codificados con GD.
    'logo' => [
        'disco' => 'public',
        'max_kb' => 2048,
        'alto_barra' => 64,        // logo de la barra (se muestra a 28–32 px: 2× para pantallas densas)
        'ancho_max' => 512,
        'favicon' => 32,
        'apple' => 180,
        'entrada_max_px' => 4000,  // defensa: lado máximo que se acepta abrir con GD
    ],

    // Colores corporativos para lo que no lee variables CSS (PDF de dompdf, etiqueta imprimible, theme-color del
    // portal). Deben ser los mismos del @theme de resources/css/app.css: lo verifica tests/Unit/ColoresCorporativosTest.
    'colores' => [
        'azul' => '#0B2D5B',
        'azul_100' => '#E3EAF4',
        'amarillo' => '#F4B400',
        'grafito' => '#17191D',
        'gris_700' => '#4B5259',
        'gris_200' => '#D9DDE1',
        'gris_50' => '#F6F7F8',
        'blanco' => '#FFFFFF',
        'peligro' => '#B91C1C',
        'advertencia' => '#B45309',
    ],

    // Fotos de vehículos (disco privado; se recodifican a WebP en el servidor).
    'fotos_max_por_vehiculo' => (int) env('TALLER_FOTOS_MAX', 8),
    'fotos' => [
        'disco' => 'local',
        'max_kb' => (int) env('TALLER_FOTOS_MAX_KB', 5120),   // por archivo, ya comprimido en el navegador
        'lado_max_px' => 1600,
        'miniatura_px' => 400,
        'calidad' => 80,                                      // WebP
        'entrada_max_px' => 8000,                             // defensa: lado máximo que se acepta abrir con GD…
        'entrada_max_mpx' => 25,                              // …y megapíxeles (memoria)
    ],

    'citas' => [
        // Franjas desde la apertura hasta el cierre: 8 → 14 con franjas de 60 min = 08:00–09:00 … 13:00–14:00.
        'hora_apertura' => (int) env('TALLER_CITAS_HORA_APERTURA', 8),
        'hora_cierre' => (int) env('TALLER_CITAS_HORA_CIERRE', 14),
        'duracion_franja_min' => (int) env('TALLER_CITAS_FRANJA_MIN', 60),
        // Hasta cuántos días adelante se puede agendar (panel y portal).
        'dias_anticipacion_max' => (int) env('TALLER_CITAS_DIAS_MAX', 60),
        // Días de la semana con agenda, ISO-8601 (1 = lunes … 6 = sábado, 7 = domingo).
        'dias_permitidos' => array_map('intval', explode(',', env('TALLER_CITAS_DIAS', '6,7'))),
        // Vehículos por franja y sede. Ocupan cupo las citas en estos estados (canceladas y atendidas no).
        'capacidad_por_franja' => (int) env('TALLER_CITAS_CAPACIDAD', 2),
        'estados_que_ocupan' => ['pendiente', 'confirmada'],
    ],

    'portal' => [
        // Throttle de las rutas públicas (peticiones por minuto e IP).
        'throttle_por_minuto' => (int) env('TALLER_PORTAL_THROTTLE', 30),
        // Consultas por placa/cédula (acción Livewire) por IP.
        'consultas_max' => (int) env('TALLER_PORTAL_CONSULTAS_MAX', 15),
        'consultas_ventana_seg' => (int) env('TALLER_PORTAL_CONSULTAS_VENTANA', 60),
        // Solicitudes de cita por IP.
        'citas_max' => (int) env('TALLER_PORTAL_CITAS_MAX', 3),
        'citas_ventana_seg' => (int) env('TALLER_PORTAL_CITAS_VENTANA', 600),
        // Mantenimientos que la línea de tiempo muestra antes de "Ver más".
        'historial_visible' => (int) env('TALLER_PORTAL_HISTORIAL_VISIBLE', 5),
    ],

    // Tamaño de página de cada listado del panel.
    // Detalle de un cliente (Clientes > Ver): cuántas de sus últimas OT se muestran.
    'clientes' => [
        'ultimas_ordenes' => 10,
    ],

    // Empresas colaboradoras > Agregar clientes: resultados del buscador y clientes listados en el modal.
    'convenios' => [
        'buscador_max' => 10,
        'clientes_modal_max' => 100,
    ],

    'paginacion' => [
        'ordenes' => 20,
        'clientes' => 20,
        'citas' => 25,
        'vehiculos' => 25,
        'empleados' => 50,
        'convenios' => 50,
        'auditoria' => 50,
        'usuarios' => 25,
        'logs' => 100,
        'errores' => 25,
    ],

    // Código de OT: {prefijo}-{año}-{número con relleno}. Ej.: OT-2026-0001.
    // Cambiar el prefijo o el relleno solo afecta a las OT nuevas.
    'codigo_ot' => [
        'prefijo' => env('TALLER_OT_PREFIJO', 'OT'),
        'relleno' => (int) env('TALLER_OT_RELLENO', 4),
    ],

    'ordenes' => [
        // Cargos de empleado que pueden asignarse como técnico de una OT.
        'cargos_tecnico' => ['tecnico'],
        // Cargos que pueden registrarse como asesor ("quién recibe") de una OT (selector para usuarios sin empleado).
        'cargos_asesor' => ['admin', 'superadmin'],

        // Transiciones de estado permitidas. 'entregado' es final: solo el superadmin puede reabrirlo (queda auditado).
        'transiciones' => [
            'recibido' => ['en_proceso'],
            'en_proceso' => ['entregado', 'recibido'],
            'entregado' => [],
        ],
        // A qué estado vuelve una OT final cuando el superadmin la reabre.
        'reabrir_a' => 'en_proceso',

        // Presupuesto de la OT: tope de líneas por orden.
        'items_max' => 100,

        // Checklist de recepción de la OT (JSON en ordenes_trabajo.checklist). Los ítems que agregan los usuarios se
        // guardan en el catálogo checklist_items.
        'checklist' => [
            'nombre_max' => 100,   // igual que checklist_items.nombre
            'items_max' => 60,     // tope total por OT, defensa ante payloads inflados
        ],
    ],

    'auditoria' => [
        // Tope de filas al exportar a PDF (dompdf arma el documento en memoria).
        'max_filas_pdf' => (int) env('TALLER_AUDITORIA_MAX_PDF', 1000),
    ],

    // Registro de errores (Sistema > Registro de errores). Ver App\Support\RegistroErrores.
    'errores' => [
        'activo' => (bool) env('TALLER_ERRORES_ACTIVO', true),
        // Conexión donde se escribe (null = la de por defecto). Permite separarlo de la BD del negocio.
        'conexion' => env('TALLER_ERRORES_CONEXION'),
        'mensaje_max' => 1000,
        'traza_max_bytes' => (int) env('TALLER_ERRORES_TRAZA_MAX', 20000),
        // Purga (php artisan errores:purgar, programado a diario): resueltos con más de N días y
        // cualquiera sin repetirse en más de M días.
        'dias_resueltos' => (int) env('TALLER_ERRORES_DIAS_RESUELTOS', 30),
        'dias_retencion' => (int) env('TALLER_ERRORES_DIAS_RETENCION', 90),
        'max_filas_pdf' => (int) env('TALLER_ERRORES_MAX_PDF', 500),
        // Contador del menú (no resueltos de las últimas N horas), en caché este tiempo.
        'contador_horas' => 24,
        'contador_ttl_seg' => 60,
        // En local se puede volver al modal de detalle de Livewire en vez del toast (por defecto: toast).
        'modal_livewire_en_local' => (bool) env('TALLER_ERRORES_MODAL_LOCAL', false),
        // Excepciones que no son errores del sistema: no se registran.
        'ignorar' => [
            ValidationException::class,
            AuthenticationException::class,
            ThrottleRequestsException::class,
            HttpResponseException::class,
        ],
        // Toda clave que contenga una de estas palabras se guarda como [oculto] (URL, mensaje).
        'claves_sensibles' => ['password', 'passwd', 'pwd', 'token', 'secret', 'key', 'authorization', 'cookie', 'signature', 'credential'],
    ],

    'cache' => [
        // Red de seguridad: los catálogos se invalidan al guardar/eliminar, pero
        // además expiran tras este tiempo (cubre updates masivos sin eventos).
        'ttl_seg' => (int) env('TALLER_CACHE_TTL', 86400),
    ],

];
