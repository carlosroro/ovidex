<?php

namespace Database\Factories;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use App\Models\Animal;
use App\Models\Baja;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bajas inventadas para las pruebas automáticas.
 *
 * Por defecto crea una baja por venta, vigente, con fecha exacta de hace
 * unos días, de un animal nuevo que ya queda de baja (estado y baja de
 * acuerdo, como los deja el servicio Bajas). Estados: muerte(), anulada().
 *   Baja::factory()->muerte(CausaMuerte::Vejez)->create()
 *   Baja::factory()->for($animal)->create()
 *
 * Con for($animal), el estado del animal se pone de baja al crearla (salvo
 * si la baja está anulada).
 *
 * @extends Factory<Baja>
 */
class BajaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'animal_id' => Animal::factory()->state(['estado' => EstadoAnimal::Baja]),
            'motivo' => MotivoBaja::Venta,
            'fecha' => now()->subDays(fake()->numberBetween(1, 30))->toDateString(),
            'precision_fecha' => PrecisionFecha::Exacta,
            'causa' => null,
            'detalle' => null,
            'anulada_el' => null,
        ];
    }

    /**
     * Al crearla, deja el animal de baja si la baja está vigente: así un
     * animal pasado con for($animal) no queda activo con una baja vigente.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Baja $baja) {
            if ($baja->estaVigente() && $baja->animal->estado !== EstadoAnimal::Baja) {
                $baja->animal->forceFill(['estado' => EstadoAnimal::Baja])->save();
            }
        });
    }

    /**
     * Baja por muerte con su causa.
     */
    public function muerte(CausaMuerte $causa = CausaMuerte::Enfermedad): static
    {
        return $this->state(fn () => [
            'motivo' => MotivoBaja::Muerte,
            'causa' => $causa,
        ]);
    }

    /**
     * Baja anulada, de un animal activo (como queda tras anularla). Con
     * for($animal), el estado del animal no se toca.
     */
    public function anulada(): static
    {
        return $this->state(fn () => [
            'animal_id' => Animal::factory(),
            'anulada_el' => now(),
        ]);
    }
}
