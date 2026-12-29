<?php

namespace Tests\Unit;

use App\Models\Material;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Nombre de la carpeta de fotos de un material. No necesita base de datos.
 */
class MaterialCarpetaTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function nombres(): array
    {
        return [
            'normal' => ['Comedero de prueba', 'comedero-de-prueba'],
            'con tildes y eñe' => ['Cañón de prueba más pequeño', 'canon-de-prueba-mas-pequeno'],
            'con símbolos no válidos en Windows' => ['Tablón: 2/3 <prueba>?', 'tablon-23-prueba'],
            'intento de salir de la carpeta' => ['../../otra', 'otra'],
            'sin ninguna letra' => ['¿?', 'material'],
            'muy largo' => [str_repeat('a', 80), str_repeat('a', 60)],
            'cortado justo en un guion' => [str_repeat('a', 59).' bbb', str_repeat('a', 59)],
        ];
    }

    #[DataProvider('nombres')]
    public function test_la_carpeta_lleva_el_nombre_y_un_codigo(string $nombre, string $esperado): void
    {
        $material = new Material(['id' => 'ab12cd34-0000-4000-8000-000000000001', 'nombre' => $nombre]);

        $this->assertSame("material/{$esperado}_ab12cd34", $material->carpetaFotos());
    }

    public function test_dos_materiales_con_el_mismo_nombre_no_comparten_carpeta(): void
    {
        $uno = new Material(['id' => 'ab12cd34-0000-4000-8000-000000000001', 'nombre' => 'Comedero de prueba']);
        $otro = new Material(['id' => 'ef56ab78-0000-4000-8000-000000000002', 'nombre' => 'Comedero de prueba']);

        $this->assertNotSame($uno->carpetaFotos(), $otro->carpetaFotos());
    }
}
