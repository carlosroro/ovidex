<?php

namespace Database\Factories;

use App\Models\Conteo;
use App\Models\Lote;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Conteos inventados para las pruebas automáticas.
 *
 * Por defecto crea un conteo de ahora mismo que cuadra (10 adultos de 10
 * esperados), sin corderos, en un lote nuevo. Estados: contadoEl(),
 * conCorderos(), adelantado(). Por ejemplo:
 *   Conteo::factory()->for($lote)->contadoEl('2026-01-10 20:00')->create()
 *
 * @extends Factory<Conteo>
 */
class ConteoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Sin fracciones de segundo, como se guarda en la base de datos.
        $ahora = now()->startOfSecond();

        return [
            'lote_id' => Lote::factory(),
            'fecha' => $ahora->toDateString(),
            'contado_el' => $ahora,
            'ordenado_el' => $ahora,
            'adultos' => 10,
            'corderos' => null,
            'adultos_esperados' => 10,
            'lotes_previstos' => 1,
        ];
    }

    /**
     * Contado en un momento concreto (en UTC), con la fecha de ese día.
     */
    public function contadoEl(string $momento): static
    {
        $momento = Carbon::parse($momento, 'UTC');

        return $this->state(fn () => [
            'fecha' => $momento->toDateString(),
            'contado_el' => $momento,
            'ordenado_el' => $momento,
        ]);
    }

    /**
     * Con corderos contados.
     */
    public function conCorderos(int $corderos = 5): static
    {
        return $this->state(fn () => ['corderos' => $corderos]);
    }

    /**
     * Llegó con la hora del móvil adelantada esos minutos respecto a la que
     * se usa para ordenarlo.
     */
    public function adelantado(int $minutos = 60): static
    {
        return $this->state(fn (array $datos) => [
            'contado_el' => Carbon::parse($datos['ordenado_el'])->addMinutes($minutos),
        ]);
    }
}
