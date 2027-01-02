<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\Material;
use App\Models\User;
use App\Servicios\RegistroActividad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\DatosDeConteo;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\FilasDeCarga;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * GET /api/actividad: el orden, las páginas, lo que lleva cada entrada y el
 * número de consultas. Las marcas están en ActividadMarcasTest.
 */
class ActividadConsultaTest extends TestCase
{
    use DatosDeAnimal, DatosDeBaja, DatosDeConteo, DatosDeLote, DatosDeMaterial, FilasDeCarga, FotosDePrueba;
    use PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-11 10:00:00');
        $this->usuario = $this->entrar();
    }

    /** Una entrada cualquiera hecha a esa hora. Con $id se elige su UUID. */
    private function entrada(string $hora, ?string $id = null): string
    {
        $entrada = DB::transaction(fn () => app(RegistroActividad::class)->registrar(
            TipoActividad::CensoCargado,
            $this->usuario,
            datos: ['creados' => 1, 'activos' => 1, 'bajas' => 0],
            hechaEl: now()->parse($hora),
        ));

        if ($id !== null) {
            Actividad::whereKey($entrada->id)->update(['id' => $id]);
        }

        return $id ?? $entrada->id;
    }

    /**
     * Pide una página.
     *
     * @return array{list<string>, string|null} los ids y el cursor siguiente
     */
    private function pagina(int $cantidad, ?string $cursor = null): array
    {
        $respuesta = $this->getJson('/api/actividad?'.http_build_query(['cantidad' => $cantidad, 'cursor' => $cursor]))
            ->assertOk();

        return [$respuesta->json('data.*.id'), $respuesta->json('siguiente')];
    }

    /**
     * Pulsa "Ver más" hasta el final.
     *
     * @return list<string>
     */
    private function resto(int $cantidad, ?string $cursor): array
    {
        $ids = [];
        while ($cursor !== null) {
            [$mas, $cursor] = $this->pagina($cantidad, $cursor);
            $ids = [...$ids, ...$mas];
        }

        return $ids;
    }

    // --- Páginas ----------------------------------------------------------------

    public function test_sin_entradas(): void
    {
        $this->getJson('/api/actividad')->assertOk()->assertExactJson(['data' => [], 'siguiente' => null]);
    }

    public function test_por_defecto_son_las_20_mas_recientes(): void
    {
        $ids = array_map(fn (int $minuto) => $this->entrada("2026-01-10 08:{$minuto}:00"), range(10, 59));
        $esperadas = array_reverse($ids);

        $respuesta = $this->getJson('/api/actividad')->assertOk();

        $this->assertSame(array_slice($esperadas, 0, 20), $respuesta->json('data.*.id'));
        $this->assertSame(array_slice($esperadas, 20), $this->resto(20, $respuesta->json('siguiente')));
    }

    public function test_si_la_ultima_pagina_esta_completa_tampoco_trae_cursor(): void
    {
        foreach (range(1, 4) as $hora) {
            $this->entrada("2026-01-10 0{$hora}:00:00");
        }

        [, $cursor] = $this->pagina(2);
        [$ids, $cursor] = $this->pagina(2, $cursor);

        $this->assertCount(2, $ids);
        $this->assertNull($cursor);
    }

    public function test_varias_con_la_misma_hora_exacta_no_se_repiten_ni_se_saltan(): void
    {
        $antes = $this->entrada('2026-01-10 07:59:59');
        $iguales = array_map(fn () => $this->entrada('2026-01-10 08:00:00'), range(1, 9));
        $despues = $this->entrada('2026-01-10 08:00:01');
        // Entre iguales, por id de mayor a menor
        rsort($iguales);

        foreach ([1, 2, 3, 4] as $cantidad) {
            [$ids, $cursor] = $this->pagina($cantidad);

            $this->assertSame([$despues, ...$iguales, $antes], [...$ids, ...$this->resto($cantidad, $cursor)]);
        }
    }

    public function test_una_entrada_nueva_entre_dos_paginas_no_mueve_las_demas(): void
    {
        [$c, $b, $a] = [$this->entrada('2026-01-10 08:00:00'), $this->entrada('2026-01-10 09:00:00'), $this->entrada('2026-01-10 10:00:00')];
        [$ids, $cursor] = $this->pagina(2);
        $this->assertSame([$a, $b], $ids);

        $nueva = $this->entrada('2026-01-11 10:00:00');

        // Con números de página, aquí volvería a salir $b
        $this->assertSame([$c], $this->resto(2, $cursor));
        $this->assertSame([$nueva, $a], $this->pagina(2)[0]);
    }

    /**
     * Una que llega tarde ocupa el sitio de cuando se hizo. Si cae en lo que
     * falta por leer, sale al llegar a ella; si cae en lo ya leído, no sale
     * hasta que se vuelve a pedir la lista. En los dos casos, las demás salen
     * una sola vez.
     */
    #[DataProvider('horasDeLaQueLlegaTarde')]
    public function test_una_que_llega_tarde_entre_dos_paginas(string $hora, bool $seVeAlSeguir, int $sitio): void
    {
        $ids = array_map(fn (int $h) => $this->entrada("2026-01-10 {$h}:00:00"), [20, 18, 16, 14, 12]);
        [$leidas, $cursor] = $this->pagina(2);
        $this->assertSame(array_slice($ids, 0, 2), $leidas);

        $tarde = $this->entrada($hora);
        $conLaTardia = [...array_slice($ids, 0, $sitio), $tarde, ...array_slice($ids, $sitio)];

        $this->assertSame(
            $seVeAlSeguir ? $conLaTardia : $ids,
            [...$leidas, ...$this->resto(2, $cursor)],
        );
        $this->assertSame($conLaTardia, $this->pagina(10)[0], 'Al actualizar sale siempre, en su sitio.');
    }

    /**
     * @return array<string, array{string, bool, int}>
     */
    public static function horasDeLaQueLlegaTarde(): array
    {
        return [
            'en lo que falta por leer' => ['2026-01-10 15:00:00', true, 3],
            'la más antigua de todas' => ['2025-12-01 08:00:00', true, 5],
            'en lo ya leído' => ['2026-01-10 19:00:00', false, 1],
        ];
    }

    public function test_una_que_llega_con_la_misma_hora_que_la_ultima_leida(): void
    {
        $hora = '2026-01-10 08:00:00';
        $uuid = fn (int $n) => "00000000-0000-4000-8000-00000000000{$n}";
        foreach ([2, 4, 6] as $n) {
            $this->entrada($hora, $uuid($n));
        }
        [$leidas, $cursor] = $this->pagina(2);
        $this->assertSame([$uuid(6), $uuid(4)], $leidas);

        // Una queda por encima de la última leída y la otra, por debajo
        $this->entrada($hora, $uuid(5));
        $this->entrada($hora, $uuid(3));

        $this->assertSame([$uuid(3), $uuid(2)], $this->resto(2, $cursor));
        $this->assertSame(array_map($uuid, [6, 5, 4, 3, 2]), $this->pagina(10)[0]);
    }

    // --- Petición -----------------------------------------------------------------

    public function test_sin_sesion_y_solo_lectura(): void
    {
        $this->postJson('/api/actividad')->assertMethodNotAllowed();
        $this->deleteJson('/api/actividad')->assertMethodNotAllowed();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/actividad')->assertUnauthorized();
    }

    #[DataProvider('peticionesNoValidas')]
    public function test_peticion_no_valida(string $campo, mixed $valor): void
    {
        $this->getJson('/api/actividad?'.http_build_query([$campo => $valor]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function peticionesNoValidas(): array
    {
        $cursor = fn (mixed $posicion) => base64_encode(json_encode($posicion));
        $id = '00000000-0000-4000-8000-000000000001';

        return [
            'cantidad cero' => ['cantidad', 0],
            'demasiada cantidad' => ['cantidad', 101],
            'cantidad que no es un número' => ['cantidad', 'muchas'],
            'cursor inventado' => ['cursor', 'inventado'],
            'cursor en lista' => ['cursor', ['a']],
            'cursor con un texto' => ['cursor', $cursor('hola')],
            'cursor sin id' => ['cursor', $cursor(['ordenada_el' => '2026-01-10 08:00:00'])],
            'cursor con una fecha imposible' => ['cursor', $cursor(['ordenada_el' => '2026-02-31 08:00:00', 'id' => $id])],
            'cursor con un id que no es un UUID' => ['cursor', $cursor(['ordenada_el' => '2026-01-10 08:00:00', 'id' => '1'])],
        ];
    }

    // --- Lo que lleva cada entrada ----------------------------------------------------

    public function test_una_edicion_lleva_autor_horas_y_nombres_actuales(): void
    {
        $lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        $madre = Animal::factory()->create(['codigo_oficial' => 'ES000000000002', 'sexo' => 'hembra', 'fecha_nacimiento' => '2018-01-01']);
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001', 'raza' => 'Raza de prueba A', 'fecha_nacimiento' => '2022-01-01']);
        $this->patchJson("/api/animales/{$animal->id}", [
            'raza' => 'Raza de prueba B', 'lote_id' => $lote->id, 'madre_id' => $madre->id,
        ])->assertOk();
        Lote::whereKey($lote->id)->update(['nombre' => 'Lote con otro nombre']);

        $entrada = $this->getJson('/api/actividad')->assertOk()->json('data.0');

        $cambios = collect($entrada['datos']['cambios'])->keyBy('campo');
        $this->assertEquals(['campo' => 'raza', 'antes' => 'Raza de prueba A', 'despues' => 'Raza de prueba B'], $cambios['raza']);
        $this->assertEquals(['campo' => 'lote_id', 'antes' => null, 'despues' => ['id' => $lote->id, 'nombre' => 'Lote con otro nombre']], $cambios['lote_id']);
        $this->assertEquals(['campo' => 'madre_id', 'antes' => null, 'despues' => ['id' => $madre->id, 'nombre' => 'ES000000000002']], $cambios['madre_id']);

        unset($entrada['datos'], $entrada['id'], $entrada['operacion_id']);
        $this->assertSame([
            'tipo' => 'animal_edicion',
            'hecha_el' => '2026-01-11T10:00:00+00:00',
            'ordenada_el' => '2026-01-11T10:00:00+00:00',
            'hora_adelantada' => false,
            'recibida_el' => '2026-01-11T10:00:00+00:00',
            'autor' => ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre],
            'ficha' => ['tipo' => 'animal', 'id' => $animal->id, 'nombre' => 'ES000000000001'],
            'marca' => null,
        ], $entrada);
    }

    public function test_un_movimiento_de_varios_lleva_los_dos_lotes(): void
    {
        [$origen, $destino] = [Lote::factory()->create(), Lote::factory()->create()];
        $animales = Animal::factory()->count(2)->enLote($origen)->create();
        $this->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(), 'animales' => $animales->modelKeys(), 'lote_id' => $destino->id,
        ])->assertSuccessful();

        $this->assertEquals([
            'cantidad' => 2,
            'lote_destino' => ['id' => $destino->id, 'nombre' => $destino->nombre],
            'lote_origen' => ['id' => $origen->id, 'nombre' => $origen->nombre],
        ], $this->getJson('/api/actividad')->json('data.0.datos'));
    }

    public function test_sin_datos_es_un_objeto_y_la_hora_adelantada_se_indica(): void
    {
        $datos = [...$this->datosAlta(), 'cambiado_el' => '2026-01-12T10:00:00+01:00'];
        $this->postJson('/api/materiales', $datos)->assertCreated();

        $respuesta = $this->getJson('/api/actividad')->assertOk();

        $this->assertStringContainsString('"datos":{}', $respuesta->getContent());
        $respuesta->assertJsonPath('data.0.hora_adelantada', true)
            ->assertJsonPath('data.0.hecha_el', '2026-01-12T09:00:00+00:00')
            ->assertJsonPath('data.0.ordenada_el', '2026-01-11T10:00:00+00:00')
            ->assertJsonPath('data.0.ficha.nombre', 'Comedero de prueba');
    }

    // --- Número de consultas ------------------------------------------------------------

    public function test_el_numero_de_consultas_es_fijo_con_todos_los_tipos_mezclados(): void
    {
        foreach (range(1, 6) as $ronda) {
            $this->travel(1)->minutes();
            $this->unaDeCada($ronda);
        }
        $porRonda = Actividad::count() / 6;
        $this->assertGreaterThanOrEqual(100, Actividad::count());

        [$deUnaRonda, $tipos] = $this->consultasAlPedir((int) $porRonda);
        $this->assertEqualsCanonicalizing(
            array_column(TipoActividad::cases(), 'value'),
            $tipos,
            'En la página tiene que haber de todos los tipos.',
        );

        [$deCien] = $this->consultasAlPedir(100);

        // Las mismas, también en el texto: solo cambia cuántos ids llevan
        $this->assertSame($deUnaRonda, $deCien);
        // 1 entradas + 1 autores + 2 bajas + 1 conteos + 2 fotos + 1 material
        // + 3 nombres (animales, lotes y materiales)
        $this->assertCount(11, $deCien, implode("\n", $deCien));
    }

    /**
     * @return array{list<string>, list<string>} las consultas, sin la cantidad
     *                                           de valores, y los tipos que hay
     */
    private function consultasAlPedir(int $cantidad): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $respuesta = $this->getJson("/api/actividad?cantidad={$cantidad}")->assertOk();
        DB::disableQueryLog();

        $this->assertCount($cantidad, $respuesta->json('data'));

        return [
            array_map(
                fn (array $consulta) => preg_replace(['/\?(, \?)+/', '/limit \d+/'], ['?', 'limit'], $consulta['query']),
                DB::getQueryLog(),
            ),
            array_values(array_unique($respuesta->json('data.*.tipo'))),
        ];
    }

    /** Hace por la API una operación de cada tipo, sobre fichas distintas en cada ronda. */
    private function unaDeCada(int $ronda): void
    {
        // Otro autor en cada ronda
        $this->entrar();
        $codigo = fn (int $n) => sprintf('ES%012d', $ronda * 100 + $n);
        $ok = fn ($respuesta) => $respuesta->assertSuccessful();
        $hora = now()->setTimezone('+01:00')->format('H:i');

        [$loteA, $loteB] = [Lote::factory()->create(), Lote::factory()->create()];
        $animales = Animal::factory()->count(4)->create(['fecha_nacimiento' => '2022-01-01']);
        $madre = Animal::factory()->create(['sexo' => 'hembra', 'fecha_nacimiento' => '2018-01-01']);

        $ok($this->postJson('/api/animales', $this->datosAnimal(['codigo_oficial' => $codigo(1), 'lote_id' => $loteA->id])));
        $baja = $this->datosBaja(null);
        unset($baja['animal_id']);
        $ok($this->postJson('/api/animales', $this->datosAnimal(['codigo_oficial' => $codigo(2), 'baja' => $baja])));
        $ok($this->patchJson("/api/animales/{$animales[0]->id}", ['madre_id' => $madre->id, 'lote_id' => $loteA->id]));
        $ok($this->postJson('/api/carga-censo/importar', ['filas' => [$this->fila(2, ['Crotal' => $codigo(3)])]]));
        $ok($this->postJson('/api/movimientos-lote', [
            'operacion_id' => (string) Str::uuid(), 'animales' => [$animales[1]->id, $animales[2]->id], 'lote_id' => $loteA->id,
        ]));

        // Una baja corregida y otra anulada
        foreach ([1, 2] as $n) {
            $datos = $this->datosBaja($animales[$n]->id);
            $ok($this->postJson('/api/bajas', $datos));
            $ok($n === 1
                ? $this->patchJson("/api/bajas/{$datos['id']}", ['motivo' => 'sacrificio'])
                : $this->postJson("/api/bajas/{$datos['id']}/anular"));
        }

        $loteNuevo = $this->datosLote(['nombre' => "Lote de la ronda {$ronda}"]);
        $ok($this->postJson('/api/lotes', $loteNuevo));
        $ok($this->patchJson("/api/lotes/{$loteNuevo['id']}", ['nombre' => "Lote cambiado {$ronda}"]));
        $ok($this->postJson("/api/lotes/{$loteNuevo['id']}/archivar"));
        $ok($this->postJson("/api/lotes/{$loteNuevo['id']}/reactivar"));

        $contadoEl = now()->toIso8601String();
        $ok($this->postJson('/api/conteos', ['conteos' => [
            $this->datosConteo($loteA, $contadoEl), $this->datosConteo($loteB, $contadoEl),
        ]]));

        $foto = $this->datosFoto();
        $ok($this->subirFoto($animales[3], $foto));
        $ok($this->deleteJson("/api/fotos/{$foto['id']}"));

        $material = [...$this->datosAlta(), 'cambiado_el' => "2026-01-11T{$hora}:00+01:00"];
        $ok($this->postJson('/api/materiales', $material));
        $ok($this->postJson("/api/materiales/{$material['id']}/cambios", [
            'id' => (string) Str::uuid(), 'cambiado_el' => "2026-01-11T{$hora}:00+01:00", 'campos' => ['cantidad' => $ronda],
        ]));
        $ok($this->subirFotoMaterial($material['id'], $this->datosFoto()));
    }
}
