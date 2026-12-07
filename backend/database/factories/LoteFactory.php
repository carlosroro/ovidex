<?php

namespace Database\Factories;

use App\Enums\EstadoLote;
use App\Models\Lote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lotes inventados para las pruebas automáticas.
 *
 * Por defecto crea un lote activo, sin notas y sin contar corderos.
 * Estados: conCorderos(), archivado(). Por ejemplo:
 *   Lote::factory()->archivado()->create()
 *
 * @extends Factory<Lote>
 */
class LoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Nombres claramente de prueba y sin repetir: "Lote prueba 123".
            'nombre' => 'Lote prueba '.fake()->unique()->numberBetween(1, 99999),
            'notas' => null,
            'cuenta_corderos' => false,
            'estado' => EstadoLote::Activo,
        ];
    }

    /**
     * Lote en el que se cuentan corderos.
     */
    public function conCorderos(): static
    {
        return $this->state(fn () => [
            'cuenta_corderos' => true,
        ]);
    }

    /**
     * Lote archivado.
     */
    public function archivado(): static
    {
        return $this->state(fn () => [
            'estado' => EstadoLote::Archivado,
        ]);
    }
}
