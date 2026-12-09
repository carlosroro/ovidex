<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\FilasDeCarga;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Las rutas de la carga del censo: sesión, forma de la carga, límite de
 * filas y formato de las respuestas. Lo que se comprueba en cada fila está
 * en CargaCensoAnalisisTest y el guardado en CargaCensoImportarTest; aquí se
 * prueba lo que añade la API.
 */
class CargaCensoRutasTest extends TestCase
{
    use FilasDeCarga, PeticionesDelFrontend, RefreshDatabase;

    private const VALIDAR = '/api/carga-censo/validar';

    private const IMPORTAR = '/api/carga-censo/importar';

    private const DEMASIADAS = 'La carga tiene más de 2000 filas. Divide el archivo en varios.';

    private function assertNadaGuardado(): void
    {
        $this->assertSame(0, Animal::count());
        $this->assertSame(0, Baja::count());
        $this->assertSame(0, MovimientoLote::count());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function filasCorrectas(int $cuantas): array
    {
        return array_map(fn (int $n) => $this->fila($n), range(2, $cuantas + 1));
    }

    // --- Sesión --------------------------------------------------------------

    public function test_sin_sesion_responden_401(): void
    {
        $this->comoFrontend();

        $this->postJson(self::VALIDAR, ['filas' => [$this->fila(2)]])->assertUnauthorized();
        $this->postJson(self::IMPORTAR, ['filas' => [$this->fila(2)]])->assertUnauthorized();

        $this->assertNadaGuardado();
    }

    public function test_solo_se_admite_post(): void
    {
        $this->entrar();

        $this->getJson(self::VALIDAR)->assertMethodNotAllowed();
        $this->getJson(self::IMPORTAR)->assertMethodNotAllowed();
    }

    // --- Validar -------------------------------------------------------------

    public function test_formato_de_la_respuesta_de_validar(): void
    {
        $this->entrar();
        Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado(2)]);

        $respuesta = $this->postJson(self::VALIDAR, ['filas' => [
            $this->fila(2),
            $this->fila(3),
            $this->filaHistorica(4, ['Fecha de baja' => '31/02/2019']),
        ]]);

        $respuesta->assertOk()
            ->assertExactJson([
                'resumen' => [
                    'total' => 3,
                    'nuevas' => 1,
                    'activas' => 1,
                    'bajas' => 0,
                    'ya_existen' => 1,
                    'con_errores' => 1,
                ],
                'filas' => [
                    ['fila' => 2, 'codigo_oficial' => $this->crotalNormalizado(1), 'resultado' => 'nueva', 'tipo' => 'activa', 'errores' => []],
                    ['fila' => 3, 'codigo_oficial' => $this->crotalNormalizado(2), 'resultado' => 'ya_existe', 'tipo' => 'activa', 'errores' => []],
                    ['fila' => 4, 'codigo_oficial' => $this->crotalNormalizado(3), 'resultado' => 'error', 'tipo' => 'baja', 'errores' => [
                        'Fecha de baja' => ['Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.'],
                    ]],
                ],
            ]);

        // Sin errores, "errores" es un objeto vacío ({}), no una lista ([]):
        // el frontend lo lee siempre igual, por el título de la columna.
        $this->assertStringContainsString('"errores":{}', $respuesta->getContent());

        // Validar no guarda nada.
        $this->assertSame(1, Animal::count());
    }

    public function test_justo_en_el_limite_se_validan_las_2000_filas(): void
    {
        $this->entrar();

        $this->postJson(self::VALIDAR, ['filas' => $this->filasCorrectas(2000)])
            ->assertOk()
            ->assertJsonPath('resumen.total', 2000)
            ->assertJsonPath('resumen.nuevas', 2000)
            ->assertJsonCount(2000, 'filas');
    }

    public function test_con_2001_filas_se_rechaza_la_carga_entera(): void
    {
        $this->entrar();

        foreach ([self::VALIDAR, self::IMPORTAR] as $ruta) {
            $this->postJson($ruta, ['filas' => $this->filasCorrectas(2001)])
                ->assertUnprocessable()
                ->assertJsonPath('errors.filas.0', self::DEMASIADAS)
                ->assertJsonMissingPath('resumen');
        }

        $this->assertNadaGuardado();
    }

    // --- Forma de la carga ---------------------------------------------------

    public function test_carga_vacia(): void
    {
        $this->entrar();

        foreach ([['filas' => []], []] as $cuerpo) {
            $this->postJson(self::VALIDAR, $cuerpo)
                ->assertUnprocessable()
                ->assertJsonPath('errors.filas.0', 'El archivo no tiene ninguna fila con datos.');
        }
    }

    public function test_filas_mal_formadas_rechazan_la_carga_entera(): void
    {
        $this->entrar();
        $correcta = $this->fila(2);

        $casos = [
            'no es una lista' => ['filas' => ['a' => $correcta]],
            'fila que no es un objeto' => ['filas' => ['texto']],
            'sin número de fila' => ['filas' => [array_merge($correcta, ['fila' => null])]],
            'número de fila en texto' => ['filas' => [array_merge($correcta, ['fila' => '2'])]],
            'id que no es UUID' => ['filas' => [array_merge($correcta, ['id' => 'abc'])]],
            'sin id de la baja' => ['filas' => [array_merge($correcta, ['baja_id' => null])]],
            'celdas que no son un objeto' => ['filas' => [array_merge($correcta, ['celdas' => 'Crotal'])]],
            'celda que no es texto' => ['filas' => [array_merge($correcta, ['celdas' => ['Crotal' => ['ES']]])]],
            'celda demasiado larga' => ['filas' => [array_merge($correcta, ['celdas' => ['Notas' => str_repeat('a', 2001)]])]],
            'id repetido' => ['filas' => [$correcta, array_merge($this->fila(3), ['id' => $correcta['id']])]],
            'id de la baja repetido' => ['filas' => [$correcta, array_merge($this->fila(3), ['baja_id' => strtoupper($correcta['baja_id'])])]],
        ];

        // Las claves de $casos solo sirven para leer la lista.
        foreach ($casos as $cuerpo) {
            foreach ([self::VALIDAR, self::IMPORTAR] as $ruta) {
                $this->postJson($ruta, $cuerpo)
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('filas')
                    ->assertJsonMissingPath('resumen');
            }
            $this->assertNadaGuardado();
        }
    }

    public function test_el_mensaje_indica_la_fila_mal_formada(): void
    {
        $this->entrar();

        $this->postJson(self::VALIDAR, ['filas' => [
            $this->fila(2),
            array_merge($this->fila(7), ['id' => 'abc']),
        ]])
            ->assertUnprocessable()
            ->assertJsonPath('errors.filas.0', 'Los datos de la fila 7 no son válidos (falta el identificador del animal). Vuelve a leer el archivo.');
    }

    public function test_celdas_vacias_y_titulos_desconocidos_se_admiten(): void
    {
        $this->entrar();

        $this->postJson(self::VALIDAR, ['filas' => [
            $this->fila(2, ['Raza' => null, 'Columna mía' => 'lo que sea', '2021' => 'x']),
        ]])
            ->assertOk()
            ->assertJsonPath('filas.0.resultado', 'nueva');
    }

    // --- Importar ------------------------------------------------------------

    public function test_importar_responde_201_con_el_resumen_y_200_la_segunda_vez(): void
    {
        $usuario = $this->entrar();
        $lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        $filas = [
            $this->fila(2, ['Madre' => $this->crotal(2), 'Lote' => 'Lote de prueba A']),
            $this->fila(3),
            $this->filaHistorica(4),
        ];

        $this->postJson(self::IMPORTAR, ['filas' => $filas])
            ->assertCreated()
            ->assertExactJson(['creados' => 3, 'activos' => 2, 'bajas' => 1, 'omitidos' => 0]);

        $cria = Animal::findOrFail($filas[0]['id']);
        $this->assertSame($filas[1]['id'], $cria->madre_id);
        $this->assertSame($lote->id, $cria->lote_id);
        $this->assertSame($usuario->id, $cria->creado_por);
        $this->assertSame(1, Baja::count());

        // El mismo archivo otra vez (con otros identificadores, como si se
        // volviera a leer): se omite todo y no se crea nada.
        $otraVez = [$this->fila(2), $this->fila(3), $this->filaHistorica(4)];
        $this->postJson(self::IMPORTAR, ['filas' => $otraVez])
            ->assertOk()
            ->assertExactJson(['creados' => 0, 'activos' => 0, 'bajas' => 0, 'omitidos' => 3]);

        $this->assertSame(3, Animal::count());
    }

    public function test_importar_con_errores_responde_422_con_las_filas(): void
    {
        $this->entrar();

        $this->postJson(self::IMPORTAR, ['filas' => [
            $this->fila(2),
            $this->fila(3, ['Sexo' => 'Cordero']),
        ]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Hay filas con errores. Corrige el archivo y vuelve a subirlo.')
            ->assertJsonPath('resumen.con_errores', 1)
            ->assertJsonPath('filas.0.resultado', 'nueva')
            ->assertJsonPath('filas.1.resultado', 'error')
            ->assertJsonPath('filas.1.errores.Sexo.0', 'Escribe Hembra o Macho.');

        $this->assertNadaGuardado();
    }

    public function test_importar_responde_409_si_el_censo_cambia_al_guardar(): void
    {
        $this->entrar();
        $crotal = $this->crotalNormalizado(2);

        // Otra carga guarda el mismo crotal justo antes (se simula
        // insertándolo cuando este se va a crear).
        Animal::creating(function (Animal $animal) use ($crotal) {
            if ($animal->codigo_oficial === $crotal) {
                DB::table('animales')->insert([
                    'id' => (string) Str::uuid(),
                    'codigo_oficial' => $crotal,
                    'sexo' => 'hembra',
                    'precision_nacimiento' => 'desconocida',
                    'estado' => 'activa',
                ]);
            }
        });

        $this->postJson(self::IMPORTAR, ['filas' => [$this->fila(2), $this->fila(3)]])
            ->assertConflict()
            ->assertExactJson(['message' => 'El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.']);

        $this->assertNadaGuardado();
    }
}
