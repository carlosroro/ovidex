<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Enums\MotivoBaja;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * PATCH /api/bajas/{baja}: solo cambian los campos recibidos.
 */
class BajaCorregirPorCamposTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    private Animal $animal;

    private Baja $muerte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->animal = Animal::factory()->create(['fecha_nacimiento' => '2021-05-10']);
        $this->muerte = Baja::factory()->for($this->animal)->muerte(CausaMuerte::Enfermedad)->create([
            'fecha' => '2024-06-10',
            'detalle' => 'Detalle de prueba',
        ]);
        $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $campos
     */
    private function enviar(array $campos, ?Baja $baja = null): TestResponse
    {
        $baja ??= $this->muerte;

        return $this->patchJson("/api/bajas/{$baja->id}", $campos);
    }

    public function test_un_formulario_abierto_desde_antes_no_deshace_lo_de_otra_persona(): void
    {
        $this->enviar(['fecha' => '2024-07-01', 'precision_fecha' => 'exacta'])->assertOk();

        // La segunda persona aún veía la fecha anterior
        $segunda = $this->entrar();
        $this->enviar(['detalle' => 'Otro detalle'])
            ->assertOk()
            ->assertJsonPath('data.baja.fecha', '2024-07-01')
            ->assertJsonPath('data.baja.detalle', 'Otro detalle');

        $this->assertSame($segunda->id, $this->muerte->fresh()->modificado_por);
    }

    public function test_cambiar_solo_la_causa(): void
    {
        $this->enviar(['causa' => 'accidente'])
            ->assertOk()
            ->assertJsonPath('data.baja.causa', 'accidente')
            ->assertJsonPath('data.baja.motivo', 'muerte')
            ->assertJsonPath('data.baja.fecha', '2024-06-10')
            ->assertJsonPath('data.baja.detalle', 'Detalle de prueba');
    }

    public function test_de_muerte_a_venta_se_quita_la_causa_aunque_no_se_envie(): void
    {
        $this->enviar(['motivo' => 'venta'])->assertOk();

        $this->muerte->refresh();
        $this->assertSame(MotivoBaja::Venta, $this->muerte->motivo);
        $this->assertNull($this->muerte->causa);
    }

    public function test_a_muerte_sin_causa_se_rechaza(): void
    {
        $venta = Baja::factory()->create();

        $this->enviar(['motivo' => 'muerte'], $venta)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['causa' => 'Elige la causa de la muerte']);

        $this->assertSame(MotivoBaja::Venta, $venta->fresh()->motivo);
    }

    public function test_se_valida_la_baja_resultante(): void
    {
        $this->enviar(['motivo' => 'venta'])->assertOk();

        // Otra persona la veía aún por muerte y corrige la causa
        $this->entrar();
        $this->enviar(['causa' => 'accidente'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('causa');

        $this->assertNull($this->muerte->fresh()->causa);
    }

    public function test_la_fecha_se_compara_con_el_nacimiento_guardado(): void
    {
        $this->enviar(['fecha' => '2020-01-10', 'precision_fecha' => 'exacta'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha');

        $this->assertSame('2024-06-10', $this->muerte->fresh()->fecha->toDateString());
    }

    public function test_una_baja_anulada_no_se_corrige_ni_con_datos_no_validos(): void
    {
        $anulada = Baja::factory()->anulada()->create();

        foreach ([['detalle' => 'Otro detalle'], ['motivo' => 'no-existe']] as $campos) {
            $this->enviar($campos, $anulada)
                ->assertUnprocessable()
                ->assertJsonPath('message', 'Esta baja está anulada y no se puede corregir.');
        }

        $this->assertNull($anulada->fresh()->detalle);
    }

    public function test_si_nada_cambia_no_cambia_quien_la_modifico(): void
    {
        $primera = User::factory()->create();
        $this->muerte->forceFill(['modificado_por' => $primera->id])->save();

        $this->enviar(['motivo' => 'muerte'])->assertOk();
        $this->enviar(['fecha' => '2024-06-10', 'precision_fecha' => 'exacta'])->assertOk();
        $this->enviar([])->assertOk();

        $this->assertSame($primera->id, $this->muerte->fresh()->modificado_por);
    }
}
