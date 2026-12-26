<?php

namespace Tests\Feature;

use App\Models\Conteo;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeConteo;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/conteos. Las reglas de fechas y horas se prueban a fondo en
 * ConteosServicioTest; aquí, lo que entra y sale por la API.
 */
class ConteoGuardarTest extends TestCase
{
    use DatosDeConteo, PeticionesDelFrontend, RefreshDatabase;

    private const HORA = '2026-01-10T19:50:00+01:00';

    private User $usuario;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-10T20:00:00+01:00');
        $this->usuario = $this->entrar();
        $this->lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
    }

    private function enviar(array ...$conteos): TestResponse
    {
        return $this->postJson('/api/conteos', ['conteos' => $conteos]);
    }

    public function test_guarda_un_conteo_y_lo_devuelve(): void
    {
        $datos = $this->datosConteo($this->lote, self::HORA, ['adultos_esperados' => 12, 'corderos' => 5]);

        $this->enviar($datos)
            ->assertCreated()
            ->assertExactJson(['data' => [[
                'id' => $datos['id'],
                'lote' => ['id' => $this->lote->id, 'nombre' => 'Lote de prueba A'],
                'fecha' => '2026-01-10',
                'contado_el' => '2026-01-10T18:50:00+00:00',
                'ordenado_el' => '2026-01-10T18:50:00+00:00',
                'hora_adelantada' => false,
                'adultos' => 10,
                'adultos_esperados' => 12,
                // Los corderos van sin esperados ni diferencia.
                'corderos' => 5,
                'lotes_previstos' => 1,
                'vigente' => true,
                'sustituidos' => 0,
                'creado_por' => ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre],
            ]]]);
    }

    public function test_a_las_00_30_hora_local_cae_en_el_dia_del_movil(): void
    {
        $this->travelTo('2026-01-11T00:30:00+01:00');

        $this->enviar($this->datosConteo($this->lote, '2026-01-11T00:30:00+01:00'))
            ->assertCreated()
            ->assertJsonPath('data.0.fecha', '2026-01-11')
            // El mismo instante, en UTC: el móvil lo vuelve a mostrar a las 00:30.
            ->assertJsonPath('data.0.contado_el', '2026-01-10T23:30:00+00:00');

        $this->getJson('/api/conteos/2026-01-11')->assertJsonCount(1, 'data');
        $this->getJson('/api/conteos/2026-01-10')->assertJsonCount(0, 'data');
    }

    public function test_corderos_sin_enviar_o_vacios_quedan_sin_contar_y_cero_es_cero(): void
    {
        $sinEnviar = Arr::except($this->datosConteo($this->lote, self::HORA), 'corderos');
        $this->enviar($sinEnviar)->assertCreated()->assertJsonPath('data.0.corderos', null);

        $otro = Lote::factory()->create();
        $this->enviar($this->datosConteo($otro, self::HORA, ['corderos' => 0]))
            ->assertCreated()
            ->assertJsonPath('data.0.corderos', 0);
    }

    #[DataProvider('datosNoValidos')]
    public function test_datos_no_validos(array $cambios, string $campo, string $mensaje): void
    {
        $this->enviar($this->datosConteo($this->lote, self::HORA, $cambios))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(["conteos.0.$campo" => $mensaje]);

        $this->assertSame(0, Conteo::count());
    }

    public static function datosNoValidos(): array
    {
        $rango = 'El número de adultos tiene que estar entre 0 y 9999.';
        $hora = 'La hora del conteo no es válida o le falta la diferencia horaria.';

        return [
            'sin adultos' => [['adultos' => null], 'adultos', 'Escribe el número de adultos.'],
            'adultos negativos' => [['adultos' => -1], 'adultos', $rango],
            'demasiados adultos' => [['adultos' => 10000], 'adultos', $rango],
            'adultos con decimales' => [['adultos' => 1.5], 'adultos', 'El número de adultos tiene que ser un número entero.'],
            'corderos negativos' => [['corderos' => -1], 'corderos', 'El número de corderos tiene que estar entre 0 y 9999.'],
            'sin esperados' => [['adultos_esperados' => null], 'adultos_esperados', 'Falta el número de adultos esperados.'],
            'cero lotes previstos' => [['lotes_previstos' => 0], 'lotes_previstos', 'El número de lotes previstos tiene que estar entre 1 y 9999.'],
            'identificador no válido' => [['id' => 'abc'], 'id', 'El identificador del conteo no es un UUID válido.'],
            'lote inexistente' => [['lote_id' => '00000000-0000-4000-8000-000000000000'], 'lote_id', 'Ese lote no existe.'],
            'fecha no válida' => [['fecha' => '2026-02-31'], 'fecha', 'La fecha no es válida.'],
            'hora sin diferencia horaria' => [['contado_el' => '2026-01-10T19:50:00'], 'contado_el', $hora],
            'hora no válida' => [['contado_el' => 'ayer'], 'contado_el', $hora],
        ];
    }

    #[DataProvider('listasNoValidas')]
    public function test_la_lista_tiene_que_traer_conteos(mixed $conteos): void
    {
        $this->postJson('/api/conteos', ['conteos' => $conteos])->assertUnprocessable();
    }

    public static function listasNoValidas(): array
    {
        return [
            'vacía' => [[]],
            'no es una lista' => ['texto'],
            'elementos que no son conteos' => [['texto', 3]],
            'más de 100' => [array_fill(0, 101, [])],
        ];
    }

    public function test_el_error_indica_la_posicion_y_no_se_guarda_ninguno(): void
    {
        $this->enviar(
            $this->datosConteo($this->lote, self::HORA),
            $this->datosConteo(Lote::factory()->create(), self::HORA, ['adultos' => null]),
            $this->datosConteo(Lote::factory()->create(), self::HORA),
        )
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['conteos.1.adultos']);

        $this->assertSame(0, Conteo::count());
    }

    public function test_las_reglas_del_servicio_tambien_indican_la_posicion(): void
    {
        $this->enviar(
            $this->datosConteo($this->lote, self::HORA),
            $this->datosConteo($this->lote, self::HORA, ['fecha' => '2026-01-05']),
        )
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors([
                'conteos.1.fecha' => 'Ese día no se contó este lote y ya no se puede añadir.',
            ]);

        $this->assertSame(0, Conteo::count());
    }

    public function test_el_autor_y_la_hora_de_orden_no_se_pueden_fijar_desde_la_peticion(): void
    {
        $otraPersona = User::factory()->create();

        $this->enviar($this->datosConteo($this->lote, self::HORA, [
            'creado_por' => $otraPersona->id,
            'ordenado_el' => '2030-01-01T00:00:00+01:00',
        ]))->assertCreated();

        $conteo = Conteo::sole();
        $this->assertSame($this->usuario->id, $conteo->creado_por);
        $this->assertSame('2026-01-10 18:50:00', $conteo->ordenado_el->toDateTimeString());
    }

    public function test_admite_un_lote_archivado_y_corderos_en_uno_que_no_los_cuenta(): void
    {
        $archivado = Lote::factory()->archivado()->create(['cuenta_corderos' => false]);

        $this->enviar($this->datosConteo($archivado, self::HORA, ['corderos' => 5]))
            ->assertCreated()
            ->assertJsonPath('data.0.corderos', 5);
    }

    public function test_una_hora_adelantada_se_guarda_y_se_marca(): void
    {
        $this->enviar($this->datosConteo($this->lote, '2026-01-10T21:00:00+01:00'))
            ->assertCreated()
            ->assertJsonPath('data.0.hora_adelantada', true)
            ->assertJsonPath('data.0.contado_el', '2026-01-10T20:00:00+00:00')
            ->assertJsonPath('data.0.ordenado_el', '2026-01-10T19:00:00+00:00');
    }

    public function test_reenviar_responde_200_con_lo_mismo_y_no_duplica(): void
    {
        $datos = $this->datosConteo($this->lote, self::HORA);
        $primera = $this->enviar($datos)->assertCreated()->json();

        // También si el UUID llega en mayúsculas.
        $segunda = $this->enviar([...$datos, 'id' => Str::upper($datos['id'])])->assertOk()->json();

        $this->assertSame($primera, $segunda);
        $this->assertSame(1, Conteo::count());
    }

    public function test_si_se_agotan_los_intentos_responde_500_y_se_puede_reenviar(): void
    {
        $fallos = 2;
        Conteo::creating(function () use (&$fallos) {
            if ($fallos-- > 0) {
                throw new UniqueConstraintViolationException(
                    'mariadb', 'insert into conteos', [], new \Exception('Duplicate entry'),
                );
            }
        });
        $datos = $this->datosConteo($this->lote, self::HORA);

        $this->enviar($datos)->assertInternalServerError();
        $this->assertSame(0, Conteo::count());

        // El móvil conserva el conteo y lo vuelve a enviar tal cual.
        $this->enviar($datos)->assertCreated();
        $this->assertSame(1, Conteo::count());
    }

    public function test_reenviar_junto_con_uno_nuevo_responde_201(): void
    {
        $datos = $this->datosConteo($this->lote, self::HORA);
        $this->enviar($datos);

        $this->enviar($datos, $this->datosConteo(Lote::factory()->create(), self::HORA))
            ->assertCreated()
            ->assertJsonCount(2, 'data');
    }

    public function test_devuelve_el_conteo_de_la_otra_persona_si_es_el_que_vale(): void
    {
        $otraPersona = User::factory()->create(['nombre' => 'Persona de prueba']);
        Conteo::factory()->for($this->lote)->for($otraPersona, 'creador')
            ->contadoEl('2026-01-10 18:55')->create(['adultos' => 11]);

        $this->enviar($this->datosConteo($this->lote, self::HORA))
            ->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.adultos', 11)
            ->assertJsonPath('data.0.creado_por.nombre', 'Persona de prueba')
            ->assertJsonPath('data.0.sustituidos', 1);
    }
}
