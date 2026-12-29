<?php

namespace Tests\Feature;

use App\Models\Material;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Rutas de material: sesión obligatoria y sin PUT ni DELETE.
 */
class MaterialRutasTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    private const INEXISTENTE = '00000000-0000-4000-8000-000000000001';

    #[DataProvider('rutas')]
    public function test_sin_sesion_responde_401(string $metodo, string $ruta): void
    {
        $this->comoFrontend()->json($metodo, $ruta)->assertUnauthorized();
    }

    public static function rutas(): array
    {
        return [
            'listar' => ['GET', '/api/materiales'],
            'opciones' => ['GET', '/api/materiales/opciones'],
            'ver' => ['GET', '/api/materiales/'.self::INEXISTENTE],
            'crear' => ['POST', '/api/materiales'],
            'cambiar' => ['POST', '/api/materiales/'.self::INEXISTENTE.'/cambios'],
            'subir foto' => ['POST', '/api/materiales/'.self::INEXISTENTE.'/fotos'],
        ];
    }

    public function test_un_material_que_no_existe_responde_404(): void
    {
        $this->entrar();

        $this->getJson('/api/materiales/'.self::INEXISTENTE)->assertNotFound();
        $this->postJson('/api/materiales/'.self::INEXISTENTE.'/cambios', [
            'id' => '00000000-0000-4000-8000-000000000002',
            'cambiado_el' => '2026-01-10T10:00:00+01:00',
            'campos' => ['cantidad' => 8],
        ])->assertNotFound();
        $this->getJson('/api/materiales/no-es-un-uuid')->assertNotFound();
    }

    #[DataProvider('metodosNoPermitidos')]
    public function test_no_hay_put_ni_delete(string $metodo): void
    {
        $this->entrar();
        $material = Material::factory()->create();

        $this->json($metodo, "/api/materiales/{$material->id}", ['cantidad' => 1])->assertMethodNotAllowed();

        $this->assertSame(10, $material->fresh()->cantidad);
    }

    public static function metodosNoPermitidos(): array
    {
        return ['PUT' => ['PUT'], 'PATCH' => ['PATCH'], 'DELETE' => ['DELETE']];
    }
}
