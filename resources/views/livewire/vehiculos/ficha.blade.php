@php($v = $vehiculo)
<div>
    <div class="pagina-cab">
        <div>
            <div class="page-sub"><a href="{{ route('vehiculos.index') }}" wire:navigate class="link">Vehículos</a> /</div>
            <h1 class="page-title placa-con-icono"><x-icono-vehiculo :tamano="28" :lazy="false" /><span><span class="placa">{{ $v->placa_formateada }}</span> · {{ $v->marca_modelo }} {{ $v->anio }}</span></h1>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('vehiculos.edit', $v) }}" wire:navigate class="btn">Editar ficha</a>
            <x-boton-etiqueta :vehiculo="$v" />
            <x-boton variante="acento" icono="mas" :href="route('ordenes.create', ['vehiculo' => $v->id])">Nueva OT</x-boton>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-3 mb-3">
        <section class="panel">
            <div class="panel-head">Datos del vehículo</div>
            <table class="tbl">
                <tr><td class="muted w-44">Placa</td><td><span class="placa-con-icono"><x-icono-vehiculo :tamano="20" /><span class="placa">{{ $v->placa_formateada }}</span></span></td></tr>
                <tr><td class="muted">Marca / Modelo</td><td>{{ $v->marca_modelo }}</td></tr>
                <tr><td class="muted">Año</td><td>{{ $v->anio }}</td></tr>
                <tr><td class="muted">Color</td><td>{{ $v->color }}</td></tr>
                <tr><td class="muted">Combustible</td><td>{{ $v->tipo_combustible->etiqueta() }}</td></tr>
                @if ($v->vin)<tr><td class="muted">VIN / Chasis</td><td>{{ $v->vin }}</td></tr>@endif
                @if ($v->numero_motor)<tr><td class="muted">N.º motor</td><td>{{ $v->numero_motor }}</td></tr>@endif
            </table>
        </section>
        <section class="panel">
            <div class="panel-head">Mantenimiento y propietario</div>
            <table class="tbl">
                <tr><td class="muted w-44">Km actual</td><td class="font-semibold">{{ $v->kilometraje_actual ? number_format($v->kilometraje_actual, 0, ',', '.').' km' : '—' }}</td></tr>
                <tr><td class="muted">Próximo mantenimiento</td><td class="font-semibold">{{ $proximoKm ? number_format($proximoKm, 0, ',', '.').' km' : '—' }}</td></tr>
                <tr><td class="muted">Intervalo</td><td>{{ number_format($v->intervaloKm(), 0, ',', '.') }} km</td></tr>
                <tr><td class="muted">Propietario</td><td>@can('clientes.ver')<a href="{{ route('clientes.index', ['ver' => $v->cliente_id]) }}" wire:navigate class="link">{{ $v->cliente->nombres }}</a>@else{{ $v->cliente->nombres }}@endcan</td></tr>
                <tr><td class="muted">Cédula / RUC</td><td>{{ $v->cliente->numero_documento }}</td></tr>
                <tr><td class="muted">Teléfono</td><td>{{ $v->cliente->telefono }}</td></tr>
                <tr><td class="muted">{{ __('convenios.etiqueta') }}</td><td>{{ $v->cliente->empresaColaboradora?->nombre ?? 'No aplica' }}</td></tr>
                <tr><td class="muted">Enlace público (QR)</td><td><a class="link text-[12px] break-all" target="_blank" href="{{ route('publico.vehiculo', $v->qr_token) }}">{{ route('publico.vehiculo', $v->qr_token) }}</a></td></tr>
            </table>
        </section>
    </div>

    <section class="panel mb-3">
        <div class="panel-head">{{ __('vehiculos.fotos.titulo') }}</div>
        <div class="panel-body"><x-galeria-fotos :vehiculo="$v" :fotos="$fotos" /></div>
    </section>

    @if ($activas->isNotEmpty())
        <section class="panel mb-3">
            <div class="panel-head">Órdenes en curso</div>
            <table class="tbl">
                @foreach ($activas as $o)
                    <tr wire:key="act-{{ $o->id }}"><td><a href="{{ route('ordenes.edit', $o) }}" wire:navigate class="link font-semibold">{{ $o->codigo }}</a></td><td>{{ $o->fecha_ingreso->format('d/m/Y') }}</td><td><x-estado :estado="$o->estado" /></td><td class="num">{{ \App\Support\Dinero::mostrar($o->total) }}</td></tr>
                @endforeach
            </table>
        </section>
    @endif

    <section class="panel">
        <div class="panel-head">Historial de mantenimientos (OT entregadas)</div>
        <div class="tbl-wrap">
            <table class="tbl">
                <thead><tr><th>OT</th><th>Fecha</th><th class="num">Km</th><th>Servicios</th><th>Técnico</th><th class="num">Total</th></tr></thead>
                <tbody>
                @forelse ($historial as $o)
                    <tr wire:key="hist-{{ $o->id }}">
                        <td><a href="{{ route('ordenes.edit', $o) }}" wire:navigate class="link">{{ $o->codigo }}</a></td>
                        <td>{{ $o->fecha_ingreso->format('d/m/Y') }}</td>
                        <td class="num">{{ number_format($o->kilometraje_ingreso, 0, ',', '.') }}</td>
                        <td>{{ $o->items->pluck('descripcion')->join(', ') }}</td>
                        <td>{{ $o->tecnico?->nombre_completo ?? '—' }}</td>
                        <td class="num">{{ \App\Support\Dinero::mostrar($o->total) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted text-center py-4">Sin mantenimientos entregados.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
