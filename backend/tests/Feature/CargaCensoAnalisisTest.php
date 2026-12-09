<?php

namespace Tests\Feature;

use App\Enums\Sexo;
use App\Models\Animal;
use App\Models\Lote;
use App\Servicios\CargaCenso\CargaCenso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\FilasDeCarga;
use Tests\TestCase;

/**
 * Análisis de las filas de la carga (CargaCenso::validar), sin la API:
 * interpretación de los valores, mismas reglas que el alta a mano,
 * comprobaciones contra el archivo y el censo, y número de consultas.
 */
class CargaCensoAnalisisTest extends TestCase
{
    use FilasDeCarga, RefreshDatabase;

    /**
     * @param  array<int, array<string, mixed>>  $filas
     * @return array{resumen: array<string, int>, filas: array<int, array<string, mixed>>}
     */
    private function validar(array $filas): array
    {
        return app(CargaCenso::class)->validar($filas);
    }

    /**
     * Resultado de la fila con ese número en el archivo, con los errores
     * como array.
     *
     * @param  array{filas: array<int, array<string, mixed>>}  $resultado
     * @return array<string, mixed>
     */
    private function filaDe(array $resultado, int $numero): array
    {
        $fila = collect($resultado['filas'])->firstWhere('fila', $numero);
        $this->assertNotNull($fila, "No hay resultado de la fila {$numero}");
        $fila['errores'] = (array) $fila['errores'];

        return $fila;
    }

    /**
     * Errores de una sola fila.
     *
     * @param  array<string, mixed>  $celdas
     * @return array<string, array<int, string>>
     */
    private function erroresDe(array $celdas, bool $historica = false): array
    {
        $fila = $historica ? $this->filaHistorica(2, $celdas) : $this->fila(2, $celdas);

        return $this->filaDe($this->validar([$fila]), 2)['errores'];
    }

    // --- Interpretación y reglas -------------------------------------------------

    public function test_fila_correcta(): void
    {
        $fila = $this->filaDe($this->validar([$this->fila(2)]), 2);

        $this->assertSame('nueva', $fila['resultado']);
        $this->assertSame('activa', $fila['tipo']);
        $this->assertSame('ES000000000001', $fila['codigo_oficial']);
        $this->assertSame([], $fila['errores']);
    }

    public function test_titulos_escritos_de_otra_forma(): void
    {
        $fila = $this->fila(2);
        $fila['celdas'] = [
            'CROTAL' => $this->crotal(1),
            'identificador electronico' => 'bolo',
            ' sexo ' => 'hembra',
            'Fecha De Nacimiento' => '2021',
            'origen' => 'NACIDA',
            'Color' => 'Columna desconocida que se ignora',
        ];

        $this->assertSame('nueva', $this->filaDe($this->validar([$fila]), 2)['resultado']);
    }

    public function test_valores_sin_mayusculas_ni_tildes(): void
    {
        $this->assertSame([], $this->erroresDe([
            'Sexo' => 'MACHO',
            'Reproductor' => 'si',
            'Identificador electrónico' => 'crotal electronico',
        ]));
    }

    public function test_fecha_mal_escrita(): void
    {
        $this->assertSame(
            ['Fecha de nacimiento' => ['Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.']],
            $this->erroresDe(['Fecha de nacimiento' => '31/02/2021']),
        );
    }

    public function test_valor_de_lista_desconocido(): void
    {
        // Solo el error de la traducción, no también "Elige el sexo".
        $this->assertSame(['Sexo' => ['Escribe Hembra o Macho.']], $this->erroresDe(['Sexo' => 'Cordero']));
    }

    public function test_compra_solo_con_el_anio(): void
    {
        $this->assertSame([], $this->erroresDe(['Origen' => 'Comprada', 'Fecha de compra' => '2022']));
    }

    public function test_compra_aproximada_en_el_anio_del_nacimiento(): void
    {
        $this->assertSame([], $this->erroresDe([
            'Fecha de nacimiento' => '10/05/2021',
            'Origen' => 'Comprada',
            'Fecha de compra' => '2021',
        ]));
    }

    public function test_activa_comprada_sin_fecha_de_compra(): void
    {
        $this->assertSame(
            ['Fecha de compra' => ['Indica la fecha de compra.']],
            $this->erroresDe(['Origen' => 'Comprada']),
        );
    }

    public function test_crotal_con_formato_incorrecto(): void
    {
        $this->assertSame(
            ['Crotal' => ['El código oficial debe ser ES seguido de 12 dígitos.']],
            $this->erroresDe(['Crotal' => 'ES 0000 0001']),
        );
    }

    public function test_activa_sin_identificador_electronico(): void
    {
        $this->assertSame(
            ['Identificador electrónico' => ['Elige el identificador electrónico.']],
            $this->erroresDe(['Identificador electrónico' => null]),
        );
    }

    public function test_alta_historica_con_datos_minimos(): void
    {
        $fila = $this->filaDe($this->validar([$this->filaHistorica(2)]), 2);

        $this->assertSame('nueva', $fila['resultado']);
        $this->assertSame('baja', $fila['tipo']);
        $this->assertSame([], $fila['errores']);
    }

    public function test_datos_de_baja_sin_motivo(): void
    {
        $this->assertSame(
            ['Motivo de baja' => ['Elige el motivo de la baja.']],
            $this->erroresDe(['Motivo de baja' => null, 'Causa de la muerte' => null], historica: true),
        );
    }

    public function test_baja_sin_fecha_da_un_solo_error(): void
    {
        // "Indica la fecha de baja", sin añadir "Elige qué se sabe de la fecha de baja".
        $this->assertSame(
            ['Fecha de baja' => ['Indica la fecha de baja.']],
            $this->erroresDe(['Fecha de baja' => null], historica: true),
        );
    }

    public function test_baja_anterior_al_nacimiento(): void
    {
        $this->assertSame(
            ['Fecha de baja' => ['La fecha de baja no puede ser anterior al nacimiento.']],
            $this->erroresDe(['Fecha de nacimiento' => '2020', 'Fecha de baja' => '2019'], historica: true),
        );
    }

    public function test_varios_errores_en_una_fila(): void
    {
        $errores = $this->erroresDe([
            'Sexo' => 'Cordero',
            'Fecha de nacimiento' => now()->addYear()->format('Y'),
        ]);

        $this->assertSame(['Escribe Hembra o Macho.'], $errores['Sexo']);
        $this->assertSame(['La fecha de nacimiento no puede ser posterior a hoy.'], $errores['Fecha de nacimiento']);
    }

    public function test_hembra_reproductora(): void
    {
        $this->assertSame(
            ['Reproductor' => ['Solo los machos pueden marcarse como reproductores.']],
            $this->erroresDe(['Reproductor' => 'Sí']),
        );
    }

    public function test_validar_no_guarda_nada(): void
    {
        $this->validar([$this->fila(2), $this->filaHistorica(3)]);

        $this->assertSame(0, Animal::count());
        $this->assertSame(0, DB::table('bajas')->count());
    }

    // --- Crotales que ya existen y repetidos ---------------------------------------

    public function test_crotal_del_censo_escrito_de_otra_forma(): void
    {
        Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);

        $fila = $this->filaDe($this->validar([$this->fila(2, ['Crotal' => 'es 0000 0000 0001'])]), 2);

        $this->assertSame('ya_existe', $fila['resultado']);
        $this->assertSame([], $fila['errores']);
    }

    public function test_crotal_de_un_animal_de_baja(): void
    {
        Animal::factory()->deBaja()->create(['codigo_oficial' => 'ES000000000001']);

        $this->assertSame('ya_existe', $this->filaDe($this->validar([$this->fila(2)]), 2)['resultado']);
    }

    public function test_una_fila_que_ya_existe_no_muestra_sus_errores(): void
    {
        // Se omite igualmente: sus datos no se van a guardar.
        Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);

        $fila = $this->filaDe($this->validar([$this->fila(2, ['Sexo' => 'Cordero'])]), 2);

        $this->assertSame('ya_existe', $fila['resultado']);
        $this->assertSame([], $fila['errores']);
    }

    public function test_crotal_repetido_en_el_archivo(): void
    {
        $resultado = $this->validar([
            $this->fila(4, ['Crotal' => $this->crotal(50)]),
            $this->fila(5),
            $this->fila(9, ['Crotal' => 'es000000000050']),
        ]);

        $this->assertSame(['Este crotal se repite en la fila 9.'], $this->filaDe($resultado, 4)['errores']['Crotal']);
        $this->assertSame(['Este crotal se repite en la fila 4.'], $this->filaDe($resultado, 9)['errores']['Crotal']);
        $this->assertSame('nueva', $this->filaDe($resultado, 5)['resultado']);
    }

    public function test_crotal_repetido_en_tres_filas(): void
    {
        $repetida = ['Crotal' => $this->crotal(50)];
        $resultado = $this->validar([$this->fila(4, $repetida), $this->fila(9, $repetida), $this->fila(12, $repetida)]);

        $this->assertSame(['Este crotal se repite en las filas 9 y 12.'], $this->filaDe($resultado, 4)['errores']['Crotal']);
    }

    // --- Madre, padre y lote ---------------------------------------------------------

    public function test_madre_en_el_archivo_mas_abajo(): void
    {
        $resultado = $this->validar([
            $this->fila(3, ['Madre' => $this->crotal(10)]),
            $this->fila(8, ['Crotal' => $this->crotal(10)]),
        ]);

        $this->assertSame('nueva', $this->filaDe($resultado, 3)['resultado']);
    }

    public function test_padre_en_el_archivo_mas_abajo(): void
    {
        $resultado = $this->validar([
            $this->fila(2, ['Padre' => $this->crotal(20)]),
            $this->fila(15, ['Crotal' => $this->crotal(20), 'Sexo' => 'Macho']),
        ]);

        $this->assertSame('nueva', $this->filaDe($resultado, 2)['resultado']);
    }

    public function test_madre_del_censo(): void
    {
        Animal::factory()->create(['codigo_oficial' => 'ES000000000099']);

        $this->assertSame([], $this->erroresDe(['Madre' => $this->crotal(99)]));
    }

    public function test_madre_del_censo_de_baja(): void
    {
        Animal::factory()->deBaja()->create(['codigo_oficial' => 'ES000000000099']);

        $this->assertSame([], $this->erroresDe(['Madre' => $this->crotal(99)]));
    }

    public function test_madre_que_no_existe(): void
    {
        $this->assertSame(
            ['Madre' => ['La madre no está en el censo ni en el archivo.']],
            $this->erroresDe(['Madre' => $this->crotal(99)]),
        );
    }

    public function test_madre_del_censo_que_es_macho(): void
    {
        Animal::factory()->macho()->create(['codigo_oficial' => 'ES000000000099']);

        $this->assertSame(
            ['Madre' => ['La madre tiene que ser una hembra.']],
            $this->erroresDe(['Madre' => $this->crotal(99)]),
        );
    }

    public function test_padre_del_archivo_que_es_hembra(): void
    {
        $resultado = $this->validar([
            $this->fila(2, ['Padre' => $this->crotal(5)]),
            $this->fila(6),
        ]);

        $this->assertSame(['El padre tiene que ser un macho.'], $this->filaDe($resultado, 2)['errores']['Padre']);
    }

    public function test_su_propia_madre(): void
    {
        $this->assertSame(
            ['Madre' => ['Un animal no puede ser su propia madre.']],
            $this->erroresDe(['Madre' => $this->crotal(1)]),
        );
    }

    public function test_crotal_de_la_madre_mal_escrito(): void
    {
        $this->assertSame(
            ['Madre' => ['El crotal de la madre debe ser ES seguido de 12 dígitos.']],
            $this->erroresDe(['Madre' => 'ES 123']),
        );
    }

    public function test_genealogia_circular(): void
    {
        $resultado = $this->validar([
            $this->fila(2, ['Madre' => $this->crotal(2)]),
            $this->fila(3, ['Madre' => $this->crotal(1)]),
            $this->fila(4, ['Madre' => $this->crotal(1)]),
        ]);

        $mensaje = ['La genealogía forma un círculo entre las filas 2 y 3.'];
        $this->assertSame($mensaje, $this->filaDe($resultado, 2)['errores']['Madre']);
        $this->assertSame($mensaje, $this->filaDe($resultado, 3)['errores']['Madre']);
        // La fila 4 es hija de una del círculo, pero no forma parte de él.
        $this->assertSame([], $this->filaDe($resultado, 4)['errores']);
    }

    public function test_genealogia_circular_con_madre_y_padre(): void
    {
        // La 2 (macho) es padre de la 3, la 3 es madre de la 4 y la 4 es madre de la 2.
        $resultado = $this->validar([
            $this->fila(2, ['Sexo' => 'Macho', 'Madre' => $this->crotal(3)]),
            $this->fila(3, ['Padre' => $this->crotal(1)]),
            $this->fila(4, ['Madre' => $this->crotal(2)]),
        ]);

        $mensaje = ['La genealogía forma un círculo entre las filas 2, 3 y 4.'];
        $this->assertSame($mensaje, $this->filaDe($resultado, 2)['errores']['Madre']);
        $this->assertSame($mensaje, $this->filaDe($resultado, 3)['errores']['Padre']);
        $this->assertSame($mensaje, $this->filaDe($resultado, 4)['errores']['Madre']);
    }

    public function test_lote_con_otras_mayusculas_y_espacios(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba A']);

        $this->assertSame([], $this->erroresDe(['Lote' => '  lote   DE prueba a ']));
    }

    public function test_lote_que_no_existe(): void
    {
        $this->assertSame(
            ['Lote' => ['No hay ningún lote con ese nombre.']],
            $this->erroresDe(['Lote' => 'Lote de prueba Z']),
        );
    }

    public function test_lote_archivado(): void
    {
        Lote::factory()->archivado()->create(['nombre' => 'Lote de prueba B']);

        $this->assertSame(['Lote' => ['Ese lote está archivado.']], $this->erroresDe(['Lote' => 'Lote de prueba B']));
    }

    public function test_alta_historica_con_lote(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba A']);

        $this->assertSame(
            ['Lote' => ['Un animal que ya no está en el rebaño no se puede poner en un lote.']],
            $this->erroresDe(['Lote' => 'Lote de prueba A'], historica: true),
        );
    }

    // --- Resumen ------------------------------------------------------------------

    public function test_resumen(): void
    {
        Animal::factory()->create(['codigo_oficial' => 'ES000000000003']);

        $resultado = $this->validar([
            $this->fila(2),
            $this->filaHistorica(3),
            $this->fila(4),
            $this->fila(5, ['Sexo' => 'Cordero']),
        ]);

        $this->assertSame([
            'total' => 4,
            'nuevas' => 2,
            'activas' => 1,
            'bajas' => 1,
            'ya_existen' => 1,
            'con_errores' => 1,
        ], $resultado['resumen']);
    }

    // --- Consultas a la base de datos ---------------------------------------------------

    public function test_pocas_consultas_aunque_el_archivo_tenga_2000_filas(): void
    {
        // Censo con 50 madres y 5 padres, y dos lotes.
        foreach (range(3001, 3050) as $n) {
            Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado($n)]);
        }
        foreach (range(3101, 3105) as $n) {
            Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado($n), 'sexo' => Sexo::Macho]);
        }
        Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        Lote::factory()->create(['nombre' => 'Lote de prueba B']);
        // 100 filas del archivo ya están en el censo.
        foreach (range(1, 100) as $n) {
            Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado($n)]);
        }

        // 2000 filas, todas con madre, padre y lote: la mitad con la madre en
        // el censo y la otra mitad con la madre en el propio archivo.
        $filas = [];
        foreach (range(2, 2001) as $numero) {
            $madre = $numero % 2 === 0 ? 3001 + $numero % 50 : max(1, $numero - 2);
            $filas[] = $this->fila($numero, [
                'Madre' => $this->crotal($madre),
                'Padre' => $this->crotal(3101 + $numero % 5),
                'Lote' => $numero % 3 === 0 ? 'Lote de prueba A' : 'lote de prueba b',
            ]);
        }

        DB::enableQueryLog();
        $resultado = $this->validar($filas);
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Crotales del archivo y de madres y padres (unos 2050 distintos) en
        // tandas de 1000 = 3 consultas, más 1 de los lotes. Con una consulta
        // por fila serían miles.
        $this->assertLessThanOrEqual(5, $consultas, "Se han hecho {$consultas} consultas");

        $this->assertSame(2000, $resultado['resumen']['total']);
        $this->assertSame(100, $resultado['resumen']['ya_existen']);
        $this->assertSame(0, $resultado['resumen']['con_errores'], json_encode(
            collect($resultado['filas'])->where('resultado', 'error')->take(3)->values(),
        ));
        $this->assertSame(1900, $resultado['resumen']['nuevas']);
    }
}
