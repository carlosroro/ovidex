<?php

namespace Tests\Feature;

use App\Enums\TipoFoto;
use App\Models\Animal;
use App\Models\Foto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Sustitución de la cara y el costado a través de la API.
 */
class FotoSustituirTest extends TestCase
{
    use FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private Animal $oveja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-28 10:00:00');
        $this->oveja = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
    }

    public function test_la_cara_anterior_pasa_a_la_galeria_con_su_fecha_y_su_autor(): void
    {
        $autor = User::factory()->create();
        $anterior = $this->crearFoto($this->oveja, TipoFoto::Cara, $autor, '2026-05-10T12:00:00+02:00');
        $otro = $this->entrar();

        $datos = $this->datosFoto(['tipo' => 'cara', 'tomada_el' => '2026-11-20T12:00:00+01:00']);
        $this->subirFoto($this->oveja, $datos)->assertCreated();

        $anterior->refresh();
        $this->assertSame(TipoFoto::Galeria, $anterior->tipo);
        $this->assertSame('2026-05-10 10:00:00', $anterior->tomada_el->format('Y-m-d H:i:s'));
        $this->assertSame($autor->id, $anterior->creado_por);
        $this->assertSame($otro->id, $anterior->modificado_por);
        $this->assertSame(TipoFoto::Cara, Foto::findOrFail($datos['id'])->tipo);
        $this->assertSame(1, $this->oveja->fotos()->where('tipo', TipoFoto::Cara)->count());
    }

    public function test_el_costado_no_cambia(): void
    {
        $usuario = $this->entrar();
        $costado = $this->crearFoto($this->oveja, TipoFoto::Costado, $usuario);
        $this->crearFoto($this->oveja, TipoFoto::Cara, $usuario);

        $this->subirFoto($this->oveja, $this->datosFoto(['tipo' => 'cara']))->assertCreated();

        $this->assertSame(TipoFoto::Costado, $costado->refresh()->tipo);
        $this->assertSame('2026-11-20_costado.jpg', $costado->archivo);
    }

    public function test_la_foto_sustituida_se_sigue_sirviendo_en_la_misma_direccion(): void
    {
        $usuario = $this->entrar();
        $anterior = $this->crearFoto($this->oveja, TipoFoto::Cara, $usuario, '2026-05-10T12:00:00+02:00');
        $contenido = $this->get("/api/fotos/{$anterior->id}")->assertOk()->streamedContent();

        $this->subirFoto($this->oveja, $this->datosFoto(['tipo' => 'cara']))->assertCreated();

        $this->assertSame($contenido, $this->get("/api/fotos/{$anterior->id}")->assertOk()->streamedContent());
        $this->get("/api/fotos/{$anterior->id}/miniatura")->assertOk();
    }
}
