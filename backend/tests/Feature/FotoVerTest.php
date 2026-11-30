<?php

namespace Tests\Feature;

use App\Enums\TipoFoto;
use App\Models\Animal;
use App\Models\Foto;
use App\Servicios\AlmacenFotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * GET /api/fotos/{foto} y GET /api/fotos/{foto}/miniatura
 */
class FotoVerTest extends TestCase
{
    use FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private Foto $foto;

    protected function setUp(): void
    {
        parent::setUp();

        $usuario = $this->entrar();
        $this->foto = $this->crearFoto(Animal::factory()->create(), TipoFoto::Cara, $usuario);
    }

    public function test_sirve_la_foto_con_cache_privada(): void
    {
        $respuesta = $this->get("/api/fotos/{$this->foto->id}");

        $respuesta->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame('immutable, max-age=31536000, private', $this->ordenarCache($respuesta->headers->get('Cache-Control')));

        $esperado = $this->discoFotos()->get(app(AlmacenFotos::class)->rutaFoto($this->foto));
        $this->assertSame($esperado, $respuesta->streamedContent());
    }

    public function test_sirve_la_miniatura(): void
    {
        $respuesta = $this->get("/api/fotos/{$this->foto->id}/miniatura");

        $respuesta->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame([480, 360], array_slice(getimagesizefromstring($respuesta->streamedContent()), 0, 2));
    }

    public function test_foto_inexistente(): void
    {
        $this->get('/api/fotos/'.Str::uuid())->assertNotFound();
        $this->get('/api/fotos/'.Str::uuid().'/miniatura')->assertNotFound();
    }

    public function test_direccion_que_no_es_un_uuid(): void
    {
        $this->get('/api/fotos/123')->assertNotFound();
    }

    public function test_si_falta_el_archivo_responde_404(): void
    {
        $this->discoFotos()->delete(app(AlmacenFotos::class)->rutaFoto($this->foto));

        $this->get("/api/fotos/{$this->foto->id}")->assertNotFound();
    }

    /**
     * Symfony puede reordenar las directivas de Cache-Control; se comparan
     * ordenadas.
     */
    private function ordenarCache(?string $valor): string
    {
        $partes = array_map('trim', explode(',', (string) $valor));
        sort($partes);

        return implode(', ', $partes);
    }
}
