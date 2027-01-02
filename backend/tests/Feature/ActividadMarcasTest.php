<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\DatosDeConteo;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Las marcas de la actividad (anulada, corregida, no aplicada, borradas).
 *
 * La lista se lee siempre de una en una: así la entrada original y su
 * corrección están en páginas distintas, y la marca tiene que salir igual.
 */
class ActividadMarcasTest extends TestCase
{
    use DatosDeBaja, DatosDeConteo, DatosDeMaterial, FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-11 10:00:00');
        $this->usuario = $this->entrar();
    }

    /**
     * Toda la actividad, en páginas de una entrada.
     *
     * @return list<array<string, mixed>>
     */
    private function leer(): array
    {
        $entradas = [];
        $cursor = null;

        do {
            $pagina = $this->getJson('/api/actividad?'.http_build_query(['cantidad' => 1, 'cursor' => $cursor]))
                ->assertOk()->assertJsonCount(1, 'data');
            $entradas[] = $pagina->json('data.0');
            $cursor = $pagina->json('siguiente');
        } while ($cursor !== null);

        // En una sola página tiene que decir lo mismo
        $this->assertSame($entradas, $this->getJson('/api/actividad?cantidad=100')->json('data'));

        return $entradas;
    }

    /**
     * De la más reciente a la más antigua.
     *
     * @param  list<array{string, string|null}>  $esperadas  tipo y marca
     * @return list<array<string, mixed>> las entradas
     */
    private function assertMarcas(array $esperadas): array
    {
        $entradas = $this->leer();

        $this->assertSame($esperadas, array_map(fn (array $entrada) => [$entrada['tipo'], $entrada['marca']], $entradas));

        return $entradas;
    }

    // --- Bajas ------------------------------------------------------------------

    /** @return string el id de la baja */
    private function darDeBaja(Animal $animal): string
    {
        $datos = $this->datosBaja($animal->id, ['fecha' => '2026-01-05']);
        $this->postJson('/api/bajas', $datos)->assertCreated();
        $this->travel(1)->minutes();

        return $datos['id'];
    }

    private function corregir(string $baja, string $motivo): void
    {
        $this->patchJson("/api/bajas/{$baja}", ['motivo' => $motivo])->assertOk();
        $this->travel(1)->minutes();
    }

    private function anular(string $baja): void
    {
        $this->postJson("/api/bajas/{$baja}/anular")->assertOk();
        $this->travel(1)->minutes();
    }

    public function test_una_baja_corregida_conserva_sus_datos_originales(): void
    {
        $baja = $this->darDeBaja(Animal::factory()->create());
        $this->darDeBaja(Animal::factory()->create());
        $this->corregir($baja, 'sacrificio');

        $entradas = $this->assertMarcas([['baja_corregida', null], ['baja', null], ['baja', 'corregida']]);

        $this->assertSame('venta', $entradas[2]['datos']['motivo']);
        $this->assertSame(
            [['campo' => 'motivo', 'antes' => 'venta', 'despues' => 'sacrificio']],
            $entradas[0]['datos']['cambios'],
        );
    }

    public function test_anulada_gana_a_corregida_y_solo_afecta_a_esa_baja(): void
    {
        $animal = Animal::factory()->create();
        $primera = $this->darDeBaja($animal);
        $this->corregir($primera, 'sacrificio');
        $this->entrar();
        $this->anular($primera);
        // El mismo animal, otra vez de baja
        $segunda = $this->darDeBaja($animal);

        $esperadas = [['baja_anulada', null], ['baja_corregida', 'anulada'], ['baja', 'anulada']];
        $entradas = $this->assertMarcas([['baja', null], ...$esperadas]);
        $this->assertNotSame($entradas[1]['autor']['id'], $entradas[3]['autor']['id']);

        $this->corregir($segunda, 'sacrificio');
        $this->assertMarcas([['baja_corregida', null], ['baja', 'corregida'], ...$esperadas]);
    }

    // --- Conteos ------------------------------------------------------------------

    private function contar(array ...$conteos): void
    {
        $this->postJson('/api/conteos', ['conteos' => $conteos])->assertSuccessful();
    }

    public function test_un_conteo_corregido_en_parte_y_despues_del_todo(): void
    {
        [$a, $b] = [Lote::factory()->create(['nombre' => 'Lote de prueba A']), Lote::factory()->create()];
        $this->contar($this->datosConteo($a, '2026-01-10T20:00:00+01:00', ['adultos' => 9]), $this->datosConteo($b, '2026-01-10T20:00:00+01:00'));
        $this->contar($this->datosConteo($a, '2026-01-10T20:10:00+01:00'));

        $entradas = $this->assertMarcas([['conteo', null], ['conteo', 'corregida_en_parte']]);

        $this->assertSame(1, $entradas[0]['datos']['correcciones']);
        $delA = collect($entradas[1]['datos']['conteos'])->firstWhere('lote.id', $a->id);
        unset($delA['id']);
        $this->assertEquals([
            'lote' => ['id' => $a->id, 'nombre' => 'Lote de prueba A'],
            'adultos' => 9, 'corderos' => null, 'adultos_esperados' => 10, 'vigente' => false,
        ], $delA);

        $this->contar($this->datosConteo($b, '2026-01-10T20:20:00+01:00'));
        $this->assertMarcas([['conteo', null], ['conteo', null], ['conteo', 'corregida']]);
    }

    public function test_un_conteo_que_llega_tarde_nace_corregido_y_otro_dia_no_influye(): void
    {
        $lote = Lote::factory()->create();
        $this->contar($this->datosConteo($lote, '2026-01-10T20:10:00+01:00'));
        $this->contar($this->datosConteo($lote, '2026-01-11T08:00:00+01:00'));
        $this->contar($this->datosConteo($lote, '2026-01-10T20:00:00+01:00'));

        $entradas = $this->assertMarcas([['conteo', null], ['conteo', null], ['conteo', 'corregida']]);

        $this->assertSame('2026-01-10T19:00:00+00:00', $entradas[2]['ordenada_el']);
    }

    public function test_un_lote_corregido_en_el_mismo_envio_no_lleva_marca(): void
    {
        $lote = Lote::factory()->create();
        $this->contar(
            $this->datosConteo($lote, '2026-01-10T20:00:00+01:00', ['adultos' => 9]),
            $this->datosConteo($lote, '2026-01-10T20:05:00+01:00', ['adultos' => 10]),
        );

        $entradas = $this->assertMarcas([['conteo', null]]);

        $this->assertSame([10], array_column($entradas[0]['datos']['conteos'], 'adultos'));
    }

    // --- Material -------------------------------------------------------------------

    public function test_cambios_de_material_no_aplicados_del_todo_o_en_parte(): void
    {
        $material = $this->darDeAlta();
        $this->enviarCambio($material, '12:00', ['cantidad' => 8, 'notas' => 'Nota de prueba'])->assertOk();
        // Llegan después, pero se hicieron antes
        $this->enviarCambio($material, '11:30', ['cantidad' => 5, 'ubicacion' => 'Nave de prueba'])->assertOk();
        $this->enviarCambio($material, '11:00', ['cantidad' => 4])->assertOk();

        $entradas = $this->assertMarcas([
            ['material_edicion', null],
            ['material_edicion', 'no_aplicada_en_parte'],
            ['material_edicion', 'no_aplicada'],
            ['material_alta', null],
        ]);

        $this->assertEqualsCanonicalizing([
            ['campo' => 'cantidad', 'valor_anterior' => 10, 'valor_nuevo' => 8, 'aplicado' => true],
            // Sin el texto de las notas
            ['campo' => 'notas', 'aplicado' => true],
        ], $entradas[0]['datos']['cambios']);
    }

    public function test_lo_que_se_envio_sin_cambiar_no_cuenta_para_la_marca(): void
    {
        $material = $this->darDeAlta();
        $this->enviarCambio($material, '12:00', ['cantidad' => 8])->assertOk();
        // La cantidad no se aplica, pero ya era 8: solo cambia la ubicación
        $this->enviarCambio($material, '11:00', ['cantidad' => 8, 'ubicacion' => 'Nave de prueba'])->assertOk();

        $entradas = $this->assertMarcas([['material_edicion', null], ['material_edicion', null], ['material_alta', null]]);

        $this->assertSame(['ubicacion'], array_column($entradas[1]['datos']['cambios'], 'campo'));
    }

    // --- Fotos --------------------------------------------------------------------

    /**
     * @return list<string> los ids de las fotos
     */
    private function subirTanda(int $cuantas, Animal ...$animales): array
    {
        $tanda = (string) Str::uuid();
        $ids = [];
        foreach ($animales as $animal) {
            foreach (range(1, $cuantas) as $ignorado) {
                $datos = $this->datosFoto(['tanda_id' => $tanda]);
                $this->subirFoto($animal, $datos)->assertCreated();
                $ids[] = $datos['id'];
            }
        }
        $this->travel(1)->minutes();

        return $ids;
    }

    private function borrarFoto(string $id): void
    {
        $this->deleteJson("/api/fotos/{$id}")->assertNoContent();
        $this->travel(1)->minutes();
    }

    public function test_una_foto_borrada_y_despues_todas(): void
    {
        $animal = Animal::factory()->create();
        $fotos = $this->subirTanda(4, $animal);
        // Otra tanda del mismo animal: no le afecta
        $this->subirTanda(1, $animal);

        $this->borrarFoto(array_shift($fotos));
        $entradas = $this->assertMarcas([['foto_borrada', null], ['fotos_anadidas', null], ['fotos_anadidas', 'borradas_en_parte']]);
        $this->assertEquals(['fotos' => 4, 'borradas' => 1, 'fichas' => 1], $entradas[2]['datos']);

        array_map($this->borrarFoto(...), $fotos);
        $entradas = $this->assertMarcas([
            ...array_fill(0, 4, ['foto_borrada', null]), ['fotos_anadidas', null], ['fotos_anadidas', 'borradas'],
        ]);
        $this->assertEquals(['fotos' => 4, 'borradas' => 4, 'fichas' => 1], $entradas[5]['datos']);
        $this->assertSame($animal->codigo_oficial, $entradas[5]['ficha']['nombre']);
    }

    public function test_una_tanda_de_varios_animales_sigue_contandolos_todos(): void
    {
        $fotos = $this->subirTanda(1, ...Animal::factory()->count(3)->create());
        $this->borrarFoto($fotos[0]);

        $entradas = $this->assertMarcas([['foto_borrada', null], ['fotos_anadidas', 'borradas_en_parte']]);

        $this->assertEquals(['fotos' => 3, 'borradas' => 1, 'fichas' => 3], $entradas[1]['datos']);
    }

    public function test_sustituir_una_cara_no_es_borrarla(): void
    {
        $animal = Animal::factory()->create();
        foreach ([1, 2] as $ignorado) {
            $this->subirFoto($animal, $this->datosFoto(['tipo' => 'cara']))->assertCreated();
            $this->travel(1)->minutes();
        }

        $entradas = $this->assertMarcas([['fotos_anadidas', null], ['fotos_anadidas', null]]);

        $this->assertEquals(['fotos' => 1, 'borradas' => 0, 'fichas' => 1], $entradas[1]['datos']);
    }
}
