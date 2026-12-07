<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\MotivoBaja;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * PUT /api/bajas/{baja}
 */
class BajaCorregirTest extends TestCase
{
    use ComprobarBajas, DatosDeBaja, PeticionesDelFrontend, RefreshDatabase;

    private User $creador;

    private Animal $animal;

    private Baja $baja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->creador = User::factory()->create();
        $this->animal = Animal::factory()
            ->deBaja(fn ($baja) => $baja->state([
                'creado_por' => $this->creador->id,
                'modificado_por' => $this->creador->id,
            ]))
            ->create(['fecha_nacimiento' => '2021-05-10']);
        $this->baja = $this->animal->bajaVigente;
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function corregir(array $cambios = [], ?Baja $baja = null): TestResponse
    {
        $baja ??= $this->baja;
        $datos = $this->datosBaja($baja->animal_id, $cambios);
        unset($datos['id'], $datos['animal_id']);

        return $this->putJson("/api/bajas/{$baja->id}", $datos);
    }

    public function test_cambiar_el_motivo_a_muerte_con_causa(): void
    {
        $this->entrar();

        $this->corregir(['motivo' => 'muerte', 'causa' => 'accidente'])
            ->assertOk()
            ->assertJsonPath('data.id', $this->animal->id)
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.baja.id', $this->baja->id)
            ->assertJsonPath('data.baja.motivo', 'muerte')
            ->assertJsonPath('data.baja.causa', 'accidente');

        $this->baja->refresh();
        $this->assertSame(MotivoBaja::Muerte, $this->baja->motivo);
        $this->assertSame(CausaMuerte::Accidente, $this->baja->causa);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_correccion_por_otro_usuario(): void
    {
        $corrector = $this->entrar();

        $this->corregir(['detalle' => 'Detalle de prueba'])
            ->assertOk()
            ->assertJsonPath('data.baja.creado_por.id', $this->creador->id);

        $this->baja->refresh();
        $this->assertSame($this->creador->id, $this->baja->creado_por);
        $this->assertSame($corrector->id, $this->baja->modificado_por);
    }

    public function test_fecha_aproximada(): void
    {
        $this->entrar();

        $this->corregir(['fecha' => '2023-08-20', 'precision_fecha' => 'anio'])
            ->assertOk()
            ->assertJsonPath('data.baja.fecha', '2023-01-01')
            ->assertJsonPath('data.baja.precision_fecha', 'anio');
    }

    public function test_no_cambian_el_id_ni_el_animal(): void
    {
        $this->entrar();
        $otro = Animal::factory()->create();

        $this->putJson("/api/bajas/{$this->baja->id}", $this->datosBaja($otro->id, ['id' => (string) Str::uuid()]))
            ->assertOk()
            ->assertJsonPath('data.id', $this->animal->id)
            ->assertJsonPath('data.baja.id', $this->baja->id);

        $this->assertSame($this->animal->id, $this->baja->fresh()->animal_id);
        $this->assertSame(EstadoAnimal::Activa, $otro->fresh()->estado);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_mismas_reglas_que_al_dar_de_baja(): void
    {
        $this->entrar();

        $this->corregir(['motivo' => 'muerte'])
            ->assertJsonValidationErrors(['causa' => 'Elige la causa de la muerte.']);
        $this->corregir(['fecha' => '2021-05-01'])
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser anterior al nacimiento.']);

        $this->assertSame(MotivoBaja::Venta, $this->baja->fresh()->motivo);
    }

    public function test_una_baja_anulada_no_se_corrige(): void
    {
        $this->entrar();
        $anulada = Baja::factory()->anulada()->create();

        $this->corregir(['motivo' => 'sacrificio'], $anulada)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Esta baja está anulada y no se puede corregir.');

        $this->assertSame(MotivoBaja::Venta, $anulada->fresh()->motivo);
        $this->assertEstadoYBajasCoinciden();
    }
}
