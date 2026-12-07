<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Enums\Origen;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/bajas
 */
class BajaCrearTest extends TestCase
{
    use ComprobarBajas, DatosDeBaja, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Animal $animal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
        // Nacida el 10/05/2021, en la explotación.
        $this->animal = Animal::factory()->create(['fecha_nacimiento' => '2021-05-10']);
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function darDeBaja(array $cambios = []): TestResponse
    {
        return $this->postJson('/api/bajas', $this->datosBaja($this->animal->id, $cambios));
    }

    /**
     * Comprueba que un intento rechazado no ha cambiado nada.
     */
    private function sinCambios(): void
    {
        $this->assertSame(EstadoAnimal::Activa, $this->animal->fresh()->estado);
        $this->assertSame(0, $this->animal->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Baja correcta ---------------------------------------------------

    public function test_baja_con_los_datos_minimos(): void
    {
        $id = (string) Str::uuid();
        $ayer = now()->subDay()->toDateString();

        $this->darDeBaja(['id' => $id])
            ->assertCreated()
            ->assertJsonPath('data.id', $this->animal->id)
            ->assertJsonPath('data.estado', 'baja')
            ->assertJsonPath('data.baja.id', $id)
            ->assertJsonPath('data.baja.motivo', 'venta')
            ->assertJsonPath('data.baja.fecha', $ayer)
            ->assertJsonPath('data.baja.causa', null)
            ->assertJsonPath('data.baja.detalle', null)
            ->assertJsonPath('data.baja.creado_por', ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre])
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id);

        $this->assertDatabaseHas('bajas', ['id' => $id, 'animal_id' => $this->animal->id, 'creado_por' => $this->usuario->id]);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_muerte_con_causa_y_detalle(): void
    {
        $this->darDeBaja(['motivo' => 'muerte', 'causa' => 'otra', 'detalle' => 'Detalle de prueba'])
            ->assertCreated()
            ->assertJsonPath('data.baja.motivo', 'muerte')
            ->assertJsonPath('data.baja.causa', 'otra')
            ->assertJsonPath('data.baja.detalle', 'Detalle de prueba');
    }

    public function test_un_uuid_en_mayusculas_se_guarda_en_minusculas(): void
    {
        $id = (string) Str::uuid();

        $this->postJson('/api/bajas', $this->datosBaja(strtoupper($this->animal->id), ['id' => strtoupper($id)]))
            ->assertCreated()
            ->assertJsonPath('data.baja.id', $id);
    }

    public function test_el_animal_sigue_en_su_lote(): void
    {
        $lote = Lote::factory()->create();
        $this->animal->forceFill(['lote_id' => $lote->id])->save();

        $this->darDeBaja()->assertCreated()->assertJsonPath('data.lote.id', $lote->id);
    }

    public function test_dar_de_baja_al_ultimo_activo_permite_archivar_el_lote(): void
    {
        $lote = Lote::factory()->create();
        $this->animal->forceFill(['lote_id' => $lote->id])->save();

        $this->darDeBaja()->assertCreated();

        $this->postJson("/api/lotes/{$lote->id}/archivar")->assertOk()->assertJsonPath('data.estado', 'archivado');
    }

    public function test_ignora_la_auditoria_enviada(): void
    {
        $otro = User::factory()->create();

        $this->darDeBaja(['creado_por' => $otro->id, 'anulada_el' => now()->toDateTimeString()])->assertCreated();

        $baja = $this->animal->fresh()->bajaVigente;
        $this->assertSame($this->usuario->id, $baja->creado_por);
        $this->assertNull($baja->anulada_el);
    }

    // --- Validación ------------------------------------------------------

    /**
     * @return array<string, array{array<string, mixed>, string, string|null}>
     */
    public static function datosNoValidos(): array
    {
        return [
            'sin motivo' => [['motivo' => null], 'motivo', 'Elige el motivo de la baja.'],
            'motivo no permitido' => [['motivo' => 'regalo'], 'motivo', 'El motivo de la baja no es válido.'],
            'muerte sin causa' => [['motivo' => 'muerte'], 'causa', 'Elige la causa de la muerte.'],
            'venta con causa' => [['causa' => 'enfermedad'], 'causa', 'La causa solo se indica en las bajas por muerte.'],
            'causa no permitida' => [['motivo' => 'muerte', 'causa' => 'rayo'], 'causa', 'La causa elegida no es válida.'],
            'detalle largo' => [['detalle' => str_repeat('a', 501)], 'detalle', 'El detalle no puede tener más de 500 caracteres.'],
            'sin fecha' => [['fecha' => null], 'fecha', 'Indica la fecha de baja.'],
            'fecha mal escrita' => [['fecha' => '10/01/2026'], 'fecha', 'La fecha de baja no es válida.'],
            'sin precisión' => [['precision_fecha' => null], 'precision_fecha', 'Elige qué se sabe de la fecha de baja.'],
            'precisión desconocida' => [['precision_fecha' => 'desconocida'], 'precision_fecha', 'Elige si la fecha de baja es exacta, de mes o de año.'],
            'sin animal' => [['animal_id' => null], 'animal_id', 'Elige el animal.'],
            'animal inexistente' => [['animal_id' => '00000000-0000-4000-8000-000000000999'], 'animal_id', 'El animal elegido no existe en el censo.'],
            'sin id' => [['id' => null], 'id', 'Falta el identificador de la baja.'],
            'id no válido' => [['id' => 'abc'], 'id', 'El identificador de la baja no es un UUID válido.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    #[DataProvider('datosNoValidos')]
    public function test_datos_no_validos(array $cambios, string $campo, string $mensaje): void
    {
        $this->darDeBaja($cambios)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => $mensaje]);

        $this->sinCambios();
    }

    public function test_la_fecha_no_puede_ser_futura(): void
    {
        $this->darDeBaja(['fecha' => now()->addDay()->toDateString()])
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser posterior a hoy.']);

        $this->sinCambios();
    }

    public function test_precision_de_mes_se_normaliza(): void
    {
        $this->darDeBaja(['fecha' => '2023-03-14', 'precision_fecha' => 'mes'])
            ->assertCreated()
            ->assertJsonPath('data.baja.fecha', '2023-03-01')
            ->assertJsonPath('data.baja.precision_fecha', 'mes');
    }

    public function test_mes_actual_con_precision_de_mes(): void
    {
        $this->darDeBaja(['fecha' => now()->toDateString(), 'precision_fecha' => 'mes'])->assertCreated();
    }

    // --- Orden de las fechas ---------------------------------------------

    public function test_antes_del_nacimiento(): void
    {
        $this->darDeBaja(['fecha' => '2021-05-01'])
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser anterior al nacimiento.']);

        $this->sinCambios();
    }

    public function test_aproximada_en_el_anio_del_nacimiento(): void
    {
        $this->darDeBaja(['fecha' => '2021-01-01', 'precision_fecha' => 'anio'])->assertCreated();
    }

    public function test_aproximada_anterior_al_nacimiento(): void
    {
        $this->darDeBaja(['fecha' => '2020-01-01', 'precision_fecha' => 'anio'])
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser anterior al nacimiento.']);
    }

    public function test_antes_de_la_compra(): void
    {
        $this->animal->forceFill(['origen' => Origen::Comprada, 'fecha_compra' => '2023-06-01'])->save();

        $this->darDeBaja(['fecha' => '2023-05-01'])
            ->assertJsonValidationErrors(['fecha' => 'La fecha de baja no puede ser anterior a la compra.']);

        $this->sinCambios();
    }

    public function test_con_nacimiento_desconocido_no_se_compara(): void
    {
        $this->animal->forceFill(['fecha_nacimiento' => null, 'precision_nacimiento' => 'desconocida'])->save();

        $this->darDeBaja(['fecha' => '2001-01-01'])->assertCreated();
    }

    // --- Animal ya de baja y UUID repetido -------------------------------

    public function test_animal_ya_de_baja(): void
    {
        $deBaja = Animal::factory()->deBaja()->create();

        $this->postJson('/api/bajas', $this->datosBaja($deBaja->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['animal_id' => 'Este animal ya está de baja.']);

        $this->assertSame(1, $deBaja->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_uuid_repetido(): void
    {
        $datos = $this->datosBaja($this->animal->id);
        $this->postJson('/api/bajas', $datos)->assertCreated();

        // La misma baja enviada otra vez (por ejemplo, un reintento).
        $this->postJson('/api/bajas', $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'Ya existe una baja con ese identificador.']);

        $this->assertSame(1, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_uuid_repetido_con_otro_animal(): void
    {
        $id = (string) Str::uuid();
        $this->darDeBaja(['id' => $id])->assertCreated();
        $otro = Animal::factory()->create();

        $this->postJson('/api/bajas', $this->datosBaja($otro->id, ['id' => $id]))
            ->assertJsonValidationErrors(['id']);

        $this->assertSame(EstadoAnimal::Activa, $otro->fresh()->estado);
        $this->assertEstadoYBajasCoinciden();
    }
}
