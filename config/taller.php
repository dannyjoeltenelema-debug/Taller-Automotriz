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

    'mantenimiento' => [
        // Intervalo por defecto de un vehículo nuevo y respaldo del "km + intervalo"
        // con el que se sugiere el próximo kilometraje en la OT.
        'intervalo_km' => (int) env('TALLER_INTERVALO_KM', 5000),
    ],

    'citas' => [
        // Franjas desde la apertura hasta el cierre: 8 → 14 con franjas de 60 min = 08:00–09:00 … 13:00–14:00.
        'hora_apertura' => (int) env('TALLER_CITAS_HORA_APERTURA', 8),
        'hora_cierre' => (int) env('TALLER_CITAS_HORA_CIERRE', 14),
        'duracion_franja_min' => (int) env('TALLER_CITAS_FRANJA_MIN', 60),
        // Hasta cuántos días adelante se puede pedir cita desde el portal.
        'dias_anticipacion_max' => (int) env('TALLER_CITAS_DIAS_MAX', 60),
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
    ],

    // Tamaño de página de cada listado del panel.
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
        'cargos_tecnico' => ['tecnico', 'mecanico'],
        // Cargos que pueden registrarse como asesor de una OT (selector para usuarios sin empleado vinculado).
        'cargos_asesor' => ['asesor', 'admin'],

        // Transiciones de estado permitidas. 'entregado' y 'cancelado' son finales:
        // solo el superadmin puede reabrirlos (queda auditado).
        'transiciones' => [
            'recibido' => ['en_proceso', 'cancelado'],
            'en_proceso' => ['listo_entrega', 'recibido', 'cancelado'],
            'listo_entrega' => ['entregado', 'en_proceso'],
            'entregado' => [],
            'cancelado' => [],
        ],
        // A qué estado vuelve una OT final cuando el superadmin la reabre.
        'reabrir_a' => 'en_proceso',

        // Presupuesto de la OT: tope de líneas por orden y desde cuántos servicios se muestra el filtro de chips.
        'items_max' => 100,
        'filtro_servicios_desde' => 10,

        // Checklist de recepción de la OT (JSON en ordenes_trabajo.checklist). Los ítems propios de una
        // orden (manual = true) se guardan solo en esa OT, nunca en el catálogo checklist_items.
        'checklist' => [
            'manuales_max' => (int) env('TALLER_CHECKLIST_MANUALES_MAX', 10),
            'nombre_max' => 100,   // igual que checklist_items.nombre
            'items_max' => 60,     // tope total por OT (catálogo + propios), defensa ante payloads inflados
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
