<?php

namespace Tests\Feature;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Enums\TipoOperacionMaterial;
use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Tablas y modelos del material y de su historial.
 */
class MaterialTablaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function precios(): array
    {
        return [
            'seis decimales' => ['33.333333', '33.333333'],
            'dos decimales' => ['12.50', '12.500000'],
            'sin decimales' => ['7', '7.000000'],
            'el más pequeño' => ['0.000001', '0.000001'],
            'el más grande' => ['9999999.999999', '9999999.999999'],
            'cero' => ['0', '0.000000'],
        ];
    }

    #[DataProvider('precios')]
    public function test_el_precio_se_lee_como_texto_sin_perder_decimales(string $guardado, string $leido): void
    {
        $material = Material::factory()->conPrecio($guardado)->create()->fresh();

        $this->assertSame($leido, $material->precio_unitario);
    }

    public function test_sin_precio_es_distinto_de_precio_cero(): void
    {
        $this->assertNull(Material::factory()->create()->fresh()->precio_unitario);
    }

    public function test_normaliza_el_nombre_y_la_ubicacion(): void
    {
        $material = Material::factory()->create([
            'nombre' => "  Comedero \u{00A0} de   prueba ",
            'ubicacion' => ' Nave   de prueba 1 ',
        ])->fresh();

        $this->assertSame('Comedero de prueba', $material->nombre);
        $this->assertSame('Nave de prueba 1', $material->ubicacion);
        $this->assertNull(Material::factory()->create(['ubicacion' => '   '])->fresh()->ubicacion);
    }

    public function test_admite_dos_materiales_con_el_mismo_nombre(): void
    {
        Material::factory()->count(2)->create(['nombre' => 'Comedero de prueba']);

        $this->assertSame(2, Material::where('nombre', 'Comedero de prueba')->count());
    }

    public function test_lo_que_decide_el_servidor_no_es_asignable_en_bloque(): void
    {
        $usuario = User::factory()->create();

        $material = new Material([
            'cantidad' => 10,
            'archivado' => true,
            'foto_principal_id' => fake()->uuid(),
            'ultimo_cambio_el' => now(),
            'creado_por' => $usuario->id,
            'modificado_por' => $usuario->id,
        ]);
        $operacion = new OperacionMaterial(['ordenado_el' => now(), 'creado_por' => $usuario->id]);

        $this->assertSame(['cantidad' => 10], $material->getAttributes());
        $this->assertSame([], $operacion->getAttributes());
    }

    public function test_cada_cambio_conserva_el_tipo_de_su_valor(): void
    {
        $operacion = $this->operacion(Material::factory()->create());
        $valores = [
            'cantidad' => 8,
            'archivado' => false,
            'precio_unitario' => '33.333333',
            'fecha_compra' => ['fecha' => '2021-01-01', 'precision' => 'anio'],
            'ubicacion' => null,
        ];

        foreach ($valores as $campo => $valor) {
            $operacion->cambios()->create(['campo' => $campo, 'valor_nuevo' => $valor, 'aplicado' => true]);
        }

        // assertEquals no distinguiría 8 de "8": se compara campo a campo.
        $leidos = $operacion->fresh()->cambios->pluck('valor_nuevo', 'campo');
        foreach ($valores as $campo => $valor) {
            $this->assertSame($valor, $leidos[$campo], $campo);
        }
    }

    public function test_un_campo_no_se_repite_en_la_misma_operacion(): void
    {
        $operacion = $this->operacion(Material::factory()->create());
        $operacion->cambios()->create(['campo' => 'cantidad', 'valor_nuevo' => 8, 'aplicado' => true]);

        $this->expectException(UniqueConstraintViolationException::class);

        $operacion->cambios()->create(['campo' => 'cantidad', 'valor_nuevo' => 9, 'aplicado' => true]);
    }

    public function test_no_se_puede_borrar_un_material_con_historial(): void
    {
        $material = Material::factory()->create();
        $this->operacion($material);

        $this->expectException(QueryException::class);

        $material->delete();
    }

    public function test_todas_las_categorias_y_estados_tienen_texto_y_caben_en_su_columna(): void
    {
        foreach (CategoriaMaterial::cases() as $categoria) {
            $this->assertNotSame('', $categoria->texto());
            $this->assertLessThanOrEqual(20, strlen($categoria->value));
        }
        foreach (EstadoMaterial::cases() as $estado) {
            $this->assertNotSame('', $estado->texto());
            $this->assertLessThanOrEqual(15, strlen($estado->value));
        }

        $this->assertSame(CategoriaMaterial::Otros, last(CategoriaMaterial::cases()));
    }

    private function operacion(Material $material): OperacionMaterial
    {
        $operacion = new OperacionMaterial([
            'material_id' => $material->id,
            'tipo' => TipoOperacionMaterial::Edicion,
            'cambiado_el' => now(),
        ]);
        $operacion->ordenado_el = now();
        $operacion->save();

        return $operacion;
    }
}
