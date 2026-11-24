<?php

namespace App\Support;

use App\Enums\TipoCombustible;
use App\Models\Marca;
use App\Models\Vehiculo;
use App\Rules\PlacaEcuador;
use Illuminate\Validation\Rule;

/** Datos de un vehículo: normalización y validación en UN solo lugar (formulario de vehículo y registro rápido de la OT). */
final class ReglasVehiculo
{
    public const CAMPOS = ['placa', 'marca', 'modelo', 'anio', 'color', 'tipo_combustible'];

    public static function vacio(): array
    {
        return ['placa' => '', 'marca' => '', 'modelo' => '', 'anio' => '', 'color' => '', 'tipo_combustible' => TipoCombustible::Gasolina->value];
    }

    /** Requiere la marca cargada. */
    public static function desde(Vehiculo $v): array
    {
        return [
            'placa' => $v->placa_formateada,
            'marca' => $v->marca->nombre,
            'modelo' => $v->modelo,
            'anio' => (string) $v->anio,
            'color' => $v->color,
            'tipo_combustible' => $v->tipo_combustible->value,
        ];
    }

    public static function normalizar(array $d): array
    {
        $d = array_intersect_key($d, array_flip(self::CAMPOS)) + self::vacio();
        $texto = fn (string $k) => NombreNormalizado::limpio(is_scalar($d[$k]) ? (string) $d[$k] : '');

        return [
            'placa' => Placa::normalizar($texto('placa')),
            'marca' => $texto('marca'),
            'modelo' => $texto('modelo'),
            'anio' => $texto('anio'),
            'color' => $texto('color'),
            'tipo_combustible' => $texto('tipo_combustible'),
        ];
    }

    /** Columnas de `vehiculos`. Crea la marca si no existe (sin duplicar por mayúsculas). */
    public static function paraGuardar(array $d): array
    {
        $d = self::normalizar($d);

        return [
            'placa' => $d['placa'],
            'marca_id' => Marca::resolver($d['marca'])->id,
            'modelo' => $d['modelo'],
            'anio' => (int) $d['anio'],
            'color' => $d['color'],
            'tipo_combustible' => $d['tipo_combustible'],
        ];
    }

    public static function anioMaximo(): int
    {
        return (int) now()->format('Y') + (int) config('taller.vehiculos.anio_extra');
    }

    /** @param  int|null  $ignorar  id del vehículo que se edita */
    public static function reglas(?int $ignorar = null, string $prefijo = ''): array
    {
        return self::prefijar([
            'placa' => ['bail', 'required', new PlacaEcuador, Rule::unique('vehiculos', 'placa')->ignore($ignorar)],
            'marca' => ['bail', 'required', 'string', 'max:60', 'regex:/^[\p{L}\p{M}\d.&\- ]+$/u'],
            'modelo' => ['required', 'string', 'max:'.config('taller.vehiculos.modelo_max')],
            'anio' => ['bail', 'required', 'digits:4', 'integer', 'min:'.config('taller.vehiculos.anio_min'), 'max:'.self::anioMaximo()],
            'color' => ['bail', 'required', 'string', 'max:40', 'regex:/^[\p{Latin}\p{M}]+(?: [\p{Latin}\p{M}]+)*$/u'],
            'tipo_combustible' => ['required', Rule::enum(TipoCombustible::class)],
        ], $prefijo);
    }

    /** @return array<string, string> */
    public static function mensajes(string $prefijo = ''): array
    {
        $rango = ['min' => config('taller.vehiculos.anio_min'), 'max' => self::anioMaximo()];

        return self::prefijar([
            'placa.unique' => __('vehiculos.errores.placa_repetida'),
            'marca.regex' => __('vehiculos.errores.marca'),
            'color.regex' => __('vehiculos.errores.color'),
            'anio.digits' => __('vehiculos.errores.anio', $rango),
            'anio.min' => __('vehiculos.errores.anio', $rango),
            'anio.max' => __('vehiculos.errores.anio', $rango),
        ], $prefijo);
    }

    /** @return array<string, string> */
    public static function atributos(string $prefijo = ''): array
    {
        return self::prefijar(__('vehiculos.atributos'), $prefijo);
    }

    private static function prefijar(array $valores, string $prefijo): array
    {
        return $prefijo === '' ? $valores : collect($valores)->mapWithKeys(fn ($v, $k) => [$prefijo.$k => $v])->all();
    }
}
