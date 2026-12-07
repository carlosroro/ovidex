<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/movimientos-lote
 */
class MoverAnimalesTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Lote $loteA;

    private Lote $loteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
        $this->loteA = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        $this->loteB = Lote::factory()->create(['nombre' => 'Lote de prueba B']);
    }

    /**
     * Envía la operación con un identificador nuevo, salvo que se indique.
     *
     * @param  array<int, Animal|string>  $animales  animales o sus UUID
     * @param  array<string, mixed>  $cambios  campos que sustituyen a los normales
     */
    private function mover(array $animales, ?Lote $destino, array $cambios = []): TestResponse
    {
        return $this->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(),
            'animales' => array_map(fn ($animal) => $animal instanceof Animal ? $animal->id : $animal, $animales),
            'lote_id' => $destino?->id,
            ...$cambios,
        ]);
    }

    // --- Movimientos correctos ---------------------------------------------

    public function test_mueve_varios_animales_a_un_lote(): void
    {
        $animales = Animal::factory()->count(3)->create();
        $operacion = (string) Str::uuid();

        $respuesta = $this->mover($animales->all(), $this->loteA, ['operacion_id' => $operacion]);

        $respuesta->assertOk()
            ->assertJsonPath('movidos', 3)
            ->assertJsonCount(3, 'data');

        foreach ($animales as $animal) {
            $this->assertSame($this->loteA->id, $animal->fresh()->lote_id);
            $this->assertSame($this->usuario->id, $animal->fresh()->modificado_por);
        }

        // Tres movimientos de la misma operación, hechos por el usuario.
        $movimientos = MovimientoLote::where('operacion_id', $operacion)->get();
        $this->assertCount(3, $movimientos);
        $this->assertTrue($movimientos->every(fn ($m) => $m->creado_por === $this->usuario->id));
    }

    public function test_la_respuesta_trae_los_animales_con_formato_de_listado(): void
    {
        $oveja = Animal::factory()->create(['codigo_oficial' => 'ES000000000002']);
        $carnero = Animal::factory()->reproductor()->create(['codigo_oficial' => 'ES000000000001']);

        $respuesta = $this->mover([$oveja, $carnero], $this->loteA)->assertOk();

        // Ordenados por código oficial, con sus indicadores de fotos y sin
        // los datos de la ficha (usuarios, fotos).
        $respuesta->assertJsonPath('data.0.id', $carnero->id)
            ->assertJsonPath('data.1.id', $oveja->id)
            ->assertJsonPath('data.0.tiene_foto_cara', false)
            ->assertJsonMissingPath('data.0.fotos')
            ->assertJsonMissingPath('data.0.creado_por');
    }

    public function test_saca_de_su_lote_a_animales_de_lotes_distintos(): void
    {
        $deA = Animal::factory()->enLote($this->loteA)->create();
        $deB = Animal::factory()->enLote($this->loteB)->create();

        $this->mover([$deA, $deB], null)->assertOk()->assertJsonPath('movidos', 2);

        $this->assertNull($deA->fresh()->lote_id);
        $this->assertNull($deB->fresh()->lote_id);
        $this->assertSame($this->loteA->id, MovimientoLote::where('animal_id', $deA->id)->sole()->lote_origen_id);
        $this->assertSame($this->loteB->id, MovimientoLote::where('animal_id', $deB->id)->sole()->lote_origen_id);
    }

    public function test_los_que_ya_estan_en_el_destino_no_cuentan(): void
    {
        $yaEnA = Animal::factory()->enLote($this->loteA)->create();
        $otros = Animal::factory()->count(2)->create();

        $this->mover([$yaEnA, ...$otros->all()], $this->loteA)
            ->assertOk()
            ->assertJsonPath('movidos', 2)
            ->assertJsonCount(3, 'data');

        $this->assertSame(2, MovimientoLote::count());
        $this->assertSame(0, MovimientoLote::where('animal_id', $yaEnA->id)->count());
    }

    public function test_un_uuid_en_mayusculas_vale(): void
    {
        $oveja = Animal::factory()->create();

        $this->mover([strtoupper($oveja->id)], null, ['lote_id' => strtoupper($this->loteA->id)])
            ->assertOk()
            ->assertJsonPath('movidos', 1);

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
    }

    public function test_se_pueden_mover_500_a_la_vez(): void
    {
        $animales = Animal::factory()->count(500)->create();

        $this->mover($animales->all(), $this->loteA)->assertOk()->assertJsonPath('movidos', 500);

        $this->assertSame(500, MovimientoLote::count());
    }

    // --- Reglas: no se mueve ninguno ---------------------------------------

    public function test_con_un_animal_de_baja_no_se_mueve_ninguno(): void
    {
        $activos = Animal::factory()->count(2)->create();
        $deBaja = Animal::factory()->deBaja()->create();

        $this->mover([...$activos->all(), $deBaja], $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales' => 'Un animal de baja no se puede cambiar de lote.']);

        $this->assertNingunoMovido($activos->all());
    }

    public function test_con_un_animal_inexistente_no_se_mueve_ninguno(): void
    {
        $oveja = Animal::factory()->create();

        $this->mover([$oveja, (string) Str::uuid()], $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales' => 'Algún animal elegido no existe en el censo.']);

        $this->assertNingunoMovido([$oveja]);
    }

    public function test_no_se_mueve_a_un_lote_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $oveja = Animal::factory()->create();

        $this->mover([$oveja], $archivado)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'No se puede asignar un animal a un lote archivado.']);

        $this->assertNingunoMovido([$oveja]);
    }

    public function test_lote_inexistente(): void
    {
        $oveja = Animal::factory()->create();

        $this->mover([$oveja], null, ['lote_id' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'El lote elegido no existe.']);
    }

    public function test_el_lote_tiene_que_venir_aunque_sea_vacio(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create();

        $this->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(),
            'animales' => [$oveja->id],
        ])->assertUnprocessable()->assertJsonValidationErrors(['lote_id' => 'Indica el lote de destino.']);

        // No se ha sacado de su lote por no enviar el campo.
        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
    }

    public function test_la_lista_de_animales_no_puede_estar_vacia(): void
    {
        $this->mover([], $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales' => 'Elige al menos un animal.']);
    }

    public function test_no_mas_de_500_animales(): void
    {
        $ids = array_map(fn () => (string) Str::uuid(), range(1, 501));

        $this->mover($ids, $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales' => 'No se pueden mover más de 500 animales a la vez.']);
    }

    public function test_animales_repetidos_en_la_lista(): void
    {
        $oveja = Animal::factory()->create();

        $this->mover([$oveja, $oveja], $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales.0' => 'Hay animales repetidos en la lista.']);

        $this->assertNingunoMovido([$oveja]);
    }

    public function test_un_identificador_que_no_es_uuid(): void
    {
        $this->mover(['no-es-un-uuid'], $this->loteA)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animales.0']);
    }

    public function test_la_misma_operacion_dos_veces_solo_se_aplica_una(): void
    {
        $oveja = Animal::factory()->create();
        $operacion = (string) Str::uuid();

        $this->mover([$oveja], $this->loteA, ['operacion_id' => $operacion])->assertOk();
        $this->mover([$oveja], $this->loteB, ['operacion_id' => $operacion])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['operacion_id' => 'Esta operación ya se ha aplicado.']);

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
        $this->assertSame(1, MovimientoLote::count());
    }

    public function test_si_falla_una_escritura_no_se_aplica_nada(): void
    {
        $animales = Animal::factory()->count(3)->create();

        // Fallo simulado: una regla de SQLite (trigger) que hace fallar
        // cualquier cambio de lote en "animales", después de que el servicio
        // haya guardado los movimientos.
        DB::statement(
            "CREATE TRIGGER fallo_simulado BEFORE UPDATE OF lote_id ON animales
             BEGIN SELECT RAISE(ABORT, 'Fallo simulado'); END"
        );
        // Que el error llegue como respuesta 500 y no como excepción en la prueba.
        $this->withExceptionHandling();

        $this->mover($animales->all(), $this->loteA)->assertServerError();

        $this->assertNingunoMovido($animales->all());
    }

    // --- Rutas -------------------------------------------------------------

    public function test_sin_sesion_responde_401(): void
    {
        $this->app['auth']->forgetGuards();
        $oveja = Animal::factory()->create();

        $this->comoFrontend()->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(),
            'animales' => [$oveja->id],
            'lote_id' => $this->loteA->id,
        ])->assertUnauthorized();

        $this->assertNingunoMovido([$oveja]);
    }

    public function test_el_historial_no_se_lee_ni_se_borra_por_la_api(): void
    {
        $this->getJson('/api/movimientos-lote')->assertMethodNotAllowed();
        $this->deleteJson('/api/movimientos-lote')->assertMethodNotAllowed();
    }

    /**
     * Ningún animal ha cambiado de lote y no hay ningún movimiento guardado.
     *
     * @param  array<int, Animal>  $animales
     */
    private function assertNingunoMovido(array $animales): void
    {
        foreach ($animales as $animal) {
            $this->assertSame($animal->lote_id, $animal->fresh()->lote_id);
        }

        $this->assertSame(0, MovimientoLote::count());
    }
}
