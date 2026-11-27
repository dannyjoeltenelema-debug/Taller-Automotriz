<?php

// Administración › Sedes (App\Livewire\Sedes\Listado, App\Services\GestorSedes).
return [
    'titulo' => 'Sedes',
    'subtitulo' => 'Locales del taller. Siempre hay una sede principal: es la que se usa por defecto y la que aparece en el portal.',
    'nueva' => 'Nueva sede',
    'editar' => 'Editar sede',
    'columnas' => ['nombre' => 'Nombre', 'direccion' => 'Dirección', 'telefono' => 'Teléfono', 'principal' => 'Principal', 'empleados' => 'Empleados', 'acciones' => 'Acciones'],
    'campos' => [
        'nombre' => 'Nombre',
        'direccion' => 'Dirección',
        'telefono' => 'Teléfono',
        'telefono_ayuda' => 'Opcional, solo dígitos.',
        'principal' => 'Sede principal',
        'principal_ayuda' => 'Al marcarla, la sede principal actual deja de serlo.',
        'principal_fija' => 'Es la sede principal. Para cambiarla, marque otra como principal.',
    ],
    'principal' => 'Principal',
    'acciones' => [
        'editar' => 'Editar',
        'marcar_principal' => 'Marcar como principal',
        'eliminar' => 'Eliminar',
    ],
    'confirmar_eliminar' => '¿Eliminar la sede «:nombre»? No se puede deshacer.',
    'eliminar_titulo' => 'Eliminar sede',
    'guardada' => 'Sede guardada.',
    'principal_cambiada' => ':nombre es ahora la sede principal.',
    'eliminada' => 'Sede eliminada.',
    'errores' => [
        'desmarcar_principal' => 'Siempre debe haber una sede principal: marque otra como principal en lugar de desmarcar esta.',
        'eliminar_principal' => 'La sede principal no se puede eliminar. Marque otra como principal primero.',
        'con_registros' => 'No se puede eliminar «:nombre»: tiene :detalle.',
        'nombre_repetido' => 'Ya existe una sede con ese nombre.',
    ],
    'registros' => [
        'empleados' => '{1} 1 empleado|[2,*] :n empleados',
        'ordenes' => '{1} 1 orden de trabajo|[2,*] :n órdenes de trabajo',
        'citas' => '{1} 1 cita|[2,*] :n citas',
        'inventarios' => '{1} 1 registro de stock|[2,*] :n registros de stock',
        'movimientos' => '{1} 1 movimiento de inventario|[2,*] :n movimientos de inventario',
        'facturas' => '{1} 1 factura|[2,*] :n facturas',
    ],
    'atributos' => ['form.nombre' => 'nombre', 'form.direccion' => 'dirección', 'form.telefono' => 'teléfono'],
];
