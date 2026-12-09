<?php

namespace Tests\Feature;

use App\Enums\Origen;
use App\Models\Animal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Datos de compra (fecha y procedencia) y campos obligatorios de los
 * animales activos, en el alta y la edición.
 */
class AnimalCompraTest extends TestCase
{
    use DatosDeAnimal, PeticionesDelFrontend, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function crear(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/animales', $this->datosAnimal($cambios));
    }

    /**
     * Datos de un animal comprado (nacido el 14/03/2021).
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function comprada(array $cambios = []): array
    {
        return array_merge([
            'origen' => 'comprada',
            'fecha_compra' => '2022-06-01',
            'precision_compra' => 'exacta',
            'procedencia' => 'Procedencia de prueba',
        ], $cambios);
    }

    // --- Alta ------------------------------------------------------------

    public function test_compra_con_fecha_y_procedencia(): void
    {
        $respuesta = $this->crear($this->comprada())
            ->assertCreated()
            ->assertJsonPath('data.origen', 'comprada')
            ->assertJsonPath('data.fecha_compra', '2022-06-01')
            ->assertJsonPath('data.procedencia', 'Procedencia de prueba');

        $this->getJson('/api/animales')
            ->assertJsonPath('data.0.id', $respuesta->json('data.id'))
            ->assertJsonPath('data.0.fecha_compra', '2022-06-01')
            ->assertJsonPath('data.0.procedencia', 'Procedencia de prueba');
    }

    public function test_la_procedencia_es_opcional(): void
    {
        $this->crear($this->comprada(['procedencia' => null]))
            ->assertCreated()
            ->assertJsonPath('data.procedencia', null);
    }

    public function test_un_activo_comprado_necesita_la_fecha_de_compra(): void
    {
        $this->crear($this->comprada(['fecha_compra' => null, 'precision_compra' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'Indica la fecha de compra.']);
    }

    public function test_un_nacido_en_la_explotacion_no_lleva_fecha_de_compra(): void
    {
        $this->crear(['origen' => 'nacida', 'fecha_compra' => '2022-06-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra solo se indica en los animales comprados.']);
    }

    public function test_un_nacido_en_la_explotacion_no_lleva_procedencia(): void
    {
        $this->crear(['origen' => 'nacida', 'procedencia' => 'Procedencia de prueba'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['procedencia' => 'La procedencia solo se indica en los animales comprados.']);
    }

    public function test_la_compra_no_puede_ser_anterior_al_nacimiento(): void
    {
        $this->crear($this->comprada(['fecha_nacimiento' => '2021-05-10', 'fecha_compra' => '2021-05-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no puede ser anterior al nacimiento.']);
    }

    public function test_compra_el_mismo_dia_del_nacimiento(): void
    {
        $this->crear($this->comprada(['fecha_nacimiento' => '2021-05-10', 'fecha_compra' => '2021-05-10']))
            ->assertCreated();
    }

    public function test_con_nacimiento_aproximado_solo_se_rechaza_lo_seguro(): void
    {
        // Nacida "en 2021": una compra en marzo de 2021 pudo ser posterior.
        $aproximado = ['precision_nacimiento' => 'anio', 'fecha_nacimiento' => '2021-01-01'];

        $this->crear($this->comprada([...$aproximado, 'fecha_compra' => '2021-03-01']))->assertCreated();

        $this->crear($this->comprada([
            ...$aproximado,
            'codigo_oficial' => 'ES000000000002',
            'fecha_compra' => '2020-12-31',
        ]))->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no puede ser anterior al nacimiento.']);
    }

    public function test_con_nacimiento_desconocido_no_se_compara(): void
    {
        $this->crear($this->comprada(['precision_nacimiento' => 'desconocida', 'fecha_nacimiento' => null]))
            ->assertCreated();
    }

    public function test_la_compra_no_puede_ser_futura(): void
    {
        $this->crear($this->comprada(['fecha_compra' => now()->addDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no puede ser posterior a hoy.']);
    }

    public function test_fecha_de_compra_con_formato_incorrecto(): void
    {
        $this->crear($this->comprada(['fecha_compra' => '01/06/2022']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no es válida.']);
    }

    public function test_procedencia_demasiado_larga(): void
    {
        $this->crear($this->comprada(['procedencia' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['procedencia']);
    }

    public function test_un_activo_necesita_identificador_electronico_y_origen(): void
    {
        $this->crear(['tipo_electronico' => null, 'origen' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'tipo_electronico' => 'Elige el identificador electrónico.',
                'origen' => 'Elige el origen.',
            ]);
    }

    // --- Edición ---------------------------------------------------------

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function editar(Animal $animal, array $cambios): TestResponse
    {
        $datos = $this->datosAnimal(array_merge(['codigo_oficial' => $animal->codigo_oficial], $cambios));
        unset($datos['id']);

        return $this->putJson("/api/animales/{$animal->id}", $datos);
    }

    public function test_pasar_a_nacida_borra_los_datos_de_compra_aunque_no_se_envien(): void
    {
        $animal = Animal::factory()->comprada()->create(['fecha_nacimiento' => '2021-03-14']);

        // Datos sin fecha_compra ni procedencia (datosAnimal no los incluye).
        $this->editar($animal, ['origen' => 'nacida'])
            ->assertOk()
            ->assertJsonPath('data.fecha_compra', null)
            ->assertJsonPath('data.procedencia', null);

        $animal->refresh();
        $this->assertSame(Origen::Nacida, $animal->origen);
        $this->assertNull($animal->fecha_compra);
        $this->assertNull($animal->procedencia);
    }

    public function test_editar_un_comprado_activo_sin_fecha_de_compra(): void
    {
        $animal = Animal::factory()->create(['origen' => Origen::Comprada, 'fecha_compra' => null]);

        $this->editar($animal, ['origen' => 'comprada', 'raza' => 'Raza de prueba A'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'Indica la fecha de compra.']);
    }

    public function test_ficha_con_los_datos_de_compra(): void
    {
        $animal = Animal::factory()->create([
            'fecha_nacimiento' => '2021-03-14',
            'origen' => Origen::Comprada,
            'fecha_compra' => '2022-06-01',
            'procedencia' => 'Procedencia de prueba',
        ]);

        $this->getJson("/api/animales/{$animal->id}")
            ->assertOk()
            ->assertJsonPath('data.fecha_compra', '2022-06-01')
            ->assertJsonPath('data.procedencia', 'Procedencia de prueba');
    }
}
