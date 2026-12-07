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
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * El lote de un animal en el censo: al crearlo, al editarlo, en el listado y
 * en la ficha, con su movimiento en el historial.
 */
class AnimalLoteTest extends TestCase
{
    use DatosDeAnimal, PeticionesDelFrontend, RefreshDatabase;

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
     * @param  array<string, mixed>  $cambios
     */
    private function crear(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/animales', $this->datosAnimal($cambios));
    }

    /**
     * Edita el animal enviando sus mismos datos básicos (mismo código, para
     * no tocar su carpeta de fotos) más los cambios indicados.
     *
     * @param  array<string, mixed>  $cambios
     */
    private function editar(Animal $animal, array $cambios = []): TestResponse
    {
        return $this->putJson(
            "/api/animales/{$animal->id}",
            $this->datosAnimal(['codigo_oficial' => $animal->codigo_oficial, ...$cambios]),
        );
    }

    // --- Alta --------------------------------------------------------------

    public function test_alta_en_un_lote_guarda_su_movimiento_de_entrada(): void
    {
        $respuesta = $this->crear(['lote_id' => $this->loteA->id]);

        $respuesta->assertCreated()
            ->assertJsonPath('data.lote_id', $this->loteA->id)
            ->assertJsonPath('data.lote', [
                'id' => $this->loteA->id,
                'nombre' => 'Lote de prueba A',
                'estado' => 'activo',
            ]);

        $movimiento = MovimientoLote::sole();
        $this->assertSame($respuesta->json('data.id'), $movimiento->animal_id);
        $this->assertNull($movimiento->lote_origen_id);
        $this->assertSame($this->loteA->id, $movimiento->lote_destino_id);
        $this->assertSame($this->usuario->id, $movimiento->creado_por);
    }

    public function test_alta_sin_lote_no_guarda_movimiento(): void
    {
        $this->crear(['lote_id' => null])
            ->assertCreated()
            ->assertJsonPath('data.lote_id', null)
            ->assertJsonPath('data.lote', null);

        $this->crear(['codigo_oficial' => 'ES000000000002'])->assertCreated();

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_alta_con_un_lote_inexistente(): void
    {
        $this->crear(['lote_id' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'El lote elegido no existe.']);

        $this->assertSame(0, Animal::count());
    }

    public function test_alta_en_un_lote_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create();

        $this->crear(['lote_id' => $archivado->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'No se puede asignar un animal a un lote archivado.']);

        $this->assertSame(0, Animal::count());
    }

    public function test_si_falla_el_movimiento_no_se_crea_el_animal(): void
    {
        // Fallo simulado al poner el lote al animal recién creado.
        DB::statement(
            "CREATE TRIGGER fallo_simulado BEFORE UPDATE OF lote_id ON animales
             BEGIN SELECT RAISE(ABORT, 'Fallo simulado'); END"
        );

        $this->crear(['lote_id' => $this->loteA->id])->assertServerError();

        $this->assertSame(0, Animal::count());
        $this->assertSame(0, MovimientoLote::count());
    }

    // --- Edición -----------------------------------------------------------

    public function test_cambiar_de_lote_al_editar(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($oveja, ['lote_id' => $this->loteB->id])
            ->assertOk()
            ->assertJsonPath('data.lote_id', $this->loteB->id)
            ->assertJsonPath('data.lote.nombre', 'Lote de prueba B');

        $movimiento = MovimientoLote::sole();
        $this->assertSame($this->loteA->id, $movimiento->lote_origen_id);
        $this->assertSame($this->loteB->id, $movimiento->lote_destino_id);
        $this->assertSame($this->usuario->id, $movimiento->creado_por);
    }

    public function test_sacar_del_lote_al_editar(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($oveja, ['lote_id' => null])
            ->assertOk()
            ->assertJsonPath('data.lote_id', null)
            ->assertJsonPath('data.lote', null);

        $this->assertNull($oveja->fresh()->lote_id);
        $this->assertNull(MovimientoLote::sole()->lote_destino_id);
    }

    public function test_sin_enviar_el_lote_conserva_el_suyo(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        // datosAnimal() no incluye lote_id.
        $this->editar($oveja, ['raza' => 'Raza de prueba'])
            ->assertOk()
            ->assertJsonPath('data.lote_id', $this->loteA->id);

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_enviar_el_mismo_lote_no_guarda_movimiento(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($oveja, ['lote_id' => $this->loteA->id, 'raza' => 'Raza de prueba'])->assertOk();

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_no_se_pasa_a_un_lote_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($oveja, ['lote_id' => $archivado->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'No se puede asignar un animal a un lote archivado.']);

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
    }

    public function test_una_baja_en_un_lote_archivado_se_edita_si_no_cambia_el_lote(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $deBaja = Animal::factory()->deBaja()->enLote($archivado)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($deBaja, ['lote_id' => $archivado->id, 'raza' => 'Raza de prueba'])
            ->assertOk()
            ->assertJsonPath('data.raza', 'Raza de prueba')
            ->assertJsonPath('data.lote.estado', 'archivado');

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_una_baja_no_cambia_de_lote(): void
    {
        $deBaja = Animal::factory()->deBaja()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($deBaja, ['lote_id' => $this->loteB->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'Un animal de baja no se puede cambiar de lote.']);

        $this->editar($deBaja, ['lote_id' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'Un animal de baja no se puede cambiar de lote.']);

        $this->assertSame($this->loteA->id, $deBaja->fresh()->lote_id);
    }

    public function test_si_otro_campo_falla_no_cambia_el_lote(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);

        $this->editar($oveja, ['lote_id' => $this->loteB->id, 'fecha_nacimiento' => now()->addDay()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_nacimiento']);

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    // --- Listado y ficha ---------------------------------------------------

    public function test_el_listado_lleva_el_id_del_lote_sin_sus_datos(): void
    {
        Animal::factory()->enLote($this->loteA)->create(['codigo_oficial' => 'ES000000000001']);
        Animal::factory()->create(['codigo_oficial' => 'ES000000000002']);

        $respuesta = $this->getJson('/api/animales')->assertOk();

        $respuesta->assertJsonPath('data.0.lote_id', $this->loteA->id)
            ->assertJsonPath('data.1.lote_id', null)
            ->assertJsonMissingPath('data.0.lote');
    }

    public function test_la_ficha_lleva_el_lote(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create();

        $this->getJson("/api/animales/{$oveja->id}")
            ->assertOk()
            ->assertJsonPath('data.lote', [
                'id' => $this->loteA->id,
                'nombre' => 'Lote de prueba A',
                'estado' => 'activo',
            ]);
    }

    public function test_la_ficha_sin_lote(): void
    {
        $oveja = Animal::factory()->create();

        $this->getJson("/api/animales/{$oveja->id}")
            ->assertOk()
            ->assertJsonPath('data.lote_id', null)
            ->assertJsonPath('data.lote', null);
    }
}
