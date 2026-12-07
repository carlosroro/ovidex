<?php

namespace Tests\Feature;

use App\Enums\EstadoLote;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/lotes
 */
class LoteCrearTest extends TestCase
{
    use DatosDeLote, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function crear(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/lotes', $this->datosLote($cambios));
    }

    // --- Alta correcta -----------------------------------------------------

    public function test_crea_el_lote_con_el_uuid_recibido(): void
    {
        $id = (string) Str::uuid();

        $this->crear(['id' => $id, 'notas' => 'Notas de prueba', 'cuenta_corderos' => true])
            ->assertCreated()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.nombre', 'Lote de prueba A')
            ->assertJsonPath('data.notas', 'Notas de prueba')
            ->assertJsonPath('data.cuenta_corderos', true)
            ->assertJsonPath('data.estado', 'activo');

        $this->assertDatabaseHas('lotes', ['id' => $id, 'nombre' => 'Lote de prueba A']);
    }

    public function test_con_los_datos_minimos_queda_activo_sin_notas_y_sin_corderos(): void
    {
        $id = (string) Str::uuid();

        $this->postJson('/api/lotes', ['id' => $id, 'nombre' => 'Lote mínimo'])
            ->assertCreated()
            ->assertJsonPath('data.notas', null)
            ->assertJsonPath('data.cuenta_corderos', false)
            ->assertJsonPath('data.estado', 'activo');
    }

    public function test_un_uuid_en_mayusculas_se_guarda_en_minusculas(): void
    {
        $id = (string) Str::uuid();

        $this->crear(['id' => strtoupper($id)])->assertCreated()->assertJsonPath('data.id', $id);
    }

    public function test_guarda_quien_lo_crea_y_queda_activo_aunque_se_envie_otra_cosa(): void
    {
        $otro = User::factory()->create();

        $respuesta = $this->crear([
            'estado' => 'archivado',
            'creado_por' => $otro->id,
            'modificado_por' => $otro->id,
        ]);

        $respuesta->assertCreated()
            ->assertJsonPath('data.estado', 'activo')
            ->assertJsonPath('data.creado_por', ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre])
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id);

        $lote = Lote::findOrFail($respuesta->json('data.id'));
        $this->assertSame(EstadoLote::Activo, $lote->estado);
        $this->assertSame($this->usuario->id, $lote->creado_por);
    }

    // --- Nombre ------------------------------------------------------------

    public function test_el_nombre_se_guarda_sin_espacios_sobrantes(): void
    {
        $this->crear(['nombre' => "  Lote   de\u{00A0}prueba A "])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Lote de prueba A');
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function nombresVacios(): array
    {
        return [
            'sin nombre' => [null],
            'texto vacío' => [''],
            'solo espacios' => ['   '],
        ];
    }

    #[DataProvider('nombresVacios')]
    public function test_el_nombre_es_obligatorio(mixed $nombre): void
    {
        $this->crear(['nombre' => $nombre])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Escribe el nombre del lote.']);

        $this->assertSame(0, Lote::count());
    }

    public function test_el_nombre_no_puede_pasar_de_40_caracteres(): void
    {
        $this->crear(['nombre' => str_repeat('a', 40)])->assertCreated();

        $this->crear(['nombre' => str_repeat('b', 41)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'El nombre no puede tener más de 40 caracteres.']);
    }

    public function test_el_nombre_se_cuenta_despues_de_quitar_los_espacios(): void
    {
        // 40 caracteres de verdad, con espacios sobrantes alrededor.
        $this->crear(['nombre' => '   '.str_repeat('a', 40).'   '])->assertCreated();
    }

    public function test_nombre_repetido_con_otras_mayusculas(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba A']);

        $this->crear(['nombre' => 'lote DE prueba a'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Ya existe un lote con ese nombre.']);

        $this->assertSame(1, Lote::count());
    }

    public function test_nombre_repetido_de_un_lote_archivado(): void
    {
        Lote::factory()->archivado()->create(['nombre' => 'Lote de prueba B']);

        $this->crear(['nombre' => 'Lote de prueba B'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Ya existe un lote con ese nombre.']);
    }

    public function test_nombre_repetido_tras_normalizar_los_espacios(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba A']);

        $this->crear(['nombre' => ' Lote  de prueba  A'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);
    }

    // --- Otros campos ------------------------------------------------------

    public function test_las_notas_no_pueden_pasar_de_2000_caracteres(): void
    {
        $this->crear(['notas' => str_repeat('a', 2001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['notas' => 'Las notas no pueden tener más de 2000 caracteres.']);
    }

    public function test_cuenta_corderos_tiene_que_ser_si_o_no(): void
    {
        $this->crear(['cuenta_corderos' => 'quizá'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cuenta_corderos']);
    }

    // --- Identificador -----------------------------------------------------

    public function test_el_identificador_es_obligatorio_y_tiene_que_ser_un_uuid(): void
    {
        $this->crear(['id' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'Falta el identificador del lote.']);

        $this->crear(['id' => 'no-es-un-uuid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'El identificador del lote no es un UUID válido.']);
    }

    public function test_el_mismo_uuid_dos_veces_no_duplica_el_lote(): void
    {
        $id = (string) Str::uuid();

        $this->crear(['id' => $id, 'nombre' => 'Lote de prueba A'])->assertCreated();
        $this->crear(['id' => $id, 'nombre' => 'Lote de prueba B'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'Ya existe un lote con ese identificador.']);

        $this->assertSame(1, Lote::count());
    }
}
