@props(['cols', 'texto' => null, 'icono' => 'buscar'])
<tr class="fila-vacia"><td colspan="{{ $cols }}"><div class="vacio"><x-icono :nombre="$icono" :tamano="28" /><span>{{ $texto ?? __('panel.sin_registros') }}</span></div></td></tr>
