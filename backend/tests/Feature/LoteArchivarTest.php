<?php

namespace Tests\Feature;

use App\Enums\EstadoLote;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/lotes/{lote}/archivar y POST /api/lotes/{lote}/reactivar
 */
class LoteArchivarTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
        $this->lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
    }

    public function test_archivar_un_lote_vacio(): void
    {
        $this->postJson("/api/lotes/{$this->lote->id}/archivar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'archivado')
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id);

        $this->assertSame(EstadoLote::Archivado, $this->lote->fresh()->estado);
    }

    public function test_no_se_archiva_con_animales_activos(): void
    {
        Animal::factory()->count(2)->enLote($this->lote)->create();

        $this->postJson("/api/lotes/{$this->lote->id}/archivar")
            ->assertUnprocessable()
            ->assertJsonPath('message', 'No se puede archivar un lote con animales activos.');

        $this->assertSame(EstadoLote::Activo, $this->lote->fresh()->estado);
    }

    public function test_se_archiva_con_solo_animales_de_baja(): void
    {
        $deBaja = Animal::factory()->deBaja()->enLote($this->lote)->create();

        $this->postJson("/api/lotes/{$this->lote->id}/archivar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'archivado');

        $this->assertSame($this->lote->id, $deBaja->fresh()->lote_id);
    }

    public function test_archivar_uno_ya_archivado_responde_bien_sin_cambiar_nada(): void
    {
        $otro = User::factory()->create();
        $archivado = Lote::factory()->archivado()->create(['modificado_por' => $otro->id]);

        $this->postJson("/api/lotes/{$archivado->id}/archivar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'archivado')
            ->assertJsonPath('data.modificado_por.id', $otro->id);
    }

    public function test_reactivar(): void
    {
        $archivado = Lote::factory()->archivado()->create();

        $this->postJson("/api/lotes/{$archivado->id}/reactivar")
            ->assertOk()
            ->assertJsonPath('data.estado', 'activo')
            ->assertJsonPath('data.modificado_por.id', $this->usuario->id);

        $this->assertSame(EstadoLote::Activo, $archivado->fresh()->estado);
    }

    public function test_archivar_o_reactivar_un_lote_inexistente(): void
    {
        $this->postJson('/api/lotes/'.Str::uuid().'/archivar')->assertNotFound();
        $this->postJson('/api/lotes/'.Str::uuid().'/reactivar')->assertNotFound();
    }
}
