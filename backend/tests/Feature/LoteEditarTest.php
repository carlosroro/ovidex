<?php

namespace Tests\Feature;

use App\Enums\EstadoLote;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * PUT /api/lotes/{lote}
 */
class LoteEditarTest extends TestCase
{
    use DatosDeLote, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $creador = User::factory()->create();
        $this->lote = Lote::factory()->create([
            'nombre' => 'Lote de prueba A',
            'creado_por' => $creador->id,
            'modificado_por' => $creador->id,
        ]);

        $this->usuario = $this->entrar();
    }

    /**
     * @param  array<string, mixed>  $cambios
     */
    private function editar(array $cambios = [], ?Lote $lote = null): TestResponse
    {
        $lote ??= $this->lote;

        return $this->putJson("/api/lotes/{$lote->id}", $this->datosLote(['id' => $lote->id, ...$cambios]));
    }

    public function test_cambia_los_datos(): void
    {
        $this->editar(['nombre' => 'Lote de prueba Z', 'notas' => 'Notas nuevas', 'cuenta_corderos' => true])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Lote de prueba Z')
            ->assertJsonPath('data.notas', 'Notas nuevas')
            ->assertJsonPath('data.cuenta_corderos', true);

        $this->lote->refresh();
        $this->assertSame('Lote de prueba Z', $this->lote->nombre);
        $this->assertTrue($this->lote->cuenta_corderos);
    }

    public function test_conservar_su_propio_nombre_no_es_repetido(): void
    {
        $this->editar(['nombre' => 'Lote de prueba A'])->assertOk();
    }

    public function test_cambiar_solo_las_mayusculas_de_su_propio_nombre(): void
    {
        $this->editar(['nombre' => 'LOTE DE PRUEBA A'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'LOTE DE PRUEBA A');
    }

    public function test_no_puede_usar_el_nombre_de_otro_lote(): void
    {
        Lote::factory()->create(['nombre' => 'Lote de prueba B']);

        $this->editar(['nombre' => 'lote de prueba b'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Ya existe un lote con ese nombre.']);

        $this->assertSame('Lote de prueba A', $this->lote->fresh()->nombre);
    }

    public function test_actualiza_solo_quien_lo_modifico(): void
    {
        $creador = $this->lote->creado_por;

        $this->editar(['notas' => 'Otra cosa'])
            ->assertOk()
            ->assertJsonPath('data.creado_por.id', $creador)
            ->assertJsonPath('data.modificado_por', ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre]);

        $this->lote->refresh();
        $this->assertSame($creador, $this->lote->creado_por);
        $this->assertSame($this->usuario->id, $this->lote->modificado_por);
    }

    public function test_no_cambia_el_identificador_ni_el_estado(): void
    {
        $this->editar(['id' => (string) Str::uuid(), 'estado' => 'archivado'])
            ->assertOk()
            ->assertJsonPath('data.id', $this->lote->id)
            ->assertJsonPath('data.estado', 'activo');

        $this->assertSame(1, Lote::count());
        $this->assertSame(EstadoLote::Activo, $this->lote->fresh()->estado);
    }

    public function test_sin_enviar_cuenta_corderos_se_siguen_contando(): void
    {
        $this->lote->update(['cuenta_corderos' => true]);

        $this->patchJson("/api/lotes/{$this->lote->id}", ['nombre' => 'Lote de prueba Z'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Lote de prueba Z')
            ->assertJsonPath('data.cuenta_corderos', true);
    }

    public function test_un_formulario_abierto_desde_antes_no_deshace_lo_de_otra_persona(): void
    {
        $this->patchJson("/api/lotes/{$this->lote->id}", ['nombre' => 'Lote de prueba Z'])->assertOk();

        // La segunda persona aún veía el nombre anterior
        $segunda = $this->entrar();
        $this->patchJson("/api/lotes/{$this->lote->id}", ['notas' => 'Notas nuevas'])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Lote de prueba Z')
            ->assertJsonPath('data.notas', 'Notas nuevas')
            ->assertJsonPath('data.modificado_por.id', $segunda->id);
    }

    public function test_el_nombre_no_se_puede_vaciar_y_las_notas_si(): void
    {
        $this->lote->update(['notas' => 'Notas de prueba']);

        $this->patchJson("/api/lotes/{$this->lote->id}", ['nombre' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Escribe el nombre del lote']);

        $this->patchJson("/api/lotes/{$this->lote->id}", ['notas' => null])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Lote de prueba A')
            ->assertJsonPath('data.notas', null);
    }

    public function test_si_nada_cambia_no_cambia_quien_lo_modifico(): void
    {
        $antes = $this->lote->modificado_por;

        $this->patchJson("/api/lotes/{$this->lote->id}", ['nombre' => '  Lote de   prueba A '])->assertOk();
        $this->patchJson("/api/lotes/{$this->lote->id}", [])->assertOk();

        $this->assertSame($antes, $this->lote->fresh()->modificado_por);
    }

    public function test_se_puede_editar_un_lote_archivado_y_sigue_archivado(): void
    {
        $archivado = Lote::factory()->archivado()->create(['nombre' => 'Lote de prueba viejo']);

        $this->editar(['nombre' => 'Lote de prueba renombrado'], $archivado)
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Lote de prueba renombrado')
            ->assertJsonPath('data.estado', 'archivado');
    }

    public function test_lote_inexistente(): void
    {
        $this->putJson('/api/lotes/'.Str::uuid(), $this->datosLote())->assertNotFound();
    }
}
