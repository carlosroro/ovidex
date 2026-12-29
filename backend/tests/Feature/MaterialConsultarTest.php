<?php

namespace Tests\Feature;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Models\Material;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * GET /api/materiales, /api/materiales/opciones y /api/materiales/{material}.
 */
class MaterialConsultarTest extends TestCase
{
    use DatosDeMaterial, PeticionesDelFrontend, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-10T12:00:00+01:00');
        $this->entrar();
    }

    public function test_listado_completo_por_nombre_con_los_archivados(): void
    {
        Material::factory()->create(['nombre' => 'C de prueba']);
        Material::factory()->archivado()->create(['nombre' => 'A de prueba']);
        Material::factory()->conPrecio('0.5')->create(['nombre' => 'B de prueba']);

        $respuesta = $this->getJson('/api/materiales')->assertOk()->assertJsonCount(3, 'data');

        $this->assertSame(['A de prueba', 'B de prueba', 'C de prueba'], $respuesta->json('data.*.nombre'));
        $this->assertSame([true, false, false], $respuesta->json('data.*.archivado'));
        $this->assertSame('0.500000', $respuesta->json('data.1.precio_unitario'));
        foreach (['fotos', 'historial', 'creado_por', 'modificado_por'] as $soloEnLaFicha) {
            $this->assertArrayNotHasKey($soloEnLaFicha, $respuesta->json('data.0'));
        }
    }

    public function test_foto_principal_en_el_listado(): void
    {
        $sinElegir = Material::factory()->create(['nombre' => 'A de prueba']);
        $this->crearFotoSinArchivo($sinElegir, '2026-01-01 10:00:00');
        $reciente = $this->crearFotoSinArchivo($sinElegir, '2026-01-03 10:00:00');
        $this->crearFotoSinArchivo($sinElegir, '2026-01-02 10:00:00');

        $elegida = Material::factory()->create(['nombre' => 'B de prueba']);
        $antigua = $this->crearFotoSinArchivo($elegida, '2026-01-01 10:00:00');
        $this->crearFotoSinArchivo($elegida, '2026-01-03 10:00:00');
        $elegida->forceFill(['foto_principal_id' => $antigua->id])->save();

        Material::factory()->create(['nombre' => 'C de prueba']);

        $respuesta = $this->getJson('/api/materiales')->assertOk();

        $this->assertSame([$reciente->id, $antigua->id, null], array_map(
            fn (array $material) => $material['foto_principal']['id'] ?? null, $respuesta->json('data'),
        ));
        $this->assertSame([null, $antigua->id, null], $respuesta->json('data.*.foto_principal_id'));
    }

    public function test_el_listado_no_hace_una_consulta_por_material(): void
    {
        $contar = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/materiales')->assertOk();

            return count(DB::getQueryLog());
        };

        $crear = function (): void {
            $material = Material::factory()->create();
            $foto = $this->crearFotoSinArchivo($material, '2026-01-01 10:00:00');
            $material->forceFill(['foto_principal_id' => $foto->id])->save();
        };

        $crear();
        $conUno = $contar();
        array_map($crear, range(1, 5));

        $this->assertSame($conUno, $contar());
    }

    public function test_ficha_con_fotos_e_historial_de_lo_mas_reciente_a_lo_mas_antiguo(): void
    {
        $material = $this->darDeAlta();
        $antigua = $this->crearFotoSinArchivo($material, '2026-01-01 10:00:00');
        $reciente = $this->crearFotoSinArchivo($material, '2026-01-02 10:00:00');
        // Llegan al revés de como se hicieron.
        $this->enviarCambio($material, '11:05', ['cantidad' => 9]);
        $this->enviarCambio($material, '11:00', ['cantidad' => 8]);

        $datos = $this->getJson("/api/materiales/{$material->id}")->assertOk()->json('data');

        $this->assertSame([$reciente->id, $antigua->id], array_column($datos['fotos'], 'id'));
        $this->assertSame($reciente->id, $datos['foto_principal']['id']);
        $this->assertSame(['edicion', 'edicion', 'alta'], array_column($datos['historial'], 'tipo'));
        $this->assertSame('2026-01-10T10:05:00+00:00', $datos['historial'][0]['cambiado_el']);
        $this->assertSame('2026-01-10T11:00:00+00:00', $datos['historial'][0]['recibido_el']);
        $this->assertFalse($datos['historial'][0]['hora_adelantada']);
        $this->assertFalse($datos['historial'][1]['cambios'][0]['aplicado']);
        $this->assertSame(
            ['nombre', 'categoria', 'cantidad', 'ubicacion', 'estado', 'fecha_compra', 'precio_unitario', 'notas'],
            array_column($datos['historial'][2]['cambios'], 'campo'),
        );
    }

    public function test_una_hora_adelantada_se_marca_en_el_historial(): void
    {
        $this->enviarCambio($this->darDeAlta(), '13:00', ['cantidad' => 8])
            ->assertOk()
            ->assertJsonPath('data.historial.0.hora_adelantada', true)
            ->assertJsonPath('data.historial.0.cambiado_el', '2026-01-10T12:00:00+00:00')
            ->assertJsonPath('data.historial.0.ordenado_el', '2026-01-10T11:00:00+00:00');
    }

    public function test_opciones_iguales_a_las_enumeraciones(): void
    {
        $datos = $this->getJson('/api/materiales/opciones')->assertOk()->json('data');

        $this->assertSame(array_column(CategoriaMaterial::cases(), 'value'), array_column($datos['categorias'], 'valor'));
        $this->assertSame(array_column(EstadoMaterial::cases(), 'value'), array_column($datos['estados'], 'valor'));
        $this->assertSame(
            ['Tablones', 'Dornajos', 'Comederos', 'Bebederos', 'Herramientas', 'Maquinaria', 'Otros'],
            array_column($datos['categorias'], 'texto'),
        );
        $this->assertSame(['Nuevo', 'Bueno', 'Regular', 'Para reparar'], array_column($datos['estados'], 'texto'));
    }
}
