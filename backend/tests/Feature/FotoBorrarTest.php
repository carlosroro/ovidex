<?php

namespace Tests\Feature;

use App\Enums\TipoFoto;
use App\Models\Animal;
use App\Models\User;
use App\Servicios\AlmacenFotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * DELETE /api/fotos/{foto}
 */
class FotoBorrarTest extends TestCase
{
    use FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Animal $oveja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = $this->entrar();
        $this->oveja = Animal::factory()->create();
    }

    public function test_borra_una_foto_de_la_galeria_y_sus_archivos(): void
    {
        $foto = $this->crearFoto($this->oveja, TipoFoto::Galeria, $this->usuario);
        $almacen = app(AlmacenFotos::class);
        $rutas = [$almacen->rutaFoto($foto), $almacen->rutaMiniatura($foto)];

        $this->deleteJson("/api/fotos/{$foto->id}")->assertNoContent();

        $this->assertModelMissing($foto);
        foreach ($rutas as $ruta) {
            $this->discoFotos()->assertMissing($ruta);
        }
        $this->get("/api/fotos/{$foto->id}")->assertNotFound();
    }

    public function test_no_se_puede_borrar_la_cara_ni_el_costado(): void
    {
        foreach ([TipoFoto::Cara, TipoFoto::Costado] as $tipo) {
            $foto = $this->crearFoto($this->oveja, $tipo, $this->usuario);

            $this->deleteJson("/api/fotos/{$foto->id}")
                ->assertUnprocessable()
                ->assertExactJson(['message' => 'Las fotos de cara y costado no se borran; solo se sustituyen.']);

            $this->assertModelExists($foto);
            $this->discoFotos()->assertExists(app(AlmacenFotos::class)->rutaFoto($foto));
        }
    }

    public function test_foto_inexistente(): void
    {
        $this->deleteJson('/api/fotos/'.Str::uuid())->assertNotFound();
    }
}
