@php
    use App\Models\OrdenTrabajo;
    use App\Models\OtItem;
    use App\Support\Dinero;
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $c = config('taller.colores'); // dompdf no lee variables CSS: los colores corporativos vienen de config
    $logo = $empresa?->logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $orden->codigo }}</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: {{ $c['grafito'] }}; }
        table { width: 100%; border-collapse: collapse; }
        .enc td { vertical-align: middle; }
        .franja td { height: 4px; padding: 0; background: {{ $c['azul'] }}; }
        .franja .a { background: {{ $c['amarillo'] }}; }
        .taller { font-size: 14px; font-weight: bold; color: {{ $c['azul'] }}; }
        .muted { color: {{ $c['gris_700'] }}; }
        .codigo { border: 1px solid {{ $c['azul'] }}; color: {{ $c['azul'] }}; padding: 6px 10px; text-align: center; }
        .codigo b { font-size: 14px; display: block; }
        h3 { font-size: 10px; background: {{ $c['azul'] }}; color: {{ $c['blanco'] }}; padding: 4px 6px; margin: 10px 0 0; text-transform: uppercase; }
        .box td { border: 1px solid {{ $c['gris_200'] }}; padding: 3px 6px; }
        .box .k { background: {{ $c['gris_50'] }}; width: 18%; font-weight: bold; }
        .items th { background: {{ $c['azul_100'] }}; color: {{ $c['azul'] }}; border: 1px solid {{ $c['gris_200'] }}; padding: 3px 6px; text-align: left; }
        .items td { border: 1px solid {{ $c['gris_200'] }}; padding: 3px 6px; }
        .r { text-align: right; }
        .tot td { padding: 2px 6px; }
        .tot .g td { border-top: 2px solid {{ $c['azul'] }}; color: {{ $c['azul'] }}; font-weight: bold; font-size: 11px; }
        .firmas td { width: 50%; padding-top: 34px; text-align: center; }
        .firmas span { border-top: 1px solid {{ $c['grafito'] }}; padding: 2px 30px; }
    </style>
</head>
<body>
<table class="franja"><tr><td style="width:85%"></td><td class="a"></td></tr></table>
<table class="enc" style="margin-top:6px">
    <tr>
        <td style="width:62%">
            @if ($logo)<img src="{{ $logo }}" height="32" alt="" style="margin-bottom:3px"><br>@endif
            <div class="taller">{{ $empresa?->razon_social }}</div>
            <div class="muted">RUC {{ $empresa?->ruc }} · {{ $orden->sede->nombre }}<br>{{ $orden->sede->direccion }} · Tel. {{ $orden->sede->telefono ?? $empresa?->telefono }}</div>
        </td>
        <td style="width:24%">
            <div class="codigo">ORDEN DE TRABAJO<b>{{ $orden->codigo }}</b>{{ OrdenTrabajo::ESTADOS[$orden->estado] }}</div>
        </td>
        <td style="width:14%; text-align:right">
            <img src="data:image/svg+xml;base64,{{ $qr }}" width="70" height="70" alt="QR">
        </td>
    </tr>
</table>

<h3>Cliente y vehículo</h3>
<table class="box">
    <tr><td class="k">Cliente</td><td>{{ $orden->cliente->nombres }}</td><td class="k">Cédula/RUC</td><td>{{ $orden->cliente->numero_documento }}</td></tr>
    <tr><td class="k">Teléfono</td><td>{{ $orden->cliente->telefono }}</td><td class="k">Empresa colab.</td><td>{{ $orden->cliente->empresaColaboradora?->nombre ?? 'No aplica' }}</td></tr>
    <tr><td class="k">Placa</td><td><b>{{ $orden->vehiculo->placa_formateada }}</b></td><td class="k">Vehículo</td><td>{{ $orden->vehiculo->descripcion }} · {{ $orden->vehiculo->color }}</td></tr>
    <tr><td class="k">Ingreso</td><td>{{ $orden->fecha_ingreso->format('d/m/Y H:i') }}</td><td class="k">Entrega</td><td>{{ $orden->fecha_entrega?->format('d/m/Y H:i') ?? '—' }}</td></tr>
    <tr><td class="k">Km ingreso</td><td>{{ number_format($orden->kilometraje_ingreso, 0, ',', '.') }}</td><td class="k">Próximo km</td><td>{{ $orden->proximo_kilometraje ? number_format($orden->proximo_kilometraje, 0, ',', '.') : '—' }}</td></tr>
    <tr><td class="k">Recibe / Técnico</td><td colspan="3">{{ $orden->asesor->nombre_completo }} / {{ $orden->tecnico?->nombre_completo ?? '—' }}@if ($orden->nivel_combustible) · Combustible al ingreso: {{ OrdenTrabajo::NIVELES_COMBUSTIBLE[$orden->nivel_combustible] ?? '—' }}@endif</td></tr>
</table>

<h3>Recepción</h3>
<table class="box">
    <tr><td class="k">Observaciones</td><td colspan="3">{!! nl2br(e($orden->observaciones_recepcion ?: '—')) !!}</td></tr>
    @if ($orden->checklist)
        <tr><td class="k">Checklist</td><td colspan="3">
            @foreach ($orden->checklist as $c)
                {{ ($c['ok'] ?? false) ? '[✓]' : '[✗]' }} {{ $c['nombre'] }}@if(! empty($c['nota'])) ({{ $c['nota'] }})@endif{{ $loop->last ? '' : ' · ' }}
            @endforeach
        </td></tr>
    @endif
    @if ($orden->diagnostico)<tr><td class="k">Diagnóstico</td><td colspan="3">{{ $orden->diagnostico }}</td></tr>@endif
</table>

<h3>Detalle</h3>
<table class="items">
    <thead><tr><th style="width:52%">Descripción</th><th>Tipo</th><th class="r">Cant.</th><th class="r">P. unit.</th><th class="r">Subtotal</th></tr></thead>
    <tbody>
    @forelse ($orden->items as $it)
        <tr><td>{{ $it->descripcion }}</td><td>{{ OtItem::TIPOS[$it->tipo] }}</td><td class="r">{{ $it->cantidad }}</td><td class="r">{{ Dinero::r($it->precio_unitario) }}</td><td class="r">{{ Dinero::r($it->subtotal) }}</td></tr>
    @empty
        <tr><td colspan="5" class="muted">Sin ítems.</td></tr>
    @endforelse
    </tbody>
</table>

<table style="margin-top:6px">
    <tr>
        <td style="width:60%; vertical-align:top" class="muted">
            Cobro: <b>{{ $orden->estado_cobro === 'pagado' ? 'Pagado' : 'Pendiente' }}</b>
            @if ($orden->forma_cobro) ({{ OrdenTrabajo::etiquetaFormaCobro($orden->forma_cobro) }}) @endif
            <br>Valores en dólares de los Estados Unidos (USD). Este documento no es una factura.
        </td>
        <td style="width:40%">
            <table class="tot">
                <tr><td>Subtotal</td><td class="r">{{ Dinero::mostrar($orden->subtotal) }}</td></tr>
                @if ($orden->etiquetaDescuento())
                    <tr><td>{{ $orden->etiquetaDescuento() }}@if ($orden->cliente->empresaColaboradora) ({{ $orden->cliente->empresaColaboradora->nombre }})@endif</td><td class="r">{{ $orden->descuento > 0 ? '− ' : '' }}{{ Dinero::mostrar($orden->descuento) }}</td></tr>
                @endif
                @if ($orden->incluye_iva ?? true)
                    <tr><td>IVA {{ $pct($orden->iva_porcentaje ?? $empresa?->iva_porcentaje ?? config('taller.iva_por_defecto')) }}%</td><td class="r">{{ Dinero::mostrar($orden->iva) }}</td></tr>
                @else
                    <tr><td>{{ __('ordenes.resumen.sin_iva') }}</td><td class="r">{{ Dinero::mostrar(0) }}</td></tr>
                @endif
                <tr class="g"><td>TOTAL</td><td class="r">{{ Dinero::mostrar($orden->total) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table class="firmas">
    <tr><td><span>Firma del cliente</span></td><td><span>Recibido por (asesor)</span></td></tr>
</table>
</body>
</html>
