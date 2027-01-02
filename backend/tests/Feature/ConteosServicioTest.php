<?php

namespace Tests\Feature;

use App\Models\Conteo;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\Conteos;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Servicio Conteos: cuál vale, a qué día pertenece, hora adelantada,
 * correcciones y reenvíos. "Ahora" es siempre el 10/01/2026 a las 20:00 en
 * España (19:00 UTC), salvo que la prueba lo cambie.
 */
class ConteosServicioTest extends TestCase
{
    use RefreshDatabase;

    private Conteos $conteos;

    private User $usuario;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conteos = app(Conteos::class);
        $this->usuario = User::factory()->create();
        $this->lote = Lote::factory()->create();
        $this->ahoraEs('2026-01-10T20:00:00+01:00');
    }

    private function ahoraEs(string $momento): void
    {
        $this->travelTo($momento);
    }

    /**
     * Datos de un conteo. La fecha, si no se indica, es el día que se lee en
     * la hora local, como hace el móvil.
     */
    private function datos(string $contadoEl, array $cambios = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'lote_id' => $this->lote->id,
            'fecha' => substr($contadoEl, 0, 10),
            'contado_el' => $contadoEl,
            'adultos' => 10,
            'corderos' => null,
            'adultos_esperados' => 10,
            'lotes_previstos' => 1,
            ...$cambios,
        ];
    }

    private function guardar(array ...$datos): array
    {
        return $this->conteos->guardar($datos, $this->usuario);
    }

    private function assertRechazado(string $campo, string $mensaje, array ...$datos): void
    {
        $antes = Conteo::count();

        try {
            $this->guardar(...$datos);
            $this->fail('Se esperaba un error de validación.');
        } catch (ValidationException $e) {
            $this->assertSame([$campo => [$mensaje]], $e->errors());
        }

        $this->assertSame($antes, Conteo::count(), 'No debe guardarse ninguno.');
    }

    // --- Cuál vale ---

    #[DataProvider('ordenesDeLlegada')]
    public function test_vale_el_contado_mas_tarde_llegue_en_el_orden_que_llegue(array $orden): void
    {
        foreach ($orden as [$hora, $adultos]) {
            $this->guardar($this->datos("2026-01-10T{$hora}:00+01:00", ['adultos' => $adultos]));
        }

        $this->assertSame(11, $this->conteos->vigente($this->lote->id, '2026-01-10')->adultos);
        $this->assertSame(2, Conteo::count());
    }

    public static function ordenesDeLlegada(): array
    {
        return [
            'el más tardío llega el último' => [[['19:40', 10], ['19:50', 11]]],
            'el más tardío llega el primero' => [[['19:50', 11], ['19:40', 10]]],
        ];
    }

    public function test_con_la_misma_hora_vale_el_de_uuid_mayor_en_cualquier_orden(): void
    {
        $menor = new Conteo(['id' => '11111111-0000-4000-8000-000000000009']);
        $mayor = new Conteo(['id' => '22222222-0000-4000-8000-000000000001']);
        foreach ([$menor, $mayor] as $conteo) {
            $conteo->contado_el = $conteo->ordenado_el = now();
        }

        $this->assertSame($mayor, Conteos::elegirVigente(collect([$menor, $mayor])));
        $this->assertSame($mayor, Conteos::elegirVigente(collect([$mayor, $menor])));
    }

    public function test_sin_conteos_no_vale_ninguno(): void
    {
        $this->assertNull($this->conteos->vigente($this->lote->id, '2026-01-10'));
    }

    public function test_lotes_distintos_valen_los_dos_y_guardan_su_autor(): void
    {
        $otroLote = Lote::factory()->create();
        $otraPersona = User::factory()->create();

        $this->guardar($this->datos('2026-01-10T19:40:00+01:00'));
        $this->conteos->guardar(
            [$this->datos('2026-01-10T19:50:00+01:00', ['lote_id' => $otroLote->id])],
            $otraPersona,
        );

        $this->assertSame($this->usuario->id, $this->conteos->vigente($this->lote->id, '2026-01-10')->creado_por);
        $this->assertSame($otraPersona->id, $this->conteos->vigente($otroLote->id, '2026-01-10')->creado_por);
    }

    public function test_devuelve_el_que_vale_aunque_sea_de_otra_persona(): void
    {
        $this->conteos->guardar(
            [$this->datos('2026-01-10T19:50:00+01:00', ['adultos' => 11])],
            User::factory()->create(),
        );

        $resultado = $this->guardar($this->datos('2026-01-10T19:40:00+01:00'));

        $this->assertSame(1, $resultado['nuevos']);
        $this->assertSame([11], $resultado['vigentes']->pluck('adultos')->all());
    }

    // --- A qué día pertenece ---

    /**
     * El día es el que marcaba el móvil, no el de UTC. En la base de datos la
     * hora queda en UTC y, al volver a la hora local, es la misma.
     */
    #[DataProvider('cercaDeMedianoche')]
    public function test_el_dia_es_el_de_la_hora_local_del_movil(string $contadoEl, string $dia, string $enUtc): void
    {
        $this->ahoraEs($contadoEl);

        $this->guardar($this->datos($contadoEl));

        $conteo = Conteo::sole();
        $this->assertSame($dia, $conteo->fecha->toDateString());
        $this->assertSame($enUtc, $conteo->contado_el->toDateTimeString());
        $this->assertSame($enUtc, $conteo->ordenado_el->toDateTimeString());
        $this->assertFalse($conteo->tieneHoraAdelantada());
        $this->assertNotNull($this->conteos->vigente($this->lote->id, $dia));
    }

    public static function cercaDeMedianoche(): array
    {
        return [
            '00:30 en invierno: en UTC es el día anterior' => ['2026-01-11T00:30:00+01:00', '2026-01-11', '2026-01-10 23:30:00'],
            '01:30 en verano: en UTC es el día anterior' => ['2026-07-11T01:30:00+02:00', '2026-07-11', '2026-07-10 23:30:00'],
            '23:30: el mismo día' => ['2026-01-10T23:30:00+01:00', '2026-01-10', '2026-01-10 22:30:00'],
            '23:30 al oeste: en UTC es el día siguiente' => ['2026-01-10T23:30:00-03:00', '2026-01-10', '2026-01-11 02:30:00'],
        ];
    }

    public function test_a_las_00_30_no_se_admite_como_normal_el_dia_de_utc(): void
    {
        $this->ahoraEs('2026-01-11T00:30:00+01:00');

        // El 10 es el día en UTC, pero para el móvil ya es un día pasado.
        $this->assertRechazado(
            'conteos.0.fecha',
            'Ese día no se contó este lote y ya no se puede añadir.',
            $this->datos('2026-01-11T00:30:00+01:00', ['fecha' => '2026-01-10']),
        );
    }

    public function test_un_conteo_que_llega_dias_despues_se_guarda_en_su_dia(): void
    {
        $this->guardar($this->datos('2026-01-07T20:00:00+01:00', ['adultos_esperados' => 12]));

        $conteo = $this->conteos->vigente($this->lote->id, '2026-01-07');
        $this->assertSame(12, $conteo->adultos_esperados);
        $this->assertFalse($conteo->tieneHoraAdelantada());
    }

    public function test_no_admite_una_fecha_posterior_a_su_hora(): void
    {
        $this->assertRechazado(
            'conteos.0.fecha',
            'La fecha del conteo no coincide con su hora.',
            $this->datos('2026-01-10T19:50:00+01:00', ['fecha' => '2026-01-11']),
        );
    }

    // --- Correcciones ---

    public function test_corregir_hoy_conserva_el_anterior_y_usa_el_censo_enviado(): void
    {
        $primero = $this->datos('2026-01-10T19:40:00+01:00', ['adultos_esperados' => 12]);
        $this->guardar($primero);

        $this->guardar($this->datos('2026-01-10T19:50:00+01:00', ['adultos' => 11, 'adultos_esperados' => 11]));

        $vigente = $this->conteos->vigente($this->lote->id, '2026-01-10');
        $this->assertSame([11, 11], [$vigente->adultos, $vigente->adultos_esperados]);
        $this->assertSame(10, Conteo::find($primero['id'])->adultos);
    }

    public function test_corregir_un_dia_pasado_mantiene_el_censo_de_aquel_dia(): void
    {
        $this->guardar($this->datos('2026-01-09T20:00:00+01:00', ['adultos_esperados' => 12, 'lotes_previstos' => 3]));

        $this->guardar($this->datos('2026-01-10T19:00:00+01:00', [
            'fecha' => '2026-01-09', 'adultos' => 11, 'adultos_esperados' => 9, 'lotes_previstos' => 2,
        ]));

        $vigente = $this->conteos->vigente($this->lote->id, '2026-01-09');
        $this->assertSame([11, 12, 3], [$vigente->adultos, $vigente->adultos_esperados, $vigente->lotes_previstos]);
    }

    public function test_no_se_puede_crear_el_conteo_de_un_dia_olvidado(): void
    {
        // Otro lote sí se contó ese día: no basta.
        $this->guardar($this->datos('2026-01-09T20:00:00+01:00', ['lote_id' => Lote::factory()->create()->id]));

        $this->assertRechazado(
            'conteos.0.fecha',
            'Ese día no se contó este lote y ya no se puede añadir.',
            $this->datos('2026-01-10T19:00:00+01:00', ['fecha' => '2026-01-09']),
        );
    }

    public function test_un_conteo_y_su_correccion_pueden_llegar_juntos_y_desordenados(): void
    {
        $conteo = $this->datos('2026-01-08T20:00:00+01:00', ['adultos_esperados' => 12]);
        $correccion = $this->datos('2026-01-09T09:00:00+01:00', ['fecha' => '2026-01-08', 'adultos' => 12]);

        $resultado = $this->guardar($correccion, $conteo);

        $this->assertSame(2, $resultado['nuevos']);
        $this->assertSame([$correccion['id']], $resultado['vigentes']->pluck('id')->all());
        $this->assertSame(12, $resultado['vigentes']->first()->adultos_esperados);
    }

    // --- Hora del móvil adelantada ---

    #[DataProvider('adelantos')]
    public function test_margen_de_dos_minutos(string $horaMovil, bool $marcado, string $ordenadoEnUtc): void
    {
        $this->guardar($this->datos("2026-01-10T{$horaMovil}+01:00"));

        $conteo = Conteo::sole();
        $this->assertSame($marcado, $conteo->tieneHoraAdelantada());
        $this->assertSame("2026-01-10 {$ordenadoEnUtc}", $conteo->ordenado_el->toDateTimeString());
        // La hora del móvil se conserva siempre.
        $this->assertTrue($conteo->contado_el->equalTo("2026-01-10T{$horaMovil}+01:00"));
    }

    public static function adelantos(): array
    {
        return [
            'la misma hora' => ['20:00:00', false, '19:00:00'],
            '1 minuto' => ['20:01:00', false, '19:01:00'],
            '2 minutos justos' => ['20:02:00', false, '19:02:00'],
            '2 minutos y 1 segundo' => ['20:02:01', true, '19:00:00'],
            '1 hora' => ['21:00:00', true, '19:00:00'],
        ];
    }

    public function test_un_conteo_adelantado_no_gana_siempre(): void
    {
        $this->guardar($this->datos('2026-01-10T23:00:00+01:00'));

        $this->ahoraEs('2026-01-10T20:10:00+01:00');
        $this->guardar($this->datos('2026-01-10T20:10:00+01:00', ['adultos' => 11]));

        $this->assertSame(11, $this->conteos->vigente($this->lote->id, '2026-01-10')->adultos);
    }

    public function test_un_dia_adelantado_se_guarda_en_el_dia_del_servidor(): void
    {
        $this->guardar($this->datos('2026-01-11T20:00:00+01:00'));

        $conteo = Conteo::sole();
        $this->assertSame('2026-01-10', $conteo->fecha->toDateString());
        $this->assertTrue($conteo->tieneHoraAdelantada());
    }

    public function test_el_dia_del_servidor_se_calcula_en_la_hora_local_del_movil(): void
    {
        // En UTC aún es el 10, pero en el móvil (y en la explotación) ya es 11.
        $this->ahoraEs('2026-01-11T00:30:00+01:00');

        $this->guardar($this->datos('2026-01-12T00:30:00+01:00'));

        $this->assertSame('2026-01-11', Conteo::sole()->fecha->toDateString());
    }

    public function test_dentro_del_margen_se_respeta_el_dia_del_movil_aunque_cambie(): void
    {
        $this->ahoraEs('2026-01-10T23:59:30+01:00');

        $this->guardar($this->datos('2026-01-11T00:00:30+01:00'));

        $this->assertSame('2026-01-11', Conteo::sole()->fecha->toDateString());
        $this->assertFalse(Conteo::sole()->tieneHoraAdelantada());
    }

    #[DataProvider('conteoYCorreccionAdelantados')]
    public function test_la_correccion_de_un_conteo_adelantado_vale(string $conteo, string $correccion): void
    {
        $this->guardar(
            $this->datos("2026-01-10T{$conteo}+01:00"),
            $this->datos("2026-01-10T{$correccion}+01:00", ['adultos' => 11]),
        );

        $vigente = $this->conteos->vigente($this->lote->id, '2026-01-10');
        $this->assertSame(11, $vigente->adultos);
        $this->assertTrue($vigente->tieneHoraAdelantada());
    }

    public static function conteoYCorreccionAdelantados(): array
    {
        return [
            'los dos por encima del margen' => ['21:00:00', '21:05:00'],
            'el conteo dentro del margen y la corrección no' => ['20:01:30', '20:02:30'],
        ];
    }

    public function test_una_hora_adelantada_nunca_se_rechaza_ni_en_un_dia_sin_contar(): void
    {
        $this->guardar($this->datos('2026-01-10T23:00:00+01:00', ['fecha' => '2026-01-09']));

        $this->assertSame('2026-01-09', Conteo::sole()->fecha->toDateString());
        $this->assertTrue(Conteo::sole()->tieneHoraAdelantada());
    }

    public function test_reenviar_un_conteo_adelantado_no_cambia_nada(): void
    {
        $datos = $this->datos('2026-01-11T20:00:00+01:00');
        $this->guardar($datos);
        $antes = Conteo::sole()->getAttributes();

        $this->ahoraEs('2026-01-12T08:00:00+01:00');
        $resultado = $this->guardar($datos);

        $this->assertSame(0, $resultado['nuevos']);
        $this->assertSame($antes, Conteo::sole()->getAttributes());
    }

    // --- Reenvíos y errores ---

    public function test_reenviar_no_duplica(): void
    {
        $datos = [
            $this->datos('2026-01-10T19:40:00+01:00', ['corderos' => 0]),
            $this->datos('2026-01-10T19:50:00+01:00', ['lote_id' => Lote::factory()->create()->id]),
        ];

        $this->assertSame(2, $this->guardar(...$datos)['nuevos']);
        $repetido = $this->guardar(...$datos);

        $this->assertSame(0, $repetido['nuevos']);
        $this->assertCount(2, $repetido['vigentes']);
        $this->assertSame(2, Conteo::count());
    }

    public function test_reenviar_junto_con_uno_nuevo_solo_anade_el_nuevo(): void
    {
        $viejo = $this->datos('2026-01-10T19:40:00+01:00');
        $this->guardar($viejo);

        $this->assertSame(1, $this->guardar($viejo, $this->datos('2026-01-10T19:50:00+01:00'))['nuevos']);
        $this->assertSame(2, Conteo::count());
    }

    #[DataProvider('datosDistintos')]
    public function test_el_mismo_uuid_con_otros_datos_se_rechaza(array $cambios): void
    {
        $datos = $this->datos('2026-01-10T19:40:00+01:00');
        $this->guardar($datos);

        $this->assertRechazado('conteos.0.id', 'Ya existe otro conteo con ese identificador.', [...$datos, ...$cambios]);
        $this->assertSame(10, Conteo::sole()->adultos);
    }

    public static function datosDistintos(): array
    {
        return [
            'otros adultos' => [['adultos' => 11]],
            'cero corderos en vez de sin contar' => [['corderos' => 0]],
            'otra hora' => [['contado_el' => '2026-01-10T19:41:00+01:00']],
            'otra fecha' => [['fecha' => '2026-01-09']],
        ];
    }

    public function test_si_uno_falla_no_se_guarda_ninguno_y_se_indica_su_posicion(): void
    {
        $this->assertRechazado(
            'conteos.1.fecha',
            'Ese día no se contó este lote y ya no se puede añadir.',
            $this->datos('2026-01-10T19:40:00+01:00'),
            $this->datos('2026-01-10T19:50:00+01:00', ['fecha' => '2026-01-05']),
        );
    }

    /**
     * Simula que otra petición ha guardado antes el mismo UUID: el primer
     * intento falla como lo haría la base de datos. Con dos procesos de
     * verdad se comprueba a mano en MariaDB (tests/Manual).
     */
    private function fallarAlGuardar(QueryException $error, int $veces): void
    {
        Conteo::creating(function () use ($error, &$veces) {
            if ($veces-- > 0) {
                throw $error;
            }
        });
    }

    private static function errorDeBaseDeDatos(int $codigo): QueryException
    {
        $causa = new \PDOException("Error $codigo de prueba");
        $causa->errorInfo = ['HY000', $codigo, 'Error de prueba'];

        return new QueryException('mariadb', 'insert into conteos', [], $causa);
    }

    public static function choquesConOtraPeticion(): array
    {
        return [
            'clave repetida' => [fn () => new UniqueConstraintViolationException(
                'mariadb', 'insert into conteos', [], new \Exception('Duplicate entry'),
            )],
            'error 1020 de MariaDB' => [fn () => self::errorDeBaseDeDatos(1020)],
        ];
    }

    #[DataProvider('choquesConOtraPeticion')]
    public function test_si_otra_peticion_se_adelanta_lo_intenta_otra_vez(\Closure $error): void
    {
        $this->fallarAlGuardar($error(), veces: 1);

        $resultado = $this->guardar($this->datos('2026-01-10T19:40:00+01:00'));

        $this->assertCount(1, $resultado['vigentes']);
        $this->assertSame(1, Conteo::count());
    }

    public function test_solo_lo_repite_una_vez(): void
    {
        $intentos = 0;
        Conteo::creating(function () use (&$intentos) {
            $intentos++;
            throw self::errorDeBaseDeDatos(1020);
        });

        try {
            $this->guardar($this->datos('2026-01-10T19:40:00+01:00'));
            $this->fail('Se esperaba el error de la base de datos.');
        } catch (QueryException) {
            // Un intento y una repetición: nunca se queda en un bucle.
            $this->assertSame(2, $intentos);
            $this->assertSame(0, Conteo::count());
        }
    }

    public function test_otros_errores_de_la_base_de_datos_no_se_repiten(): void
    {
        $this->fallarAlGuardar(self::errorDeBaseDeDatos(1213), veces: 1);

        $this->expectException(QueryException::class);
        $this->guardar($this->datos('2026-01-10T19:40:00+01:00'));
    }
}
