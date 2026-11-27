{{--
 | Íconos SVG en línea, hechos a mano (sin librerías ni marcas): trazo de 1.8 sobre una grilla de 24.
 |   <x-icono nombre="ordenes" />  ·  <x-icono nombre="cerrar" :tamano="14" />
 | Decorativos por defecto (aria-hidden); el texto accesible va en el botón o enlace que los contiene.
--}}
@props(['nombre', 'tamano' => 18])
@php
    $trazos = [
        'ordenes' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 3.5h6v3H9zM9 11h6M9 15h4"/>',
        'citas' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M8 3v4M16 3v4"/>',
        'vehiculos' => '<path d="M4 15l1.5-4.6A2 2 0 0 1 7.4 9h9.2a2 2 0 0 1 1.9 1.4L20 15"/><path d="M3 15h18v3H3z"/><circle cx="7" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
        'clientes' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6M16 4.5a3.5 3.5 0 0 1 0 7M21 20c0-2.6-1.6-4.8-4-5.6"/>',
        'empresas' => '<path d="M4 21V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v16M15 9h4a1 1 0 0 1 1 1v11M3 21h18M8 8h3M8 12h3M8 16h3"/>',
        'empleados' => '<rect x="4" y="4" width="16" height="16" rx="2"/><circle cx="12" cy="10" r="3"/><path d="M7.5 18c.8-2 2.5-3 4.5-3s3.7 1 4.5 3"/>',
        'catalogos' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
        'taller' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'sedes' => '<path d="M12 21s-6-5.5-6-11a6 6 0 0 1 12 0c0 5.5-6 11-6 11z"/><circle cx="12" cy="10" r="2.2"/>',
        'inventario' => '<path d="M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8"/>',
        'auditoria' => '<path d="M12 3l7 3v5c0 4.5-3 8.2-7 10-4-1.8-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/>',
        'sesiones' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>',
        'eliminados' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        'estado' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'errores' => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17v.5"/>',
        'documento' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
        'documento-id' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.4 1.7-2 3-2s2.4.6 3 2M15 10h3M15 13h3"/>',
        'cerrar' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'buscar' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.5"/>',
        'alerta' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16v.5"/>',
        'salir' => '<path d="M15 4h4v16h-4M10 16l4-4-4-4M14 12H4"/>',
        'usuario' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-7 8-7s8 3 8 7"/>',
        'externo' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
        'historial' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'kilometraje' => '<path d="M4 17a8 8 0 1 1 16 0"/><path d="M12 17l4-5"/>',
        'editar' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'qr' => '<rect x="4" y="4" width="6" height="6"/><rect x="14" y="4" width="6" height="6"/><rect x="4" y="14" width="6" height="6"/><path d="M14 14h2v2h-2zM18 18h2v2h-2zM14 18h2M18 14h2"/>',
        'deshacer' => '<path d="M9 14L4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>',
        'estrella' => '<path d="M12 4l2.5 5 5.5.8-4 3.9.9 5.5L12 16.6l-4.9 2.6.9-5.5-4-3.9 5.5-.8z"/>',
        'flecha-izq' => '<path d="M15 6l-6 6 6 6"/>',
        'flecha-der' => '<path d="M9 6l6 6-6 6"/>',
        'flecha-abajo' => '<path d="M6 9l6 6 6-6"/>',
        'mas' => '<path d="M12 5v14M5 12h14"/>',
        'telefono' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/>',
        'herramienta' => '<path d="M14.5 4a4.5 4.5 0 0 0-4.2 6.1L4 16.4V20h3.6l6.3-6.3A4.5 4.5 0 1 0 14.5 4z"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'icono']) }} viewBox="0 0 24 24" width="{{ $tamano }}" height="{{ $tamano }}" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $trazos[$nombre] ?? '' !!}</svg>
