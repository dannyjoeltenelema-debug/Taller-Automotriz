@props(['cols', 'texto' => null])
<tr class="fila-vacia"><td colspan="{{ $cols }}">{{ $texto ?? __('panel.sin_registros') }}</td></tr>
