{{-- Etiqueta imprimible. Con ?embebida=1 se muestra dentro del modal (<x-modal-etiqueta>): sin botones ni fondo gris. --}}
@php
    $embebida = request()->boolean('embebida');
    $c = config('taller.colores'); // página imprimible sin Vite: mismos colores corporativos que los PDF
    $logo = $empresa?->logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etiqueta QR · {{ $vehiculo->placa_formateada }}</title>
    <style>
        :root { --c-border: {{ $c['gris_200'] }}; --c-text: {{ $c['grafito'] }}; --c-muted: {{ $c['gris_700'] }}; --c-accent: {{ $c['azul'] }}; --c-acento: {{ $c['amarillo'] }}; --c-fondo: {{ $c['gris_50'] }}; --c-blanco: {{ $c['blanco'] }}; }
        body { font-family: system-ui, 'Segoe UI', Arial, sans-serif; color: var(--c-text); background: var(--c-fondo); margin: 0; padding: 24px; }
        body.embebida { background: var(--c-blanco); padding: 12px; }
        .barra { max-width: 420px; margin: 0 auto 12px; display: flex; gap: 8px; justify-content: flex-end; }
        .btn { border: 1px solid var(--c-border); background: var(--c-blanco); color: var(--c-accent); padding: 7px 14px; font-size: 13px; border-radius: 6px; cursor: pointer; }
        .btn-primary { background: var(--c-accent); border-color: var(--c-accent); color: var(--c-blanco); }
        .etiqueta { width: 90mm; max-width: 100%; margin: 0 auto; background: var(--c-blanco); border: 1px solid var(--c-accent); border-top: 3mm solid var(--c-accent); padding: 5mm; box-sizing: border-box; }
        .taller { font-weight: 700; font-size: 12px; text-align: center; color: var(--c-accent); border-bottom: 1px solid var(--c-border); padding-bottom: 2mm; }
        .taller img { display: block; height: 8mm; margin: 0 auto 1mm; }
        .cuerpo { display: flex; gap: 4mm; align-items: center; margin-top: 3mm; }
        .qr svg { width: 34mm; height: 34mm; display: block; }
        .placa { font-family: Consolas, monospace; font-size: 20px; font-weight: 700; letter-spacing: .05em; color: var(--c-accent); }
        .dato { font-size: 11px; margin-top: 1mm; }
        .muted { color: var(--c-muted); }
        .pie { font-size: 9.5px; text-align: center; margin-top: 3mm; border-top: 1px solid var(--c-border); padding-top: 2mm; }
        @media print { body, body.embebida { background: var(--c-blanco); padding: 0; } .barra { display: none; } .etiqueta { margin: 0; } }
    </style>
</head>
<body @class(['embebida' => $embebida])>
    @unless ($embebida)
        <div class="barra">
            <button class="btn" onclick="window.close()">Cerrar</button>
            <button class="btn btn-primary" onclick="window.print()">Imprimir etiqueta</button>
        </div>
    @endunless

    <div class="etiqueta">
        <div class="taller">@if ($logo)<img src="{{ $logo }}" alt="">@endif{{ $empresa?->razon_social }}</div>
        <div class="cuerpo">
            <div class="qr">{!! $qr !!}</div>
            <div>
                <div class="placa">{{ $vehiculo->placa_formateada }}</div>
                <div class="dato">{{ $vehiculo->descripcion }}</div>
                @if ($ultimaOrden)
                    <div class="dato"><span class="muted">Último servicio:</span><br>{{ $ultimaOrden->fecha_ingreso->format('d/m/Y') }} · {{ number_format($ultimaOrden->kilometraje_ingreso, 0, ',', '.') }} km</div>
                    @if ($ultimaOrden->proximo_kilometraje)
                        <div class="dato"><strong>Próximo: {{ number_format($ultimaOrden->proximo_kilometraje, 0, ',', '.') }} km</strong></div>
                    @endif
                @endif
            </div>
        </div>
        <div class="pie">Escanee para ver su historial y agendar cita<br>Tel. {{ $empresa?->telefono }}</div>
    </div>
</body>
</html>
