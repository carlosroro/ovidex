<?php

namespace Database\Factories;

use App\Enums\EstadoAnimal;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Enums\TipoElectronico;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Animales inventados para las pruebas automáticas.
 *
 * Por defecto crea una hembra activa con fecha de nacimiento exacta.
 * Los "estados" (macho, reproductor, deBaja, historico, comprada,
 * fechaDesconocida…) cambian
 * solo lo necesario, y se pueden combinar:
 *   Animal::factory()->reproductor()->deBaja()->create()
 *
 * @extends Factory<Animal>
 */
class AnimalFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // Crotales claramente de prueba: ES 0000 9xxx xxxx. Empiezan por
            // "ES00009" para no coincidir con los del seeder (ES0000000000NN).
            'codigo_oficial' => 'ES00009'.fake()->unique()->numerify('#######'),
            'tipo_electronico' => fake()->randomElement(TipoElectronico::cases()),
            'nombre_o_numero' => fake()->optional()->numerify('Prueba ###'),
            'sexo' => Sexo::Hembra,
            'reproductor' => false,
            'raza' => null,
            'fecha_nacimiento' => fake()->dateTimeBetween('-8 years', '-1 year')->format('Y-m-d'),
            'precision_nacimiento' => PrecisionFecha::Exacta,
            'origen' => Origen::Nacida,
            'estado' => EstadoAnimal::Activa,
            'notas' => null,
        ];
    }

    /**
     * Macho no reproductor.
     */
    public function macho(): static
    {
        return $this->state(fn () => [
            'sexo' => Sexo::Macho,
            'reproductor' => false,
        ]);
    }

    /**
     * Carnero reproductor (macho marcado como reproductor).
     */
    public function reproductor(): static
    {
        return $this->state(fn () => [
            'sexo' => Sexo::Macho,
            'reproductor' => true,
        ]);
    }

    /**
     * Animal dado de baja, con su baja vigente (por venta, salvo que se
     * indique otra), como lo deja el servicio Bajas.
     *
     * @param  callable(BajaFactory): BajaFactory|null  $baja  para ajustar la baja:
     *                                                         Animal::factory()->deBaja(fn ($baja) => $baja->muerte())->create()
     */
    public function deBaja(?callable $baja = null): static
    {
        return $this->state(fn () => [
            'estado' => EstadoAnimal::Baja,
        ])->afterCreating(function (Animal $animal) use ($baja) {
            $fabrica = Baja::factory()->for($animal);
            ($baja === null ? $fabrica : $baja($fabrica))->create();
        });
    }

    /**
     * Alta histórica: animal que ya no está, dado de baja y sin
     * identificador electrónico, origen ni fecha de nacimiento conocidos.
     */
    public function historico(?callable $baja = null): static
    {
        return $this->fechaDesconocida()->deBaja($baja)->state(fn () => [
            'tipo_electronico' => null,
            'origen' => null,
        ]);
    }

    /**
     * Animal comprado, con una fecha de compra posterior a su nacimiento y
     * una procedencia de prueba.
     */
    public function comprada(): static
    {
        return $this->state(fn (array $atributos) => [
            'origen' => Origen::Comprada,
            'fecha_compra' => fake()
                ->dateTimeBetween($atributos['fecha_nacimiento'] ?? '-8 years', 'now')
                ->format('Y-m-d'),
            'precision_compra' => PrecisionFecha::Exacta,
            'procedencia' => 'Procedencia de prueba',
        ]);
    }

    /**
     * Animal que ya está en un lote. Solo fija la columna: no crea ningún
     * movimiento en el historial (para eso está el servicio CambiosLote).
     */
    public function enLote(Lote $lote): static
    {
        return $this->state(fn () => [
            'lote_id' => $lote->id,
        ]);
    }

    /**
     * Animal del que no se conoce la fecha de nacimiento.
     */
    public function fechaDesconocida(): static
    {
        return $this->state(fn () => [
            'fecha_nacimiento' => null,
            'precision_nacimiento' => PrecisionFecha::Desconocida,
        ]);
    }
}
