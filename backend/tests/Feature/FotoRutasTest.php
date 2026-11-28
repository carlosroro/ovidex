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
 * Protección de las rutas de fotos: sin sesión no se puede ver, subir ni
 * borrar ninguna foto.
 */
class FotoRutasTest extends TestCase
{
    use FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    public function test_sin_sesion_todas_las_rutas_de_fotos_responden_401(): void
    {
        $animal = Animal::factory()->create();
        $foto = $this->crearFoto($animal, TipoFoto::Galeria, User::factory()->create());
        $this->comoFrontend();

        $this->get("/api/fotos/{$foto->id}", ['Accept' => 'application/json'])->assertUnauthorized();
        $this->get("/api/fotos/{$foto->id}/miniatura", ['Accept' => 'application/json'])->assertUnauthorized();
        $this->deleteJson("/api/fotos/{$foto->id}")->assertUnauthorized();
        $this->subirFoto($animal, $this->datosFoto())->assertUnauthorized();

        // Sin sesión no se ha borrado ni creado nada.
        $this->assertModelExists($foto);
        $this->assertSame(1, Foto::count());
    }

    public function test_sin_sesion_tampoco_se_sirve_la_imagen_a_un_navegador(): void
    {
        // Una etiqueta <img> no pide JSON. Aun así, sin sesión no recibe la
        // imagen (la API responde siempre en JSON: 401).
        $foto = $this->crearFoto(Animal::factory()->create(), TipoFoto::Galeria, User::factory()->create());

        $respuesta = $this->comoFrontend()->get("/api/fotos/{$foto->id}", ['Accept' => 'image/*']);

        $respuesta->assertUnauthorized();
        $this->assertStringNotContainsString('image/jpeg', (string) $respuesta->headers->get('Content-Type'));
    }
}
