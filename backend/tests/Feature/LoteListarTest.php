<?php

namespace Tests\Feature;

use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * GET /api/lotes y GET /api/lotes/{lote}
 */
class LoteListarTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entrar();
    }

    public function test_lista_activos_y_archivados_ordenados_por_nombre(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba C']);
        Lote::factory()->archivado()->create(['nombre' => 'Lote de prueba A']);
        Lote::factory()->create(['nombre' => 'Lote de prueba B']);

        $respuesta = $this->getJson('/api/lotes')->assertOk();

        $this->assertSame(
            ['Lote de prueba A', 'Lote de prueba B', 'Lote de prueba C'],
            array_column($respuesta->json('data'), 'nombre'),
        );
        $respuesta->assertJsonPath('data.0.estado', 'archivado');
    }

    public function test_el_listado_no_pagina(): void
    {
        Lote::factory()->count(60)->create();

        $this->assertCount(60, $this->getJson('/api/lotes')->json('data'));
    }

    public function test_el_listado_no_incluye_los_usuarios(): void
    {
        Lote::factory()->create();

        $lote = $this->getJson('/api/lotes')->json('data.0');

        $this->assertArrayHasKey('nombre', $lote);
        $this->assertArrayHasKey('cuenta_corderos', $lote);
        $this->assertArrayNotHasKey('creado_por', $lote);
        $this->assertArrayNotHasKey('modificado_por', $lote);
    }

    public function test_ver_un_lote_con_sus_usuarios(): void
    {
        $creador = User::factory()->create();
        $editor = User::factory()->create();
        $lote = Lote::factory()->create([
            'nombre' => 'Lote de prueba A',
            'notas' => 'Notas de prueba',
            'creado_por' => $creador->id,
            'modificado_por' => $editor->id,
        ]);

        $this->getJson("/api/lotes/{$lote->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $lote->id)
            ->assertJsonPath('data.nombre', 'Lote de prueba A')
            ->assertJsonPath('data.notas', 'Notas de prueba')
            ->assertJsonPath('data.creado_por', ['id' => $creador->id, 'nombre' => $creador->nombre])
            ->assertJsonPath('data.modificado_por', ['id' => $editor->id, 'nombre' => $editor->nombre]);
    }

    public function test_si_el_usuario_ya_no_existe_aparece_vacio(): void
    {
        $lote = Lote::factory()->create(['creado_por' => null, 'modificado_por' => null]);

        $this->getJson("/api/lotes/{$lote->id}")
            ->assertOk()
            ->assertJsonPath('data.creado_por', null)
            ->assertJsonPath('data.modificado_por', null);
    }

    public function test_lote_inexistente(): void
    {
        $this->getJson('/api/lotes/'.Str::uuid())->assertNotFound();
    }

    public function test_un_identificador_que_no_es_uuid_responde_404(): void
    {
        $this->getJson('/api/lotes/no-es-un-uuid')->assertNotFound();
    }
}
