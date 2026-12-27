<?php

namespace Tests\Feature;

use App\Models\Conteo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Rutas de conteos: sesión obligatoria y sin editar ni borrar.
 */
class ConteoRutasTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    #[DataProvider('rutas')]
    public function test_sin_sesion_responde_401(string $metodo, string $ruta): void
    {
        $this->comoFrontend()->json($metodo, $ruta)->assertUnauthorized();
    }

    public static function rutas(): array
    {
        return [
            'guardar' => ['POST', '/api/conteos'],
            'periodo' => ['GET', '/api/conteos?desde=2026-01-01&hasta=2026-01-31'],
            'día' => ['GET', '/api/conteos/2026-01-10'],
        ];
    }

    #[DataProvider('metodosNoPermitidos')]
    public function test_no_se_puede_editar_ni_borrar(string $metodo, string $ruta): void
    {
        $this->entrar();
        $conteo = Conteo::factory()->contadoEl('2026-01-10 20:00')->create();

        $this->json($metodo, $ruta, ['adultos' => 1])->assertMethodNotAllowed();

        $this->assertSame(10, $conteo->fresh()->adultos);
    }

    public static function metodosNoPermitidos(): array
    {
        return [
            'editar un día' => ['PUT', '/api/conteos/2026-01-10'],
            'borrar un día' => ['DELETE', '/api/conteos/2026-01-10'],
            'borrar todos' => ['DELETE', '/api/conteos'],
        ];
    }

    public function test_una_fecha_que_no_existe_responde_404(): void
    {
        $this->entrar();

        $this->getJson('/api/conteos/2026-02-31')->assertNotFound();
        $this->getJson('/api/conteos/hoy')->assertNotFound();
    }
}
