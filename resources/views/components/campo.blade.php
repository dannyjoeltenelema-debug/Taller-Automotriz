{{--
 | Campo de formulario: label asociado a su control + mensaje de error. Si no se indica "for", se usa el id del primer
 | control del slot (o se le pone uno), para que el clic en la etiqueta y los lectores de pantalla funcionen.
--}}
@props(['label', 'for' => null, 'req' => false, 'error' => null])
@php
    $contenido = $slot->toHtml();
    if (! $for && preg_match('/<(?:input|select|textarea)\b/', $contenido, $m, PREG_OFFSET_CAPTURE)) {
        $etiqueta = substr($contenido, $m[0][1], strcspn($contenido, '>', $m[0][1]));
        if (preg_match('/\sid="([^"]+)"/', $etiqueta, $id)) {
            $for = $id[1];
        } else {
            $for = 'campo-'.Illuminate\Support\Str::slug(str_replace(['.', '_'], '-', $error ?? $label));
            $contenido = substr_replace($contenido, $m[0][0].' id="'.$for.'"', $m[0][1], strlen($m[0][0]));
        }
    }
@endphp
<div {{ $attributes->merge(['class' => 'campo']) }}>
    <label class="lbl" @if($for) for="{{ $for }}" @endif title="{{ $label }}">{{ $label }} @if($req)<span class="req">*</span>@endif</label>
    {!! $contenido !!}
    @if ($error)
        @error($error) <div class="err">{{ $message }}</div> @enderror
    @endif
</div>
