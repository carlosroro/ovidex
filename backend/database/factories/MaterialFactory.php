<?php

namespace Database\Factories;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Models\Material;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Materiales inventados para las pruebas automáticas.
 *
 * Por defecto crea un material sin archivar, con 10 unidades y sin precio,
 * ubicación, fecha de compra ni notas. Estados: conPrecio(), archivado().
 * Por ejemplo:
 *   Material::factory()->conPrecio('33.333333')->create(['cantidad' => 3])
 *
 * No crea historial: para eso está el servicio Materiales.
 *
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Material de prueba '.fake()->unique()->numberBetween(1, 99999),
            'categoria' => CategoriaMaterial::Otros,
            'cantidad' => 10,
            'estado' => EstadoMaterial::Bueno,
            'archivado' => false,
            // Sin fracciones de segundo, como se guarda en la base de datos.
            'ultimo_cambio_el' => now()->startOfSecond(),
        ];
    }

    /**
     * Con precio por unidad, escrito como texto: "12.50".
     */
    public function conPrecio(string $precio): static
    {
        return $this->state(fn () => ['precio_unitario' => $precio]);
    }

    /**
     * Archivado.
     */
    public function archivado(): static
    {
        return $this->state(fn () => ['archivado' => true]);
    }
}
