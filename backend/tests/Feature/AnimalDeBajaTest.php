<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\MotivoBaja;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Animales de baja en la API del censo: datos que pueden faltar al editar,
 * orden de las fechas respecto a la baja, la baja en el listado y en la
 * ficha, y que editar nunca cambia el estado ni deja estado y baja en
 * desacuerdo.
 */
class AnimalDeBajaTest extends TestCase
{
    use ComprobarBajas, DatosDeAnimal, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function editar(Animal $animal, array $cambios = []): TestResponse
    {
        $datos = $this->datosAnimal(array_merge(['codigo_oficial' => $animal->codigo_oficial], $cambios));
        unset($datos['id']);

        return $this->putJson("/api/animales/{$animal->id}", $datos);
    }

    /**
     * Animal nacido el 14/03/2021 y dado de baja el 01/05/2023.
     */
    private function bajaDel1DeMayo(): Animal
    {
        return Animal::factory()
            ->deBaja(fn ($baja) => $baja->state(['fecha' => '2023-05-01']))
            ->create(['fecha_nacimiento' => '2021-03-14']);
    }

    // --- Datos que pueden faltar -----------------------------------------

    public function test_editar_un_historico_sin_identificador_ni_origen(): void
    {
        $animal = Animal::factory()->historico()->create();

        $this->editar($animal, [
            'tipo_electronico' => null,
            'origen' => null,
            'precision_nacimiento' => 'desconocida',
            'fecha_nacimiento' => null,
            'raza' => 'Raza de prueba B',
        ])
            ->assertOk()
            ->assertJsonPath('data.raza', 'Raza de prueba B')
            ->assertJsonPath('data.tipo_electronico', null)
            ->assertJsonPath('data.origen', null)
            ->assertJsonPath('data.estado', 'baja');

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_un_comprado_de_baja_no_necesita_fecha_de_compra(): void
    {
        $animal = Animal::factory()->deBaja()->create();

        $this->editar($animal, ['origen' => 'comprada', 'fecha_compra' => null])
            ->assertOk()
            ->assertJsonPath('data.origen', 'comprada')
            ->assertJsonPath('data.fecha_compra', null);
    }

    public function test_un_activo_sin_identificador_tiene_que_indicarlo_al_editar(): void
    {
        // Como queda un alta histórica tras anularle la baja.
        $animal = Animal::factory()->create(['tipo_electronico' => null, 'origen' => null]);

        $this->editar($animal, ['tipo_electronico' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_electronico' => 'Elige el identificador electrónico.']);
    }

    // --- Orden de las fechas respecto a la baja --------------------------

    public function test_el_nacimiento_no_puede_quedar_despues_de_la_baja(): void
    {
        $animal = $this->bajaDel1DeMayo();

        $this->editar($animal, ['fecha_nacimiento' => '2023-06-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_nacimiento' => 'La fecha de nacimiento no puede ser posterior a la baja.']);

        $this->assertSame('2021-03-14', $animal->fresh()->fecha_nacimiento->toDateString());
    }

    public function test_nacimiento_aproximado_en_el_anio_de_la_baja(): void
    {
        $animal = $this->bajaDel1DeMayo();

        // "Nacida en 2023" pudo ser antes del 1 de mayo.
        $this->editar($animal, ['precision_nacimiento' => 'anio', 'fecha_nacimiento' => '2023-01-01'])
            ->assertOk();
    }

    public function test_con_baja_aproximada_solo_se_rechaza_lo_seguro(): void
    {
        $animal = Animal::factory()
            ->deBaja(fn ($baja) => $baja->state(['fecha' => '2023-01-01', 'precision_fecha' => PrecisionFecha::Anio]))
            ->create(['fecha_nacimiento' => '2021-03-14']);

        // Baja "en 2023": un nacimiento en junio de 2023 pudo ser anterior.
        $this->editar($animal, ['fecha_nacimiento' => '2023-06-01'])->assertOk();
        // Uno en 2024 es seguro posterior.
        $this->editar($animal, ['fecha_nacimiento' => '2024-01-10'])
            ->assertJsonValidationErrors(['fecha_nacimiento' => 'La fecha de nacimiento no puede ser posterior a la baja.']);
    }

    public function test_la_compra_no_puede_quedar_despues_de_la_baja(): void
    {
        $animal = $this->bajaDel1DeMayo();

        $this->editar($animal, ['origen' => 'comprada', 'fecha_compra' => '2023-06-01', 'precision_compra' => 'exacta'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_compra' => 'La fecha de compra no puede ser posterior a la baja.']);
    }

    public function test_una_baja_anulada_no_cuenta_para_las_fechas(): void
    {
        $animal = Animal::factory()->create(['fecha_nacimiento' => '2021-03-14']);
        Baja::factory()->anulada()->for($animal)->create(['fecha' => '2023-05-01']);

        $this->editar($animal, ['fecha_nacimiento' => '2023-06-01'])->assertOk();
    }

    // --- Editar nunca cambia el estado -----------------------------------

    public function test_enviar_el_estado_baja_al_editar_un_activo_no_tiene_efecto(): void
    {
        $animal = Animal::factory()->create();

        $this->editar($animal, ['estado' => 'baja'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'activa')
            ->assertJsonPath('data.baja', null);

        $this->assertSame(EstadoAnimal::Activa, $animal->fresh()->estado);
        $this->assertSame(0, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_enviar_el_estado_activa_al_editar_una_baja_no_tiene_efecto(): void
    {
        $animal = Animal::factory()->deBaja()->create();

        $this->editar($animal, ['estado' => 'activa'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.baja.motivo', 'venta');

        $this->assertSame(EstadoAnimal::Baja, $animal->fresh()->estado);
        $this->assertEstadoYBajasCoinciden();
    }

    // --- La baja en el listado y en la ficha ------------------------------

    public function test_baja_en_el_listado_sin_quien_la_registro(): void
    {
        $animal = Animal::factory()
            ->deBaja(fn ($baja) => $baja->muerte(CausaMuerte::Vejez)->state([
                'fecha' => '2023-05-01',
                'detalle' => 'Detalle de prueba',
                'creado_por' => $this->usuario->id,
            ]))
            ->create(['codigo_oficial' => 'ES000000000001']);
        Animal::factory()->create(['codigo_oficial' => 'ES000000000002']);

        $respuesta = $this->getJson('/api/animales')->assertOk();

        $respuesta->assertJsonPath('data.0.baja.id', $animal->bajaVigente->id)
            ->assertJsonPath('data.0.baja.motivo', 'muerte')
            ->assertJsonPath('data.0.baja.fecha', '2023-05-01')
            ->assertJsonPath('data.0.baja.precision_fecha', 'exacta')
            ->assertJsonPath('data.0.baja.causa', 'vejez')
            ->assertJsonPath('data.0.baja.detalle', 'Detalle de prueba')
            ->assertJsonMissingPath('data.0.baja.creado_por')
            ->assertJsonPath('data.1.baja', null);
    }

    public function test_baja_en_la_ficha_con_quien_la_registro(): void
    {
        $animal = Animal::factory()
            ->deBaja(fn ($baja) => $baja->state(['creado_por' => $this->usuario->id]))
            ->create();

        $this->getJson("/api/animales/{$animal->id}")
            ->assertOk()
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.baja.motivo', MotivoBaja::Venta->value)
            ->assertJsonPath('data.baja.creado_por', ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre]);
    }

    public function test_una_baja_anulada_no_aparece(): void
    {
        $animal = Animal::factory()->create();
        Baja::factory()->anulada()->for($animal)->create();

        $this->getJson("/api/animales/{$animal->id}")->assertJsonPath('data.baja', null);
        $this->getJson('/api/animales')->assertJsonPath('data.0.baja', null);
    }

    public function test_historico_en_el_listado_sin_identificador_ni_origen(): void
    {
        Animal::factory()->historico()->create();

        $this->getJson('/api/animales')
            ->assertOk()
            ->assertJsonPath('data.0.tipo_electronico', null)
            ->assertJsonPath('data.0.origen', null)
            ->assertJsonPath('data.0.estado', 'baja');
    }

    public function test_el_movimiento_en_bloque_devuelve_tambien_el_campo_baja(): void
    {
        // Las respuestas en formato de listado llevan siempre los mismos campos.
        $animal = Animal::factory()->create();
        $lote = Lote::factory()->create();

        $this->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(),
            'animales' => [$animal->id],
            'lote_id' => $lote->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.0.baja', null);
    }

    public function test_un_activo_comprado_con_compra_en_el_listado(): void
    {
        Animal::factory()->comprada()->create();

        $this->getJson('/api/animales')
            ->assertJsonPath('data.0.origen', Origen::Comprada->value)
            ->assertJsonPath('data.0.procedencia', 'Procedencia de prueba');
    }
}
