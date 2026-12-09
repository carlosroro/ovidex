<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Alta histórica (POST /api/animales con el objeto "baja"): un animal que ya
 * no está en el rebaño se crea directamente de baja, con su baja, en una sola
 * operación. Y el estado nunca se puede fijar desde los datos del animal.
 */
class AnimalAltaHistoricaTest extends TestCase
{
    use ComprobarBajas, DatosDeAnimal, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
    }

    /**
     * Datos mínimos de un alta histórica: código, sexo, nacimiento
     * desconocido y una muerte de causa desconocida en algún momento de 2019.
     *
     * @param  array<string, mixed>  $cambios  del animal
     * @param  array<string, mixed>  $cambiosBaja
     * @return array<string, mixed>
     */
    private function historica(array $cambios = [], array $cambiosBaja = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'codigo_oficial' => 'ES000000000001',
            'sexo' => 'hembra',
            'precision_nacimiento' => 'desconocida',
            'baja' => array_merge([
                'id' => (string) Str::uuid(),
                'motivo' => 'muerte',
                'causa' => 'desconocida',
                'fecha' => '2019-01-01',
                'precision_fecha' => 'anio',
            ], $cambiosBaja),
        ], $cambios);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function crear(array $datos): TestResponse
    {
        return $this->postJson('/api/animales', $datos);
    }

    /**
     * Comprueba que un alta rechazada no ha dejado nada guardado.
     */
    private function assertNadaGuardado(): void
    {
        $this->assertSame(0, Animal::count());
        $this->assertSame(0, Baja::count());
        $this->assertSame(0, MovimientoLote::count());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Alta histórica correcta -------------------------------------------

    public function test_alta_historica_con_los_datos_minimos(): void
    {
        $datos = $this->historica();

        $this->crear($datos)
            ->assertCreated()
            ->assertJsonPath('data.id', $datos['id'])
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.tipo_electronico', null)
            ->assertJsonPath('data.origen', null)
            ->assertJsonPath('data.lote', null)
            ->assertJsonPath('data.baja.id', $datos['baja']['id'])
            ->assertJsonPath('data.baja.motivo', 'muerte')
            ->assertJsonPath('data.baja.causa', 'desconocida')
            ->assertJsonPath('data.baja.fecha', '2019-01-01')
            ->assertJsonPath('data.baja.precision_fecha', 'anio')
            ->assertJsonPath('data.baja.creado_por.id', $this->usuario->id);

        $animal = Animal::findOrFail($datos['id']);
        $this->assertSame(EstadoAnimal::Baja, $animal->estado);
        $this->assertSame($this->usuario->id, $animal->creado_por);

        $baja = $animal->bajaVigente;
        $this->assertSame($datos['baja']['id'], $baja->id);
        $this->assertSame($this->usuario->id, $baja->creado_por);
        $this->assertSame($this->usuario->id, $baja->modificado_por);

        // Un animal que ya no está no entra en ningún lote ni genera movimiento.
        $this->assertSame(0, MovimientoLote::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_alta_historica_con_todos_los_datos(): void
    {
        $datos = $this->datosAnimal([
            'origen' => 'comprada',
            'fecha_compra' => '2021-06-01',
            'precision_compra' => 'exacta',
            'procedencia' => 'Procedencia de prueba',
            'baja' => [
                'id' => (string) Str::uuid(),
                'motivo' => 'venta',
                'fecha' => '2023-09-15',
                'precision_fecha' => 'exacta',
                'detalle' => 'Detalle de prueba',
            ],
        ]);

        $this->crear($datos)
            ->assertCreated()
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.tipo_electronico', 'bolo')
            ->assertJsonPath('data.fecha_compra', '2021-06-01')
            ->assertJsonPath('data.baja.motivo', 'venta')
            ->assertJsonPath('data.baja.causa', null)
            ->assertJsonPath('data.baja.detalle', 'Detalle de prueba');

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_normaliza_la_fecha_de_baja_y_el_uuid(): void
    {
        $idBaja = (string) Str::uuid();
        $datos = $this->historica([], ['id' => strtoupper($idBaja), 'fecha' => '2019-05-20', 'precision_fecha' => 'mes']);

        $this->crear($datos)
            ->assertCreated()
            ->assertJsonPath('data.baja.id', $idBaja)
            ->assertJsonPath('data.baja.fecha', '2019-05-01');

        $this->assertDatabaseHas('bajas', ['id' => $idBaja]);
    }

    public function test_la_fecha_de_compra_es_opcional(): void
    {
        $this->crear($this->historica(['origen' => 'comprada']))
            ->assertCreated()
            ->assertJsonPath('data.origen', 'comprada')
            ->assertJsonPath('data.fecha_compra', null);
    }

    public function test_un_lote_vacio_se_admite(): void
    {
        // El formulario oculta el campo Lote y puede enviarlo vacío.
        $this->crear($this->historica(['lote_id' => null]))->assertCreated();

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_campos_de_mas_en_la_baja_se_ignoran(): void
    {
        $datos = $this->historica([], [
            'anulada_el' => now()->toIso8601String(),
            'animal_id' => (string) Str::uuid(),
            'creado_por' => null,
        ]);

        $this->crear($datos)->assertCreated();

        $baja = Baja::findOrFail($datos['baja']['id']);
        $this->assertTrue($baja->estaVigente());
        $this->assertSame($datos['id'], $baja->animal_id);
        $this->assertSame($this->usuario->id, $baja->creado_por);
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Alta histórica rechazada (no se guarda nada) ----------------------

    public function test_con_lote_responde_422_y_no_guarda_nada(): void
    {
        $lote = Lote::factory()->create();

        $this->crear($this->historica(['lote_id' => $lote->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lote_id' => 'Un animal que ya no está en el rebaño no se puede poner en un lote.']);

        $this->assertNadaGuardado();
    }

    public function test_con_una_baja_no_valida_no_guarda_nada(): void
    {
        $this->crear($this->historica([], ['causa' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja.causa' => 'Elige la causa de la muerte.']);

        $this->assertNadaGuardado();
    }

    public function test_usa_los_mismos_mensajes_que_al_dar_de_baja(): void
    {
        $this->crear($this->historica([], [
            'id' => null,
            'motivo' => null,
            'causa' => null,
            'fecha' => null,
            'precision_fecha' => 'desconocida',
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'baja.id' => 'Falta el identificador de la baja.',
                'baja.motivo' => 'Elige el motivo de la baja.',
                'baja.fecha' => 'Indica la fecha de baja.',
                'baja.precision_fecha' => 'Elige si la fecha de baja es exacta, de mes o de año.',
            ]);

        $this->crear($this->historica([], ['motivo' => 'venta', 'causa' => 'vejez']))
            ->assertJsonValidationErrors(['baja.causa' => 'La causa solo se indica en las bajas por muerte.']);

        $this->crear($this->historica([], ['fecha' => now()->addDay()->toDateString(), 'precision_fecha' => 'exacta']))
            ->assertJsonValidationErrors(['baja.fecha' => 'La fecha de baja no puede ser posterior a hoy.']);

        $this->assertNadaGuardado();
    }

    public function test_un_objeto_baja_vacio_no_es_un_alta_normal(): void
    {
        // Si llega "baja", aunque sea vacío, se piden sus datos: no se crea
        // un animal activo por error.
        $this->crear($this->historica(['baja' => []]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja.id', 'baja.motivo', 'baja.fecha']);

        $this->crear($this->historica(['baja' => 'texto']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja' => 'Los datos de la baja no son válidos.']);

        $this->assertNadaGuardado();
    }

    public function test_codigo_repetido(): void
    {
        Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);

        $this->crear($this->historica())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_oficial' => 'Ya existe un animal con ese código oficial.']);

        $this->assertSame(1, Animal::count());
        $this->assertSame(0, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_identificador_de_baja_repetido(): void
    {
        $existente = Baja::factory()->create();

        $this->crear($this->historica([], ['id' => $existente->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja.id' => 'Ya existe una baja con ese identificador.']);

        $this->assertSame(1, Animal::count());
        $this->assertSame(1, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_siguen_siendo_obligatorios_el_codigo_el_sexo_y_la_precision(): void
    {
        $this->crear($this->historica(['codigo_oficial' => null, 'sexo' => null, 'precision_nacimiento' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'codigo_oficial' => 'Escribe el código oficial.',
                'sexo' => 'Elige el sexo.',
                'precision_nacimiento' => 'Elige qué se sabe de la fecha de nacimiento.',
            ]);

        $this->assertNadaGuardado();
    }

    // --- Orden de las fechas -----------------------------------------------

    public function test_la_baja_no_puede_ser_anterior_al_nacimiento(): void
    {
        $this->crear($this->historica(
            ['precision_nacimiento' => 'exacta', 'fecha_nacimiento' => '2020-03-14'],
            ['fecha' => '2020-03-13', 'precision_fecha' => 'exacta'],
        ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja.fecha' => 'La fecha de baja no puede ser anterior al nacimiento.']);

        $this->assertNadaGuardado();
    }

    public function test_con_fechas_aproximadas_solo_rechaza_lo_seguro(): void
    {
        // Nacida en junio de 2019 y muerta "en 2019": puede ser correcto.
        $this->crear($this->historica(['precision_nacimiento' => 'exacta', 'fecha_nacimiento' => '2019-06-10']))
            ->assertCreated();

        // Muerta "en 2018": seguro que es antes del nacimiento.
        $this->crear($this->historica(
            ['codigo_oficial' => 'ES000000000002', 'precision_nacimiento' => 'exacta', 'fecha_nacimiento' => '2019-06-10'],
            ['fecha' => '2018-01-01'],
        ))
            ->assertJsonValidationErrors(['baja.fecha' => 'La fecha de baja no puede ser anterior al nacimiento.']);

        $this->assertSame(1, Animal::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_la_baja_no_puede_ser_anterior_a_la_compra(): void
    {
        $this->crear($this->historica(
            ['origen' => 'comprada', 'fecha_compra' => '2021-06-01', 'precision_compra' => 'exacta'],
            ['motivo' => 'venta', 'causa' => null, 'fecha' => '2021-05-31', 'precision_fecha' => 'exacta'],
        ))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['baja.fecha' => 'La fecha de baja no puede ser anterior a la compra.']);

        $this->assertNadaGuardado();
    }

    // --- El estado no se fija desde los datos del animal -------------------

    public function test_estado_baja_enviado_sin_datos_de_baja_queda_activa(): void
    {
        $datos = $this->datosAnimal(['estado' => 'baja']);

        $this->crear($datos)
            ->assertCreated()
            ->assertJsonPath('data.estado', 'activa')
            ->assertJsonPath('data.baja', null);

        $this->assertSame(EstadoAnimal::Activa, Animal::findOrFail($datos['id'])->estado);
        $this->assertSame(0, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_con_baja_nula_es_un_alta_normal(): void
    {
        // Sin la baja, vuelven a ser obligatorios los datos de un activo.
        $this->crear($this->historica(['baja' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_electronico', 'origen']);

        $this->crear($this->datosAnimal(['baja' => null]))
            ->assertCreated()
            ->assertJsonPath('data.estado', 'activa');

        $this->assertSame(0, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_el_estado_enviado_al_editar_no_tiene_efecto(): void
    {
        $activo = Animal::factory()->create();
        $deBaja = Animal::factory()->deBaja()->create();

        foreach ([[$activo, 'baja'], [$deBaja, 'activa']] as [$animal, $estado]) {
            $this->putJson("/api/animales/{$animal->id}", $this->datosAnimal([
                'codigo_oficial' => $animal->codigo_oficial,
                'estado' => $estado,
            ]))->assertOk();
        }

        $this->assertSame(EstadoAnimal::Activa, $activo->fresh()->estado);
        $this->assertSame(EstadoAnimal::Baja, $deBaja->fresh()->estado);
        $this->assertSame(1, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Fallo a mitad -----------------------------------------------------

    public function test_si_falla_la_escritura_de_la_baja_no_queda_el_animal(): void
    {
        // La validación pasa; lo que falla es guardar la baja, después de
        // haber guardado el animal dentro de la transacción.
        Baja::creating(fn () => throw new RuntimeException('Fallo de prueba'));

        $this->crear($this->historica())->assertServerError();

        $this->assertNadaGuardado();
    }
}
