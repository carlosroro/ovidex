<?php

namespace Tests\Feature;

use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * PATCH /api/animales/{animal}: solo cambian los campos recibidos.
 */
class AnimalEditarPorCamposTest extends TestCase
{
    use DatosDeAnimal, PeticionesDelFrontend, RefreshDatabase;

    private Animal $oveja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->oveja = Animal::factory()->create([
            'raza' => 'Raza de prueba A',
            'notas' => 'Notas de prueba',
            'fecha_nacimiento' => '2021-03-14',
        ]);
        $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $campos
     */
    private function enviar(array $campos, ?Animal $animal = null): TestResponse
    {
        $animal ??= $this->oveja;

        return $this->patchJson("/api/animales/{$animal->id}", $campos);
    }

    public function test_un_formulario_abierto_desde_antes_no_deshace_lo_de_otra_persona(): void
    {
        $this->enviar(['raza' => 'Raza de prueba B'])->assertOk();

        // La segunda persona aún veía la raza A, pero solo cambia las notas
        $segunda = $this->entrar();
        $this->enviar(['notas' => 'Otras notas'])
            ->assertOk()
            ->assertJsonPath('data.raza', 'Raza de prueba B')
            ->assertJsonPath('data.notas', 'Otras notas')
            ->assertJsonPath('data.modificado_por.id', $segunda->id);
    }

    public function test_en_el_mismo_campo_vale_el_ultimo_en_llegar(): void
    {
        $this->enviar(['raza' => 'Raza de prueba B'])->assertOk();
        $this->entrar();
        $this->enviar(['raza' => 'Raza de prueba C'])->assertOk();

        $this->assertSame('Raza de prueba C', $this->oveja->fresh()->raza);
    }

    public function test_un_campo_enviado_vacio_se_vacia_y_lo_demas_no_cambia(): void
    {
        $antes = $this->oveja->fresh()->getAttributes();

        $this->enviar(['raza' => null])->assertOk();

        $despues = $this->oveja->fresh()->getAttributes();
        $this->assertNull($despues['raza']);
        $sinContar = ['raza' => 0, 'modificado_por' => 0, 'updated_at' => 0];
        $this->assertSame(array_diff_key($antes, $sinContar), array_diff_key($despues, $sinContar));
    }

    public function test_la_fecha_y_su_precision_cambian_juntas(): void
    {
        $this->enviar(['fecha_nacimiento' => '2020-05-20', 'precision_nacimiento' => 'anio'])
            ->assertOk()
            ->assertJsonPath('data.fecha_nacimiento', '2020-01-01')
            ->assertJsonPath('data.precision_nacimiento', 'anio')
            ->assertJsonPath('data.raza', 'Raza de prueba A');
    }

    public function test_una_precision_sin_su_fecha_no_se_mezcla_con_la_guardada(): void
    {
        $this->enviar(['precision_nacimiento' => 'anio'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_nacimiento');

        $this->assertSame(PrecisionFecha::Exacta, $this->oveja->fresh()->precision_nacimiento);
    }

    public function test_se_valida_la_ficha_resultante(): void
    {
        $comprada = Animal::factory()->comprada()->create(['fecha_nacimiento' => '2021-03-14']);
        $this->enviar(['origen' => 'nacida'], $comprada)->assertOk();

        // Otra persona la veía aún como comprada y corrige la fecha
        $this->entrar();
        $this->enviar(['fecha_compra' => '2022-01-10', 'precision_compra' => 'exacta'], $comprada)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha_compra');

        $comprada->refresh();
        $this->assertSame(Origen::Nacida, $comprada->origen);
        $this->assertNull($comprada->fecha_compra);
    }

    public function test_una_fecha_se_compara_con_las_guardadas_aunque_no_se_envien(): void
    {
        $comprada = Animal::factory()->comprada()->create([
            'fecha_nacimiento' => '2021-03-14',
            'fecha_compra' => '2022-01-10',
        ]);

        $this->enviar(['fecha_nacimiento' => '2023-01-10', 'precision_nacimiento' => 'exacta'], $comprada)
            ->assertUnprocessable();

        $this->assertSame('2021-03-14', $comprada->fresh()->fecha_nacimiento->toDateString());
    }

    public function test_al_pasar_a_hembra_deja_de_ser_reproductor_aunque_no_se_envie(): void
    {
        $carnero = Animal::factory()->reproductor()->create();

        $this->enviar(['sexo' => 'hembra'], $carnero)->assertOk();

        $carnero->refresh();
        $this->assertSame(Sexo::Hembra, $carnero->sexo);
        $this->assertFalse($carnero->reproductor);
    }

    public function test_un_reproductor_sigue_siendolo_si_no_se_envia(): void
    {
        $carnero = Animal::factory()->reproductor()->create();

        $this->enviar(['raza' => 'Raza de prueba B'], $carnero)->assertOk();

        $this->assertTrue($carnero->fresh()->reproductor);
    }

    public function test_al_dejar_de_ser_comprada_se_vacia_la_compra_aunque_no_se_envie(): void
    {
        $comprada = Animal::factory()->comprada()->create();

        $this->enviar(['origen' => 'nacida'], $comprada)
            ->assertOk()
            ->assertJsonPath('data.fecha_compra', null)
            ->assertJsonPath('data.precision_compra', null)
            ->assertJsonPath('data.procedencia', null);
    }

    public function test_el_lote_que_no_se_envia_se_conserva(): void
    {
        $lote = Lote::factory()->create();
        $animal = Animal::factory()->enLote($lote)->create();

        $this->enviar(['raza' => 'Raza de prueba B'], $animal)
            ->assertOk()
            ->assertJsonPath('data.lote_id', $lote->id);

        $this->assertDatabaseCount('movimientos_lote', 0);
    }

    public function test_se_puede_cambiar_solo_el_lote(): void
    {
        $lote = Lote::factory()->create();

        $this->enviar(['lote_id' => $lote->id])
            ->assertOk()
            ->assertJsonPath('data.lote_id', $lote->id)
            ->assertJsonPath('data.raza', 'Raza de prueba A');

        $this->assertDatabaseCount('movimientos_lote', 1);
    }

    public function test_con_todos_los_campos_quedan_todos_los_valores_enviados(): void
    {
        $datos = $this->datosAnimal([
            'codigo_oficial' => 'ES000000000077',
            'tipo_electronico' => 'ninguno',
            'nombre_o_numero' => 'Prueba 77',
            'sexo' => 'macho',
            'reproductor' => true,
            'raza' => 'Raza de prueba C',
            'fecha_nacimiento' => '2020-02-01',
            'precision_nacimiento' => 'mes',
            'origen' => 'comprada',
            'fecha_compra' => '2022-01-10',
            'precision_compra' => 'exacta',
            'procedencia' => 'Procedencia de prueba',
            'madre_id' => Animal::factory()->create()->id,
            'padre_id' => Animal::factory()->macho()->create()->id,
            'notas' => 'Notas nuevas',
            'lote_id' => Lote::factory()->create()->id,
        ]);
        unset($datos['id']);

        $respuesta = $this->enviar($datos)->assertOk();

        foreach ($datos as $campo => $valor) {
            $respuesta->assertJsonPath("data.$campo", $valor);
        }
    }

    public function test_si_nada_cambia_no_cambia_quien_lo_modifico(): void
    {
        $primera = User::factory()->create();
        $this->oveja->forceFill(['modificado_por' => $primera->id])->save();

        $this->enviar(['raza' => ' Raza de prueba A '])->assertOk();
        $this->enviar(['fecha_nacimiento' => '2021-03-14', 'precision_nacimiento' => 'exacta'])->assertOk();
        $this->enviar([])->assertOk();

        $this->assertSame($primera->id, $this->oveja->fresh()->modificado_por);
    }
}
