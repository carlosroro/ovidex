<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\RegistroActividad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Soporte\ComprobarActividad;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\FilasDeCarga;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * La entrada que deja cada operación con animales y lotes, hecha por la API:
 * una acción de la persona es una sola entrada, aunque por dentro use varios
 * servicios.
 */
class ActividadCensoTest extends TestCase
{
    use ComprobarActividad, DatosDeAnimal, DatosDeBaja, DatosDeLote, FilasDeCarga, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Lote $loteA;

    private Lote $loteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
        // Las factorías no pasan por los servicios: no dejan actividad.
        $this->loteA = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        $this->loteB = Lote::factory()->create(['nombre' => 'Lote de prueba B']);
    }

    // --- Alta ---------------------------------------------------------------

    public function test_alta_sin_lote(): void
    {
        $datos = $this->datosAnimal();

        $this->postJson('/api/animales', $datos)->assertCreated();

        $this->assertUnicaActividad(TipoActividad::AnimalAlta, $this->usuario, Animal::sole(), null, $datos['id']);
    }

    public function test_alta_con_lote_es_solo_el_alta(): void
    {
        $datos = $this->datosAnimal(['lote_id' => $this->loteA->id]);

        $this->postJson('/api/animales', $datos)->assertCreated();

        $this->assertSame(1, MovimientoLote::count());
        $this->assertUnicaActividad(
            TipoActividad::AnimalAlta, $this->usuario, Animal::sole(), ['lote_id' => $this->loteA->id], $datos['id'],
        );
    }

    public function test_alta_historica_es_solo_el_alta(): void
    {
        $baja = $this->datosBaja(null, ['motivo' => 'muerte', 'causa' => 'vejez']);
        unset($baja['animal_id']);
        $datos = $this->datosAnimal(['baja' => $baja]);

        $this->postJson('/api/animales', $datos)->assertCreated();

        $this->assertSame(1, Baja::count());
        $this->assertUnicaActividad(
            TipoActividad::AnimalAltaHistorica, $this->usuario, Animal::sole(), ['motivo' => 'muerte'], $datos['id'],
        );
    }

    public function test_un_alta_enviada_dos_veces_o_no_valida_no_deja_otra_entrada(): void
    {
        $datos = $this->datosAnimal();
        $this->postJson('/api/animales', $datos)->assertCreated();

        $this->postJson('/api/animales', $datos)->assertUnprocessable();
        $this->postJson('/api/animales', $this->datosAnimal(['sexo' => 'otro']))->assertUnprocessable();

        $this->assertSame(1, Actividad::count());
    }

    // --- Edición --------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $campos
     */
    private function editar(Animal $animal, array $campos): TestResponse
    {
        return $this->patchJson("/api/animales/{$animal->id}", $campos);
    }

    public function test_editar_la_raza_y_el_lote_a_la_vez_es_una_sola_entrada(): void
    {
        $animal = Animal::factory()->enLote($this->loteA)->create(['raza' => 'Raza de prueba A']);

        $this->editar($animal, ['raza' => 'Raza de prueba B', 'lote_id' => $this->loteB->id])->assertOk();

        $this->assertSame(1, MovimientoLote::count());
        $this->assertUnicaActividad(TipoActividad::AnimalEdicion, $this->usuario, $animal, ['cambios' => [
            ['campo' => 'raza', 'antes' => 'Raza de prueba A', 'despues' => 'Raza de prueba B'],
            ['campo' => 'lote_id', 'antes' => $this->loteA->id, 'despues' => $this->loteB->id],
        ]]);
    }

    public function test_cambiar_solo_el_lote_desde_la_ficha_es_una_edicion(): void
    {
        $animal = Animal::factory()->enLote($this->loteA)->create();

        $this->editar($animal, ['lote_id' => null])->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalEdicion, $this->usuario, $animal, ['cambios' => [
            ['campo' => 'lote_id', 'antes' => $this->loteA->id, 'despues' => null],
        ]]);
    }

    public function test_editar_las_notas_no_guarda_su_contenido(): void
    {
        $animal = Animal::factory()->create(['notas' => 'Texto anterior']);

        $this->editar($animal, ['notas' => 'Texto nuevo'])->assertOk();

        $this->assertUnicaActividad(
            TipoActividad::AnimalEdicion, $this->usuario, $animal, ['cambios' => [['campo' => 'notas']]],
        );
    }

    public function test_guardar_sin_cambiar_nada_no_deja_entrada(): void
    {
        $animal = Animal::factory()->comprada()->enLote($this->loteA)->create(['raza' => 'Raza de prueba A']);

        $this->editar($animal, [])->assertOk();
        $this->editar($animal, ['raza' => ' Raza de prueba A ', 'lote_id' => $this->loteA->id])->assertOk();

        $this->assertSinActividad();
    }

    public function test_al_enviar_solo_el_sexo_consta_el_reproductor_que_se_quita(): void
    {
        $carnero = Animal::factory()->reproductor()->create();

        $this->editar($carnero, ['sexo' => 'hembra'])->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalEdicion, $this->usuario, $carnero, ['cambios' => [
            ['campo' => 'sexo', 'antes' => 'macho', 'despues' => 'hembra'],
            ['campo' => 'reproductor', 'antes' => true, 'despues' => false],
        ]]);
    }

    public function test_al_enviar_solo_el_origen_consta_la_compra_que_se_vacia(): void
    {
        $animal = Animal::factory()->comprada()->create([
            'fecha_nacimiento' => '2021-03-14',
            'fecha_compra' => '2022-01-01',
            'precision_compra' => 'mes',
        ]);

        $this->editar($animal, ['origen' => 'nacida'])->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalEdicion, $this->usuario, $animal, ['cambios' => [
            ['campo' => 'origen', 'antes' => 'comprada', 'despues' => 'nacida'],
            ['campo' => 'fecha_compra', 'antes' => ['fecha' => '2022-01-01', 'precision' => 'mes'], 'despues' => null],
            ['campo' => 'procedencia', 'antes' => 'Procedencia de prueba', 'despues' => null],
        ]]);
    }

    public function test_con_un_formulario_antiguo_cada_entrada_tiene_solo_lo_suyo(): void
    {
        $animal = Animal::factory()->create(['raza' => 'Raza de prueba A']);
        $this->editar($animal, ['raza' => 'Raza de prueba B'])->assertOk();
        $this->assertSame(['raza'], array_keys($this->cambiosRegistrados()));

        $segunda = $this->entrar();
        $this->editar($animal, ['notas' => 'Notas de prueba'])->assertOk();

        $suya = Actividad::where('creado_por', $segunda->id)->sole();
        $this->assertSame([['campo' => 'notas']], $suya->datos['cambios']);
        $this->assertSame(2, Actividad::count());
    }

    public function test_si_no_se_puede_registrar_no_se_edita_ni_se_renombra_la_carpeta(): void
    {
        $disco = Storage::fake('fotos');
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
        $disco->put($animal->carpetaFotos().'/prueba.jpg', 'x');

        $this->mock(RegistroActividad::class)->shouldReceive('registrar')->andThrow(new RuntimeException('Fallo de prueba'));
        $this->editar($animal, ['codigo_oficial' => 'ES000000000002'])->assertServerError();

        $this->assertSame('ES000000000001', $animal->fresh()->codigo_oficial);
        $disco->assertExists('ovejas/ES000000000001/prueba.jpg');
    }

    // --- Mover ------------------------------------------------------------------

    /**
     * @param  array<int, string>  $ids
     */
    private function mover(array $ids, ?Lote $destino, ?string $operacion = null): TestResponse
    {
        return $this->postJson('/api/movimientos-lote', [
            'operacion_id' => $operacion ?? (string) Str::uuid(),
            'animales' => $ids,
            'lote_id' => $destino?->id,
        ]);
    }

    public function test_mover_40_cuando_5_ya_estaban_es_una_entrada_con_35(): void
    {
        $yaEstaban = Animal::factory()->count(5)->enLote($this->loteA)->create();
        $deB = Animal::factory()->count(35)->enLote($this->loteB)->create();
        $operacion = (string) Str::uuid();

        $this->mover([...$yaEstaban->modelKeys(), ...$deB->modelKeys()], $this->loteA, $operacion)
            ->assertOk()
            ->assertJsonPath('movidos', 35);

        $this->assertSame(35, MovimientoLote::count());
        $this->assertUnicaActividad(TipoActividad::AnimalesMovidos, $this->usuario, $this->loteA, [
            'cantidad' => 35,
            'lote_destino_id' => $this->loteA->id,
            'lote_origen_id' => $this->loteB->id,
        ], $operacion);
    }

    public function test_si_vienen_de_lotes_distintos_no_consta_el_origen(): void
    {
        $deB = Animal::factory()->enLote($this->loteB)->create();
        $sinLote = Animal::factory()->create();

        $this->mover([$deB->id, $sinLote->id], $this->loteA)->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalesMovidos, $this->usuario, $this->loteA, [
            'cantidad' => 2,
            'lote_destino_id' => $this->loteA->id,
        ]);
    }

    public function test_si_solo_cambia_uno_la_ficha_es_ese_animal(): void
    {
        $yaEstaba = Animal::factory()->enLote($this->loteA)->create();
        $nuevo = Animal::factory()->create();

        $this->mover([$yaEstaba->id, $nuevo->id], $this->loteA)->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalesMovidos, $this->usuario, $nuevo, [
            'cantidad' => 1,
            'lote_destino_id' => $this->loteA->id,
        ]);
    }

    public function test_sacar_un_grupo_de_su_lote(): void
    {
        $animales = Animal::factory()->count(5)->enLote($this->loteA)->create();

        $this->mover($animales->modelKeys(), null)->assertOk();

        $this->assertUnicaActividad(TipoActividad::AnimalesMovidos, $this->usuario, null, [
            'cantidad' => 5,
            'lote_destino_id' => null,
            'lote_origen_id' => $this->loteA->id,
        ]);
    }

    public function test_mover_sin_que_cambie_ninguno_o_con_error_no_deja_entrada(): void
    {
        $enA = Animal::factory()->count(2)->enLote($this->loteA)->create();
        $deBaja = Animal::factory()->deBaja()->create();

        $this->mover($enA->modelKeys(), $this->loteA)->assertOk();
        $this->mover([...$enA->modelKeys(), $deBaja->id], $this->loteB)->assertUnprocessable();

        $this->assertSinActividad();
    }

    public function test_un_movimiento_enviado_dos_veces_deja_una_entrada(): void
    {
        $animal = Animal::factory()->create();
        $operacion = (string) Str::uuid();

        $this->mover([$animal->id], $this->loteA, $operacion)->assertOk();
        $this->mover([$animal->id], $this->loteA, $operacion)->assertUnprocessable();

        $this->assertSame(1, Actividad::count());
    }

    // --- Lotes ----------------------------------------------------------------------

    public function test_crear_un_lote(): void
    {
        $datos = $this->datosLote(['nombre' => 'Lote de prueba C']);

        $this->postJson('/api/lotes', $datos)->assertCreated();

        $this->assertUnicaActividad(
            TipoActividad::LoteAlta, $this->usuario, Lote::findOrFail($datos['id']), null, $datos['id'],
        );
    }

    public function test_editar_un_lote(): void
    {
        $this->patchJson("/api/lotes/{$this->loteA->id}", [
            'nombre' => 'Lote de prueba Z', 'cuenta_corderos' => true, 'notas' => 'Notas de prueba',
        ])->assertOk();

        $this->assertUnicaActividad(TipoActividad::LoteEdicion, $this->usuario, $this->loteA, ['cambios' => [
            ['campo' => 'nombre', 'antes' => 'Lote de prueba A', 'despues' => 'Lote de prueba Z'],
            ['campo' => 'notas'],
            ['campo' => 'cuenta_corderos', 'antes' => false, 'despues' => true],
        ]]);
    }

    public function test_archivar_un_lote_y_repetirlo(): void
    {
        $this->postJson("/api/lotes/{$this->loteA->id}/archivar")->assertOk();
        $this->postJson("/api/lotes/{$this->loteA->id}/archivar")->assertOk();

        $this->assertUnicaActividad(TipoActividad::LoteArchivado, $this->usuario, $this->loteA, null);
    }

    public function test_reactivar_un_lote_y_repetirlo(): void
    {
        $archivado = Lote::factory()->archivado()->create();

        $this->postJson("/api/lotes/{$archivado->id}/reactivar")->assertOk();
        $this->postJson("/api/lotes/{$archivado->id}/reactivar")->assertOk();

        $this->assertUnicaActividad(TipoActividad::LoteReactivado, $this->usuario, $archivado, null);
    }

    public function test_lo_que_no_cambia_un_lote_no_deja_entrada(): void
    {
        Animal::factory()->enLote($this->loteA)->create();

        $this->patchJson("/api/lotes/{$this->loteA->id}", ['nombre' => 'Lote de prueba A'])->assertOk();
        $this->postJson("/api/lotes/{$this->loteA->id}/reactivar")->assertOk();
        $this->postJson("/api/lotes/{$this->loteA->id}/archivar")->assertUnprocessable();
        $this->postJson('/api/lotes', $this->datosLote(['nombre' => 'Lote de prueba B']))->assertUnprocessable();

        $this->assertSinActividad();
    }

    // --- Carga desde una hoja de cálculo ------------------------------------------------

    public function test_una_carga_con_de_todo_es_una_sola_entrada(): void
    {
        // Dos filas ya están en el censo: se omiten
        foreach ([5, 6] as $numero) {
            Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado($numero)]);
        }

        $this->postJson('/api/carga-censo/importar', ['filas' => [
            $this->fila(2, ['Lote' => 'Lote de prueba A', 'Madre' => $this->crotal(2)]),
            $this->fila(3, ['Lote' => 'Lote de prueba B']),
            $this->fila(4),
            $this->filaHistorica(5),
            $this->fila(6),
            $this->filaHistorica(7),
        ]])
            ->assertCreated()
            ->assertExactJson(['creados' => 4, 'activos' => 3, 'bajas' => 1, 'omitidos' => 2]);

        // Sí ha habido movimientos y una baja, pero sin entrada propia
        $this->assertSame(2, MovimientoLote::count());
        $this->assertSame(1, Baja::count());
        $this->assertUnicaActividad(
            TipoActividad::CensoCargado, $this->usuario, null, ['creados' => 4, 'activos' => 3, 'bajas' => 1],
        );
    }

    public function test_una_carga_en_la_que_todo_existia_no_deja_entrada(): void
    {
        foreach ([1, 2] as $numero) {
            Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado($numero)]);
        }

        $this->postJson('/api/carga-censo/importar', ['filas' => [
            $this->fila(2, ['Lote' => 'Lote de prueba A']),
            $this->filaHistorica(3),
        ]])->assertOk()->assertJsonPath('omitidos', 2);

        $this->assertSinActividad();
    }

    public function test_validar_una_carga_o_cargar_con_errores_no_deja_entrada(): void
    {
        $this->postJson('/api/carga-censo/validar', ['filas' => [$this->fila(2)]])->assertOk();
        $this->postJson('/api/carga-censo/importar', [
            'filas' => [$this->fila(2), $this->fila(3, ['Sexo' => 'Cordero'])],
        ])->assertUnprocessable();

        $this->assertSinActividad();
    }
}
