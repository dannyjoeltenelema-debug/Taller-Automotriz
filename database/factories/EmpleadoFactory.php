<?php

namespace Database\Factories;

use App\Models\Empleado;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Empleados para tests (los seeders solo crean a los dos superadmin). Por defecto, técnico sin usuario en la sede
 * principal: EmpleadoFactory::new()->create(['nombres' => 'Carlos']).
 *
 * @extends Factory<Empleado>
 */
class EmpleadoFactory extends Factory
{
    protected $model = Empleado::class;

    public function definition(): array
    {
        return [
            'sede_id' => fn () => Sede::where('es_principal', true)->value('id') ?? Sede::query()->value('id'),
            'user_id' => null,
            'nombres' => fake()->firstName(),
            'apellidos' => fake()->lastName().' '.fake()->lastName(),
            'cedula' => fake()->unique()->numerify('17########'),
            'telefono' => '09'.fake()->numerify('########'),
            'cargo' => Empleado::TECNICO,
            'especialidad' => null,
            'activo' => true,
        ];
    }

    public function administrador(): static
    {
        return $this->state(['cargo' => Empleado::ADMINISTRADOR]);
    }
}
