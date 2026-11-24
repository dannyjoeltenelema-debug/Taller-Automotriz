<?php

namespace App\Support;

use App\Models\Cliente;
use App\Rules\CedulaRucEcuador;
use Illuminate\Validation\Rule;

/**
 * Datos de un cliente: normalización y validación en UN solo lugar. Los usan Clientes (alta y edición) y el registro
 * rápido de la OT. El filtro equivalente del navegador (x-filtro, resources/js/app.js) solo evita teclear lo que no va:
 * la garantía es esta clase.
 */
final class ReglasCliente
{
    public const CAMPOS = ['tipo_documento', 'numero_documento', 'nombres', 'telefono', 'email', 'direccion', 'empresa_colaboradora_id'];

    private const LETRAS = '/^[\p{Latin}\p{M}]+(?: [\p{Latin}\p{M}]+)*$/u';

    private const RAZON_SOCIAL = '/^[\p{Latin}\p{M}\d.&\- ]+$/u';

    /** Valores de un formulario vacío. */
    public static function vacio(): array
    {
        return ['tipo_documento' => 'cedula', 'numero_documento' => '', 'nombres' => '', 'telefono' => '', 'email' => '', 'direccion' => '', 'empresa_colaboradora_id' => ''];
    }

    /** Valores de un cliente existente para editarlo. */
    public static function desde(Cliente $c): array
    {
        return array_map(fn ($v) => (string) $v, $c->only(self::CAMPOS));
    }

    /** Lo que se valida y se guarda: espacios colapsados, documento y teléfono sin separadores, correo en minúsculas. */
    public static function normalizar(array $d): array
    {
        $d = array_intersect_key($d, array_flip(self::CAMPOS)) + self::vacio();
        $texto = fn (string $k) => NombreNormalizado::limpio(is_scalar($d[$k]) ? (string) $d[$k] : '');

        $documento = preg_replace('/[\s\-.]/', '', $texto('numero_documento'));

        return [
            'tipo_documento' => $texto('tipo_documento'),
            'numero_documento' => $d['tipo_documento'] === 'pasaporte' ? mb_strtoupper($documento) : $documento,
            'nombres' => $texto('nombres'),
            'telefono' => preg_replace('/[\s\-]/', '', $texto('telefono')),
            'email' => mb_strtolower(preg_replace('/\s/', '', $texto('email'))),
            'direccion' => $texto('direccion'),
            'empresa_colaboradora_id' => $texto('empresa_colaboradora_id'),
        ];
    }

    /** Valores para guardar: los opcionales vacíos quedan en null. */
    public static function paraGuardar(array $d): array
    {
        $d = self::normalizar($d);
        foreach (['email', 'direccion', 'empresa_colaboradora_id'] as $opcional) {
            $d[$opcional] = $d[$opcional] === '' ? null : $d[$opcional];
        }

        return $d;
    }

    /**
     * @param  array  $d  datos ya normalizados
     * @param  int|null  $ignorar  id del cliente que se edita
     * @param  string  $prefijo  prefijo de la propiedad de Livewire ("cliente." o "")
     */
    public static function reglas(array $d, ?int $ignorar = null, string $prefijo = ''): array
    {
        $tipo = $d['tipo_documento'] ?? '';

        $reglas = [
            'tipo_documento' => ['required', Rule::in(array_keys(Cliente::TIPOS_DOCUMENTO))],
            'numero_documento' => [
                'bail', 'required', 'string',
                ...match ($tipo) {
                    'cedula' => ['digits:10', new CedulaRucEcuador('cedula')],
                    'ruc' => ['digits:13', new CedulaRucEcuador('ruc')],
                    default => ['max:15', 'regex:/^[A-Z0-9]+$/'],
                },
                Rule::unique('clientes', 'numero_documento')->ignore($ignorar),
            ],
            'nombres' => ['bail', 'required', 'string', 'max:150', 'regex:'.($tipo === 'ruc' ? self::RAZON_SOCIAL : self::LETRAS)],
            'telefono' => ['bail', 'required', 'regex:/^09\d{8}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'empresa_colaboradora_id' => ['nullable', Rule::exists('empresas_colaboradoras', 'id')->whereNull('deleted_at')],
        ];

        return self::prefijar($reglas, $prefijo);
    }

    /** @return array<string, string> */
    public static function mensajes(array $d, string $prefijo = ''): array
    {
        $tipo = $d['tipo_documento'] ?? '';

        return self::prefijar([
            'numero_documento.digits' => __('clientes.errores.'.($tipo === 'ruc' ? 'ruc' : 'cedula')),
            'numero_documento.regex' => __('clientes.errores.pasaporte'),
            'numero_documento.max' => __('clientes.errores.pasaporte'),
            'numero_documento.unique' => __('clientes.errores.documento_repetido'),
            'nombres.regex' => __('clientes.errores.'.($tipo === 'ruc' ? 'razon_social' : 'nombres')),
            'telefono.regex' => __('clientes.errores.telefono'),
            'email.email' => __('clientes.errores.correo'),
            'empresa_colaboradora_id.exists' => __('clientes.errores.empresa'),
        ], $prefijo);
    }

    /** @return array<string, string> */
    public static function atributos(string $prefijo = ''): array
    {
        return self::prefijar(__('clientes.atributos'), $prefijo);
    }

    private static function prefijar(array $valores, string $prefijo): array
    {
        return $prefijo === '' ? $valores : collect($valores)->mapWithKeys(fn ($v, $k) => [$prefijo.$k => $v])->all();
    }
}
