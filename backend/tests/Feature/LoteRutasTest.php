<?php

namespace Tests\Feature;

use App\Enums\EstadoLote;
use App\Models\Lote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Protección de las rutas de lotes y ausencia de borrado.
 */
class LoteRutasTest extends TestCase
{
    use DatosDeLote, PeticionesDelFrontend, RefreshDatabase;

    public function test_sin_sesion_todas_las_rutas_responden_401(): void
    {
        $lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
        $this->comoFrontend();

        $this->getJson('/api/lotes')->assertUnauthorized();
        $this->getJson("/api/lotes/{$lote->id}")->assertUnauthorized();
        $this->postJson('/api/lotes', $this->datosLote(['nombre' => 'Lote de prueba B']))->assertUnauthorized();
        $this->putJson("/api/lotes/{$lote->id}", $this->datosLote(['nombre' => 'Otro']))->assertUnauthorized();
        $this->postJson("/api/lotes/{$lote->id}/archivar")->assertUnauthorized();
        $this->postJson("/api/lotes/{$lote->id}/reactivar")->assertUnauthorized();

        // Sin sesión no se ha creado ni cambiado nada.
        $this->assertSame(1, Lote::count());
        $lote->refresh();
        $this->assertSame('Lote de prueba A', $lote->nombre);
        $this->assertSame(EstadoLote::Activo, $lote->estado);
    }

    public function test_no_se_puede_borrar_un_lote(): void
    {
        $this->entrar();
        $lote = Lote::factory()->create();

        $this->deleteJson("/api/lotes/{$lote->id}")->assertMethodNotAllowed();

        $this->assertModelExists($lote);
    }

    public function test_tampoco_se_puede_borrar_la_lista(): void
    {
        $this->entrar();
        Lote::factory()->create();

        $this->deleteJson('/api/lotes')->assertMethodNotAllowed();

        $this->assertSame(1, Lote::count());
    }
}
