<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use App\Models\Baja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Protección de las rutas de bajas, ausencia de borrado y bajas inexistentes.
 */
class BajaRutasTest extends TestCase
{
    use ComprobarBajas, DatosDeBaja, PeticionesDelFrontend, RefreshDatabase;

    private const NO_EXISTE = '00000000-0000-4000-8000-000000000999';

    public function test_sin_sesion_todas_las_rutas_responden_401(): void
    {
        $activo = Animal::factory()->create();
        $deBaja = Animal::factory()->deBaja()->create();
        $baja = $deBaja->bajaVigente;
        $this->comoFrontend();

        $this->postJson('/api/bajas', $this->datosBaja($activo->id))->assertUnauthorized();
        $this->putJson("/api/bajas/{$baja->id}", $this->datosBaja(null, ['motivo' => 'sacrificio']))->assertUnauthorized();
        $this->postJson("/api/bajas/{$baja->id}/anular")->assertUnauthorized();

        // Sin sesión no ha cambiado nada.
        $this->assertSame(EstadoAnimal::Activa, $activo->fresh()->estado);
        $this->assertSame(1, Baja::count());
        $this->assertTrue($baja->fresh()->estaVigente());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_no_se_puede_borrar_una_baja(): void
    {
        $this->entrar();
        $baja = Animal::factory()->deBaja()->create()->bajaVigente;

        $this->deleteJson("/api/bajas/{$baja->id}")->assertMethodNotAllowed();
        $this->deleteJson('/api/bajas')->assertMethodNotAllowed();

        $this->assertModelExists($baja);
    }

    public function test_no_hay_listado_ni_ficha_de_bajas(): void
    {
        $this->entrar();
        $baja = Animal::factory()->deBaja()->create()->bajaVigente;

        $this->getJson('/api/bajas')->assertMethodNotAllowed();
        $this->getJson("/api/bajas/{$baja->id}")->assertMethodNotAllowed();
    }

    public function test_baja_inexistente(): void
    {
        $this->entrar();

        $this->putJson('/api/bajas/'.self::NO_EXISTE, $this->datosBaja(null))->assertNotFound();
        $this->postJson('/api/bajas/'.self::NO_EXISTE.'/anular')->assertNotFound();
    }

    public function test_un_identificador_que_no_es_uuid_responde_404(): void
    {
        $this->entrar();

        $this->postJson('/api/bajas/abc/anular')->assertNotFound();
    }
}
