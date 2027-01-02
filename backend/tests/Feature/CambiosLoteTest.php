<?php

namespace Tests\Feature;

use App\Enums\EstadoLote;
use App\Exceptions\CambioLoteNoPermitido;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\CambiosLote;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Servicio CambiosLote: mover animales (con su historial), sacarlos de su
 * lote, reglas (lote archivado, animal de baja o inexistente), deshacer todo
 * ante un fallo, archivar y reactivar.
 */
class CambiosLoteTest extends TestCase
{
    use RefreshDatabase;

    private CambiosLote $cambios;

    private User $usuario;

    private Lote $loteA;

    private Lote $loteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cambios = app(CambiosLote::class);
        $this->usuario = User::factory()->create();
        $this->loteA = Lote::factory()->create(['nombre' => 'Lote prueba A']);
        $this->loteB = Lote::factory()->create(['nombre' => 'Lote prueba B']);

        // Fecha y hora "actuales" fijas durante la prueba.
        $this->travelTo('2026-12-07 10:00:00');
    }

    /**
     * Llama a mover() con un identificador de operación nuevo.
     *
     * @param  array<int, Animal>  $animales
     */
    private function mover(array $animales, ?Lote $destino, ?string $operacionId = null): int
    {
        return $this->cambios->mover(
            array_map(fn (Animal $animal) => $animal->id, $animales),
            $destino,
            $this->usuario,
            $operacionId ?? (string) Str::uuid(),
        );
    }

    // --- Mover -------------------------------------------------------------

    public function test_mover_animales_sin_lote_guarda_su_movimiento(): void
    {
        $oveja = Animal::factory()->create();
        $carnero = Animal::factory()->reproductor()->create();
        $operacion = (string) Str::uuid();

        $movidos = $this->mover([$oveja, $carnero], $this->loteA, $operacion);

        $this->assertSame(2, $movidos);
        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
        $this->assertSame($this->loteA->id, $carnero->fresh()->lote_id);

        $movimiento = MovimientoLote::where('animal_id', $oveja->id)->sole();
        $this->assertSame($operacion, $movimiento->operacion_id);
        $this->assertNull($movimiento->lote_origen_id);
        $this->assertSame($this->loteA->id, $movimiento->lote_destino_id);
        $this->assertSame($this->usuario->id, $movimiento->creado_por);
        $this->assertSame('2026-12-07 10:00:00', $movimiento->movido_el->format('Y-m-d H:i:s'));

        // Los dos movimientos pertenecen a la misma operación.
        $this->assertSame(2, MovimientoLote::where('operacion_id', $operacion)->count());
    }

    public function test_mover_de_un_lote_a_otro_guarda_el_origen(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create();

        $this->mover([$oveja], $this->loteB);

        $this->assertSame($this->loteB->id, $oveja->fresh()->lote_id);

        $movimiento = MovimientoLote::where('animal_id', $oveja->id)->sole();
        $this->assertSame($this->loteA->id, $movimiento->lote_origen_id);
        $this->assertSame($this->loteB->id, $movimiento->lote_destino_id);
    }

    public function test_sacar_de_su_lote_a_animales_de_lotes_distintos(): void
    {
        $deA = Animal::factory()->enLote($this->loteA)->create();
        $deB = Animal::factory()->enLote($this->loteB)->create();

        $movidos = $this->mover([$deA, $deB], null);

        $this->assertSame(2, $movidos);
        $this->assertNull($deA->fresh()->lote_id);
        $this->assertNull($deB->fresh()->lote_id);

        // Cada movimiento guarda su propio lote de origen.
        $this->assertSame($this->loteA->id, MovimientoLote::where('animal_id', $deA->id)->sole()->lote_origen_id);
        $this->assertSame($this->loteB->id, MovimientoLote::where('animal_id', $deB->id)->sole()->lote_origen_id);
        $this->assertSame(0, MovimientoLote::whereNotNull('lote_destino_id')->count());
    }

    public function test_el_animal_movido_queda_modificado_por_el_usuario(): void
    {
        $otro = User::factory()->create();
        $oveja = Animal::factory()->create(['creado_por' => $otro->id, 'modificado_por' => $otro->id]);

        $this->mover([$oveja], $this->loteA);

        $oveja->refresh();
        $this->assertSame($otro->id, $oveja->creado_por);
        $this->assertSame($this->usuario->id, $oveja->modificado_por);
    }

    public function test_el_que_ya_esta_en_el_destino_no_cambia_ni_genera_movimiento(): void
    {
        $yaEnA = Animal::factory()->enLote($this->loteA)->create(['modificado_por' => null]);
        $sinLote = Animal::factory()->create();
        $deB = Animal::factory()->enLote($this->loteB)->create();

        $movidos = $this->mover([$yaEnA, $sinLote, $deB], $this->loteA);

        $this->assertSame(2, $movidos);
        $this->assertSame(0, MovimientoLote::where('animal_id', $yaEnA->id)->count());
        $this->assertSame(2, MovimientoLote::count());

        // El que no cambia tampoco se marca como modificado.
        $this->assertNull($yaEnA->fresh()->modificado_por);
    }

    public function test_si_todos_estan_ya_en_el_destino_no_hace_nada(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create();

        $this->assertSame(0, $this->mover([$oveja], $this->loteA));
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_sacar_de_su_lote_a_uno_sin_lote_no_hace_nada(): void
    {
        $sinLote = Animal::factory()->create();

        $this->assertSame(0, $this->mover([$sinLote], null));
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_un_animal_repetido_en_la_lista_se_mueve_una_vez(): void
    {
        $oveja = Animal::factory()->create();

        $movidos = $this->mover([$oveja, $oveja], $this->loteA);

        $this->assertSame(1, $movidos);
        $this->assertSame(1, MovimientoLote::count());
    }

    // --- Reglas ------------------------------------------------------------

    public function test_no_se_mueve_a_un_lote_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $oveja = Animal::factory()->enLote($this->loteA)->create();

        try {
            $this->mover([$oveja], $archivado);
            $this->fail('Se esperaba CambioLoteNoPermitido');
        } catch (CambioLoteNoPermitido $error) {
            $this->assertSame('lote_id', $error->campo);
            $this->assertSame('No se puede asignar un animal a un lote archivado.', $error->getMessage());
        }

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_se_comprueba_el_estado_actual_del_lote_no_el_del_objeto_recibido(): void
    {
        // El objeto se leyó cuando el lote estaba activo; después otra
        // persona lo archivó. El servicio lo vuelve a leer y lo detecta.
        $loteLeidoAntes = Lote::find($this->loteA->id);
        Lote::whereKey($this->loteA->id)->update(['estado' => EstadoLote::Archivado]);
        $oveja = Animal::factory()->create();

        $this->expectException(CambioLoteNoPermitido::class);

        $this->mover([$oveja], $loteLeidoAntes);
    }

    public function test_si_un_animal_esta_de_baja_no_se_mueve_ninguno(): void
    {
        $activa = Animal::factory()->create();
        $deBaja = Animal::factory()->deBaja()->create();

        try {
            $this->mover([$activa, $deBaja], $this->loteA);
            $this->fail('Se esperaba CambioLoteNoPermitido');
        } catch (CambioLoteNoPermitido $error) {
            $this->assertSame('animales', $error->campo);
            $this->assertSame('Un animal de baja no se puede cambiar de lote.', $error->getMessage());
        }

        $this->assertNull($activa->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_si_un_animal_no_existe_no_se_mueve_ninguno(): void
    {
        $oveja = Animal::factory()->create();

        try {
            $this->cambios->mover(
                [$oveja->id, (string) Str::uuid()],
                $this->loteA,
                $this->usuario,
                (string) Str::uuid(),
            );
            $this->fail('Se esperaba CambioLoteNoPermitido');
        } catch (CambioLoteNoPermitido $error) {
            $this->assertSame('animales', $error->campo);
        }

        $this->assertNull($oveja->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_si_falla_una_escritura_se_deshace_todo(): void
    {
        $oveja = Animal::factory()->enLote($this->loteA)->create();
        $carnero = Animal::factory()->reproductor()->create();

        // Fallo simulado: una regla de SQLite (trigger) que hace fallar
        // cualquier cambio de lote en "animales". El servicio guarda antes
        // los movimientos, así que la prueba comprueba que también se
        // deshacen.
        DB::statement(
            "CREATE TRIGGER fallo_simulado BEFORE UPDATE OF lote_id ON animales
             BEGIN SELECT RAISE(ABORT, 'Fallo simulado'); END"
        );

        try {
            $this->mover([$oveja, $carnero], $this->loteB);
            $this->fail('Se esperaba QueryException');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Fallo simulado', $error->getMessage());
        }

        $this->assertSame($this->loteA->id, $oveja->fresh()->lote_id);
        $this->assertNull($carnero->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    // --- Archivar y reactivar ----------------------------------------------

    public function test_archivar_un_lote_vacio(): void
    {
        $lote = $this->cambios->archivar($this->loteA, $this->usuario);

        $this->assertSame(EstadoLote::Archivado, $lote->estado);
        $this->assertSame(EstadoLote::Archivado, $this->loteA->fresh()->estado);
        $this->assertSame($this->usuario->id, $this->loteA->fresh()->modificado_por);
    }

    public function test_no_se_archiva_un_lote_con_animales_activos(): void
    {
        Animal::factory()->enLote($this->loteA)->create();

        try {
            $this->cambios->archivar($this->loteA, $this->usuario);
            $this->fail('Se esperaba CambioLoteNoPermitido');
        } catch (CambioLoteNoPermitido $error) {
            $this->assertNull($error->campo);
            $this->assertSame('No se puede archivar un lote con animales activos.', $error->getMessage());
        }

        $this->assertSame(EstadoLote::Activo, $this->loteA->fresh()->estado);
    }

    public function test_se_archiva_un_lote_con_solo_animales_de_baja(): void
    {
        $deBaja = Animal::factory()->enLote($this->loteA)->deBaja()->create();

        $this->cambios->archivar($this->loteA, $this->usuario);

        $this->assertSame(EstadoLote::Archivado, $this->loteA->fresh()->estado);
        // El animal de baja conserva su lote.
        $this->assertSame($this->loteA->id, $deBaja->fresh()->lote_id);
    }

    public function test_archivar_uno_ya_archivado_no_cambia_nada(): void
    {
        $otro = User::factory()->create();
        $archivado = Lote::factory()->archivado()->create(['modificado_por' => $otro->id]);

        $lote = $this->cambios->archivar($archivado, $this->usuario);

        $this->assertSame(EstadoLote::Archivado, $lote->estado);
        $this->assertSame($otro->id, $archivado->fresh()->modificado_por);
    }

    public function test_reactivar_un_lote_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create();

        $lote = $this->cambios->reactivar($archivado, $this->usuario);

        $this->assertSame(EstadoLote::Activo, $lote->estado);
        $this->assertSame(EstadoLote::Activo, $archivado->fresh()->estado);
        $this->assertSame($this->usuario->id, $archivado->fresh()->modificado_por);
    }

    public function test_reactivar_uno_activo_no_cambia_nada(): void
    {
        $lote = $this->cambios->reactivar($this->loteA, $this->usuario);

        $this->assertSame(EstadoLote::Activo, $lote->estado);
        $this->assertNull($this->loteA->fresh()->modificado_por);
    }

    public function test_tras_reactivar_se_pueden_asignar_animales(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $oveja = Animal::factory()->create();

        $this->cambios->reactivar($archivado, $this->usuario);

        $this->assertSame(1, $this->mover([$oveja], $archivado));
        $this->assertSame($archivado->id, $oveja->fresh()->lote_id);
    }
}
