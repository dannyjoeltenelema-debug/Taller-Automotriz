@php
    use App\Models\RegistroError;
    $c = config('taller.colores'); // dompdf no lee variables CSS
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Registro de errores</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: {{ $c['grafito'] }}; }
        table { width: 100%; border-collapse: collapse; }
        .taller { font-size: 13px; font-weight: bold; color: {{ $c['azul'] }}; }
        .muted { color: {{ $c['gris_700'] }}; }
        h2 { font-size: 11px; color: {{ $c['azul'] }}; margin: 6px 0; }
        .items th { background: {{ $c['azul_100'] }}; color: {{ $c['azul'] }}; border: 1px solid {{ $c['gris_200'] }}; padding: 3px 5px; text-align: left; }
        .items td { border: 1px solid {{ $c['gris_200'] }}; padding: 3px 5px; vertical-align: top; }
        .cod { font-family: DejaVu Sans Mono, monospace; }
        .nivel-error, .nivel-critical { color: {{ $c['peligro'] }}; font-weight: bold; }
        .nivel-warning { color: {{ $c['advertencia'] }}; }
    </style>
</head>
<body>
    <div class="taller">{{ $empresa?->razon_social ?? config('app.name') }}</div>
    <h2>Registro de errores</h2>
    <div class="muted">
        Generado el {{ now()->format('d/m/Y H:i') }} por {{ auth()->user()->name }}.
        Filtros:
        @php
            $f = array_filter($filtros);
            $txt = ['estado: '.['abiertos' => 'sin resolver', 'resueltos' => 'resueltos', 'todos' => 'todos'][$filtros['estado']] ?? $filtros['estado']];
            if (! empty($f['tipo'])) $txt[] = 'tipo: '.(RegistroError::TIPOS[$f['tipo']] ?? $f['tipo']);
            if (! empty($f['nivel'])) $txt[] = 'nivel: '.(RegistroError::NIVELES[$f['nivel']] ?? $f['nivel']);
            if (! empty($f['usuario'])) $txt[] = 'usuario: '.($usuarios[$f['usuario']]->name ?? $f['usuario']);
            if (! empty($f['desde'])) $txt[] = 'desde '.$f['desde'];
            if (! empty($f['hasta'])) $txt[] = 'hasta '.$f['hasta'];
            if (! empty($f['buscar'])) $txt[] = 'búsqueda: "'.$f['buscar'].'"';
        @endphp
        {{ implode(' · ', $txt) }}.
        {{ $registros->count() }} registros{{ $registros->count() >= $tope ? ' (máximo '.$tope.'; acote los filtros para ver el resto)' : '' }}.
    </div>
    <br>
    <table class="items">
        <thead><tr><th style="width:8%">Código</th><th style="width:6%">Nivel</th><th style="width:7%">Tipo</th><th>Mensaje</th><th style="width:20%">Componente / ruta</th><th style="width:5%">Veces</th><th style="width:10%">Última vez</th><th style="width:11%">Usuario</th><th style="width:6%">Estado</th></tr></thead>
        <tbody>
        @foreach ($registros as $r)
            <tr>
                <td class="cod">{{ $r->codigo }}</td>
                <td class="nivel-{{ $r->nivel }}">{{ RegistroError::NIVELES[$r->nivel] ?? $r->nivel }}</td>
                <td>{{ RegistroError::TIPOS[$r->tipo] ?? $r->tipo }}</td>
                <td>{{ Str::limit($r->mensaje, 220) }}</td>
                <td>{{ $r->componente_livewire ? $r->componente_livewire.' → '.$r->accion_livewire : ($r->ruta_nombre ?? Str::limit((string) $r->url, 80)) }}</td>
                <td>{{ $r->ocurrencias }}</td>
                <td>{{ $r->ultima_vez?->format('d/m/Y H:i') }}</td>
                <td>{{ $r->user?->name ?? '—' }}</td>
                <td>{{ $r->resuelto_at ? 'Resuelto' : 'Abierto' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</body>
</html>
