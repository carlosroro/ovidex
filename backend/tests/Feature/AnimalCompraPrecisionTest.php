<?php

namespace Tests\Feature;

use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Models\Animal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Precisión de la fecha de compra (exacta, mes o año), igual que la del
 * nacimiento: normalización, reglas, orden de fechas y respuesta de la API.
 */
class AnimalCompraPrecisionTest extends TestCase
{
    use ComprobarBajas, DatosDeAnimal, DatosDeBaja, PeticionesDelFrontend, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entrar();
    }

    /**
     * Alta de un animal comprado (nacido el 14/03/2021, por datosAnimal()).
     *
     * @param  array<string, mixed>  $cambios
     */
    private function crearComprada(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/animales', $this->datosAnimal(array_merge([
            'origen' => 'comprada',
            'fecha_compra' => '2022-06-14',
            'precision_compra' => 'exacta',
        ], $cambios)));
    }

    // --- Normalización y respuesta -------------------------------------------

    public function test_compra_con_precision_de_mes(): void
    {
        $id = $this->crearComprada(['precision_compra' => 'mes'])
            ->assertCreated()
            ->assertJsonPath('data.fecha_compra', '2022-06-01')
            ->assertJsonPath('data.precision_compra', 'mes')
            ->json('data.id');

        $animal = Animal::findOrFail($id);
        $this->assertSame('2022-06-01', $animal->fecha_compra->toDateString());
        $this->assertSame(PrecisionFecha::Mes, $animal->precision_compra);
    }

    public function test_compra_con_precision_de_anio(): void
    {
        $this->crearComprada(['precision_compra' => 'anio'])
            ->assertCreated()
            ->assertJsonPath('data.fecha_compra', '2022-01-01')
            ->assertJsonPath('data.precision_compra', 'anio');
    }

    public function test_compra_en_el_mes_actual_con_precision_de_mes(): void
    {
        // El día de hoy pasa a ser el día 1: nunca queda en el futuro.
        $this->crearComprada(['fecha_compra' => today()->toDateString(), 'precision_compra' => 'mes'])
            ->assertCreated()
            ->assertJsonPath('data.fecha_compra', today()->startOfMonth()->toDateString());
    }

    public function test_la_precision_en_el_listado_y_en_la_ficha(): void
    {
        $id = $this->crearComprada(['precision_compra' => 'anio'])->assertCreated()->json('data.id');

        $this->getJson('/api/animales')
            ->assertJsonPath('data.0.precision_compra', 'anio');

        $this->getJson("/api/animales/{$id}")
            ->assertJsonPath('data.precision_compra', 'anio');
    }

    public function test_un_nacido_en_la_explotacion_no_tiene_precision_de_compra(): void
    {
        $this->postJson('/api/animales', $this->datosAnimal())
            ->assertCreated()
            ->assertJsonPath('data.fecha_compra', null)
            ->assertJsonPath('data.precision_compra', null);
    }

    // --- Reglas ------------------------------------------------------------

    public function test_fecha_de_compra_sin_precision(): void
    {
        $this->crearComprada(['precision_compra' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precision_compra' => 'Elige la precisión de la fecha de compra.']);
    }

    public function test_precision_desconocida_en_la_compra(): void
    {
        $this->crearComprada(['precision_compra' => 'desconocida'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precision_compra' => 'La precisión de la fecha de compra no es válida.']);
    }

    public function test_precision_sin_fecha_de_compra(): void
    {
        $this->crearComprada(['fecha_compra' => null, 'precision_compra' => 'mes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'Indica la fecha de compra.']);
    }

    public function test_precision_de_compra_en_un_nacido_en_la_explotacion(): void
    {
        $this->postJson('/api/animales', $this->datosAnimal(['precision_compra' => 'exacta']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['precision_compra' => 'La fecha de compra solo se indica en los animales comprados.']);
    }

    public function test_alta_historica_comprada_sin_fecha_de_compra(): void
    {
        $this->postJson('/api/animales', [
            'id' => (string) Str::uuid(),
            'codigo_oficial' => 'ES000000000001',
            'sexo' => 'hembra',
            'precision_nacimiento' => 'desconocida',
            'origen' => 'comprada',
            'baja' => [
                'id' => (string) Str::uuid(),
                'motivo' => 'muerte',
                'causa' => 'desconocida',
                'fecha' => '2019-01-01',
                'precision_fecha' => 'anio',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.origen', 'comprada')
            ->assertJsonPath('data.fecha_compra', null)
            ->assertJsonPath('data.precision_compra', null);

        $this->assertEstadoYBajasCoinciden();
    }

    // --- Orden de las fechas -------------------------------------------------

    public function test_compra_aproximada_en_el_anio_del_nacimiento(): void
    {
        // Nacida el 10/05/2021, comprada "en 2021": pudo ser después.
        $this->crearComprada([
            'fecha_nacimiento' => '2021-05-10',
            'fecha_compra' => '2021-01-01',
            'precision_compra' => 'anio',
        ])->assertCreated();
    }

    public function test_compra_aproximada_seguro_anterior_al_nacimiento(): void
    {
        // Comprada "en abril de 2021" y nacida el 10/05/2021: seguro que no.
        $this->crearComprada([
            'fecha_nacimiento' => '2021-05-10',
            'fecha_compra' => '2021-04-01',
            'precision_compra' => 'mes',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no puede ser anterior al nacimiento.']);
    }

    public function test_baja_anterior_a_una_compra_aproximada(): void
    {
        $animal = Animal::factory()->create([
            'fecha_nacimiento' => '2020-03-14',
            'origen' => Origen::Comprada,
            'fecha_compra' => '2023-01-01',
            'precision_compra' => PrecisionFecha::Anio,
        ]);

        $this->postJson('/api/bajas', $this->datosBaja($animal->id, ['fecha' => '2022-05-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser anterior a la compra.']);

        // En el mismo año de la compra no es seguro que esté mal: se acepta.
        $this->postJson('/api/bajas', $this->datosBaja($animal->id, ['fecha' => '2023-02-01']))
            ->assertCreated();

        $this->assertEstadoYBajasCoinciden();
    }

    // --- Edición -------------------------------------------------------------

    public function test_editar_conserva_la_precision_de_la_compra(): void
    {
        $id = $this->crearComprada(['precision_compra' => 'mes'])->assertCreated()->json('data.id');

        $datos = $this->datosAnimal([
            'origen' => 'comprada',
            'fecha_compra' => '2022-06-01',
            'precision_compra' => 'mes',
            'raza' => 'Raza de prueba A',
        ]);
        unset($datos['id']);

        $this->putJson("/api/animales/{$id}", $datos)
            ->assertOk()
            ->assertJsonPath('data.fecha_compra', '2022-06-01')
            ->assertJsonPath('data.precision_compra', 'mes');
    }

    public function test_pasar_a_nacida_borra_la_precision_de_la_compra(): void
    {
        $animal = Animal::factory()->comprada()->create(['fecha_nacimiento' => '2021-03-14']);

        $datos = $this->datosAnimal(['codigo_oficial' => $animal->codigo_oficial, 'origen' => 'nacida']);
        unset($datos['id']);

        $this->putJson("/api/animales/{$animal->id}", $datos)
            ->assertOk()
            ->assertJsonPath('data.precision_compra', null);

        $this->assertNull($animal->fresh()->precision_compra);
    }

    // --- Migración -------------------------------------------------------------

    public function test_la_migracion_marca_como_exactas_las_compras_guardadas(): void
    {
        $migracion = require database_path('migrations/2026_12_08_100000_add_precision_compra_to_animales_table.php');

        // Situación de antes del cambio: sin la columna de precisión.
        $migracion->down();
        $comprada = (string) Str::uuid();
        $nacida = (string) Str::uuid();
        $comun = [
            'tipo_electronico' => 'bolo',
            'sexo' => 'hembra',
            'precision_nacimiento' => 'desconocida',
            'estado' => 'activa',
        ];
        DB::table('animales')->insert([
            [...$comun, 'id' => $comprada, 'codigo_oficial' => 'ES000000000001', 'origen' => 'comprada', 'fecha_compra' => '2022-06-14'],
            [...$comun, 'id' => $nacida, 'codigo_oficial' => 'ES000000000002', 'origen' => 'nacida', 'fecha_compra' => null],
        ]);

        $migracion->up();

        $this->assertSame('exacta', DB::table('animales')->where('id', $comprada)->value('precision_compra'));
        $this->assertNull(DB::table('animales')->where('id', $nacida)->value('precision_compra'));
    }
}
