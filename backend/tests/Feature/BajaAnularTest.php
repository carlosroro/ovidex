<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/bajas/{baja}/anular
 */
class BajaAnularTest extends TestCase
{
    use ComprobarBajas, DatosDeBaja, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
    }

    public function test_anular_deja_el_animal_activo_y_conserva_la_baja(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $baja = $animal->bajaVigente;

        $this->postJson("/api/bajas/{$baja->id}/anular")
            ->assertOk()
            ->assertJsonPath('data.id', $animal->id)
            ->assertJsonPath('data.estado', 'activa')
            ->assertJsonPath('data.baja', null)
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id);

        $baja->refresh();
        $this->assertNotNull($baja->anulada_el);
        $this->assertSame($this->usuario->id, $baja->anulada_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_conserva_su_lote_si_sigue_activo(): void
    {
        $lote = Lote::factory()->create();
        $animal = Animal::factory()->enLote($lote)->deBaja()->create();

        $this->postJson("/api/bajas/{$animal->bajaVigente->id}/anular")
            ->assertOk()
            ->assertJsonPath('data.lote.id', $lote->id);

        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_sale_de_un_lote_archivado(): void
    {
        $lote = Lote::factory()->archivado()->create();
        $animal = Animal::factory()->enLote($lote)->deBaja()->create();

        $this->postJson("/api/bajas/{$animal->bajaVigente->id}/anular")
            ->assertOk()
            ->assertJsonPath('data.estado', 'activa')
            ->assertJsonPath('data.lote', null);

        $this->assertDatabaseHas('movimientos_lote', [
            'animal_id' => $animal->id,
            'lote_origen_id' => $lote->id,
            'lote_destino_id' => null,
        ]);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_anular_dos_veces_responde_bien_sin_cambiar_nada(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $baja = $animal->bajaVigente;
        $this->postJson("/api/bajas/{$baja->id}/anular")->assertOk();
        $anuladaEl = $baja->fresh()->anulada_el;

        $this->entrar();
        $this->postJson("/api/bajas/{$baja->id}/anular")
            ->assertOk()
            ->assertJsonPath('data.estado', 'activa');

        $this->assertEquals($anuladaEl, $baja->fresh()->anulada_el);
        $this->assertSame($this->usuario->id, $baja->fresh()->anulada_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_volver_a_dar_de_baja_despues_de_anular(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $this->postJson("/api/bajas/{$animal->bajaVigente->id}/anular")->assertOk();

        $this->postJson('/api/bajas', $this->datosBaja($animal->id, ['motivo' => 'sacrificio']))
            ->assertCreated()
            ->assertJsonPath('data.baja.motivo', 'sacrificio');

        $this->assertSame(EstadoAnimal::Baja, $animal->fresh()->estado);
        $this->assertSame(2, $animal->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }
}
