<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/materiales/{material}/cambios. Qué cambio vale se prueba a fondo
 * en MaterialesServicioTest; aquí, lo que entra y sale por la API.
 */
class MaterialCambiarTest extends TestCase
{
    use DatosDeMaterial, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Material $material;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-10T12:00:00+01:00');
        $this->usuario = $this->entrar();
        $this->material = $this->darDeAlta(['ubicacion' => 'Nave de prueba 1', 'precio_unitario' => '33.333333']);
    }

    public function test_cambia_solo_lo_enviado_y_devuelve_la_ficha(): void
    {
        $this->enviarCambio($this->material, '11:00', ['cantidad' => 8])
            ->assertOk()
            ->assertJsonPath('sin_aplicar', [])
            ->assertJsonPath('data.cantidad', 8)
            ->assertJsonPath('data.ubicacion', 'Nave de prueba 1')
            ->assertJsonPath('data.precio_unitario', '33.333333')
            ->assertJsonCount(2, 'data.historial')
            ->assertJsonPath('data.historial.0.cambios', [
                ['campo' => 'cantidad', 'valor_anterior' => 10, 'valor_nuevo' => 8, 'aplicado' => true],
            ]);
    }

    public function test_un_dato_opcional_se_puede_vaciar(): void
    {
        $this->enviarCambio($this->material, '11:00', ['ubicacion' => '', 'precio_unitario' => null])
            ->assertOk()
            ->assertJsonPath('data.ubicacion', null)
            ->assertJsonPath('data.precio_unitario', null);
    }

    public function test_indica_lo_que_no_se_aplica(): void
    {
        $this->enviarCambio($this->material, '11:05', ['cantidad' => 9])->assertOk();

        $this->enviarCambio($this->material, '11:00', ['cantidad' => 8, 'estado' => 'regular'])
            ->assertOk()
            ->assertJsonPath('sin_aplicar', ['cantidad'])
            ->assertJsonPath('data.cantidad', 9)
            ->assertJsonPath('data.estado', 'regular');
    }

    public function test_archivar_y_reactivar(): void
    {
        $this->enviarCambio($this->material, '11:00', ['archivado' => true])->assertOk()->assertJsonPath('data.archivado', true);
        $this->enviarCambio($this->material, '11:01', ['archivado' => false])->assertOk()->assertJsonPath('data.archivado', false);
    }

    public function test_un_reenvio_no_se_guarda_dos_veces(): void
    {
        $id = (string) Str::uuid();

        $this->enviarCambio($this->material, '11:00', ['cantidad' => 8], $id)->assertOk();
        $this->enviarCambio($this->material, '11:00', ['cantidad' => 8], $id)->assertOk()->assertJsonCount(2, 'data.historial');
        $this->enviarCambio($this->material, '11:00', ['cantidad' => 7], $id)->assertJsonValidationErrors(['id']);

        $this->assertSame(8, $this->material->fresh()->cantidad);
    }

    #[DataProvider('camposNoValidos')]
    public function test_campo_no_valido(array $campos, string $error, ?string $mensaje = null): void
    {
        // La ubicación es correcta, pero se guarda todo o nada.
        $respuesta = $this->enviarCambio($this->material, '11:00', ['ubicacion' => 'Nave de prueba 2', ...$campos])
            ->assertUnprocessable();

        $this->assertSame([$error], array_keys($respuesta->json('errors')));
        if ($mensaje !== null) {
            $this->assertSame([$mensaje], $respuesta->json('errors')[$error]);
        }
        $this->assertSame('Nave de prueba 1', $this->material->fresh()->ubicacion);
        $this->assertSame(1, $this->material->operaciones()->count());
    }

    public static function camposNoValidos(): array
    {
        return [
            'cantidad 0' => [['cantidad' => 0], 'campos.cantidad'],
            'nombre vacío' => [['nombre' => ''], 'campos.nombre', 'Escribe el nombre del material.'],
            'estado vacío' => [['estado' => null], 'campos.estado', 'Elige el estado.'],
            'precio como número' => [['precio_unitario' => 5], 'campos.precio_unitario'],
            'fecha sin precisión' => [['fecha_compra' => ['fecha' => '2021-01-01']], 'campos.fecha_compra.precision'],
            'archivado sin valor' => [['archivado' => null], 'campos.archivado'],
            'foto que no es un UUID' => [['foto_principal_id' => 'x'], 'campos.foto_principal_id'],
            'foto que no existe' => [['foto_principal_id' => '00000000-0000-4000-8000-000000000001'], 'campos.foto_principal_id'],
            'campo desconocido' => [['color' => 'rojo'], 'campos', 'Hay datos que no se pueden indicar: color.'],
            'otro autor' => [['modificado_por' => 'x'], 'campos'],
        ];
    }

    #[DataProvider('sinCampos')]
    public function test_un_cambio_sin_campos_se_rechaza(mixed $campos): void
    {
        $this->postJson("/api/materiales/{$this->material->id}/cambios", [
            'id' => (string) Str::uuid(), 'cambiado_el' => '2026-01-10T11:00:00+01:00', 'campos' => $campos,
        ])->assertUnprocessable()->assertJsonValidationErrors(['campos']);
    }

    public static function sinCampos(): array
    {
        return ['vacío' => [[]], 'null' => [null], 'un texto' => ['cantidad'], 'una lista' => [['cantidad']]];
    }

    public function test_el_autor_es_siempre_el_de_la_sesion(): void
    {
        $otra = User::factory()->create();

        $this->postJson("/api/materiales/{$this->material->id}/cambios", [
            'id' => (string) Str::uuid(),
            'cambiado_el' => '2026-01-10T11:00:00+01:00',
            'campos' => ['cantidad' => 8],
            'creado_por' => $otra->id,
        ])->assertOk()
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id)
            ->assertJsonPath('data.historial.0.autor.id', $this->usuario->id);
    }

    public function test_elegir_la_foto_principal(): void
    {
        $antigua = $this->crearFotoSinArchivo($this->material, '2026-01-01 10:00:00');
        $this->crearFotoSinArchivo($this->material, '2026-01-02 10:00:00');

        $this->enviarCambio($this->material, '11:00', ['foto_principal_id' => strtoupper($antigua->id)])
            ->assertOk()
            ->assertJsonPath('data.foto_principal_id', $antigua->id)
            ->assertJsonPath('data.foto_principal.id', $antigua->id);
    }
}
