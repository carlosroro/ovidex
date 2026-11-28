<?php

namespace Tests\Feature;

use App\Enums\TipoFoto;
use App\Models\Animal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Las fotos en la API del censo: indicadores en el listado, fotos en la
 * ficha y renombrado de la carpeta al corregir el código oficial.
 */
class AnimalFotosTest extends TestCase
{
    use DatosDeAnimal, FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = User::factory()->create(['nombre' => 'Usuario Prueba']);
        $this->entrar($this->usuario);
    }

    // --- Listado -----------------------------------------------------------

    public function test_el_listado_indica_si_cada_animal_tiene_cara_y_costado(): void
    {
        $sinFotos = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
        $soloCostado = Animal::factory()->create(['codigo_oficial' => 'ES000000000002']);
        $ambas = Animal::factory()->create(['codigo_oficial' => 'ES000000000003']);
        $soloGaleria = Animal::factory()->create(['codigo_oficial' => 'ES000000000004']);
        $this->crearFoto($soloCostado, TipoFoto::Costado, $this->usuario);
        $this->crearFoto($ambas, TipoFoto::Cara, $this->usuario);
        $this->crearFoto($ambas, TipoFoto::Costado, $this->usuario);
        $this->crearFoto($soloGaleria, TipoFoto::Galeria, $this->usuario);

        $datos = $this->getJson('/api/animales')->assertOk()->json('data');

        $indicadores = array_map(
            fn ($animal) => [$animal['codigo_oficial'], $animal['tiene_foto_cara'], $animal['tiene_foto_costado']],
            $datos,
        );
        // assertSame compara también el tipo: tienen que ser true/false, no 0/1.
        $this->assertSame([
            ['ES000000000001', false, false],
            ['ES000000000002', false, true],
            ['ES000000000003', true, true],
            ['ES000000000004', false, false],
        ], $indicadores);
    }

    public function test_el_listado_no_incluye_la_lista_de_fotos(): void
    {
        $animal = Animal::factory()->create();
        $this->crearFoto($animal, TipoFoto::Cara, $this->usuario);

        $this->assertArrayNotHasKey('fotos', $this->getJson('/api/animales')->json('data.0'));
    }

    public function test_los_indicadores_no_hacen_una_consulta_por_animal(): void
    {
        $consultasCon = function (int $animales): int {
            Animal::query()->delete();
            Animal::factory()->count($animales)->create();

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/animales')->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($consultasCon(1), $consultasCon(30));
    }

    // --- Ficha -------------------------------------------------------------

    public function test_la_ficha_incluye_sus_fotos_de_la_mas_reciente_a_la_mas_antigua(): void
    {
        $animal = Animal::factory()->create();
        $otro = User::factory()->create(['nombre' => 'Otro Usuario']);
        $cara = $this->crearFoto($animal, TipoFoto::Cara, $this->usuario, '2026-05-10T12:00:00+02:00');
        $reciente = $this->crearFoto($animal, TipoFoto::Galeria, $otro, '2026-11-20T12:00:00+01:00');
        $antigua = $this->crearFoto($animal, TipoFoto::Galeria, $this->usuario, '2025-03-01T12:00:00+01:00');

        $respuesta = $this->getJson("/api/animales/{$animal->id}")->assertOk();

        $respuesta->assertJsonPath('data.tiene_foto_cara', true)
            ->assertJsonPath('data.tiene_foto_costado', false);
        $this->assertSame([$reciente->id, $cara->id, $antigua->id], array_column($respuesta->json('data.fotos'), 'id'));
        $respuesta->assertJsonPath('data.fotos.0', [
            'id' => $reciente->id,
            'tipo' => 'galeria',
            'tomada_el' => '2026-11-20T11:00:00+00:00',
            'ancho' => 1920,
            'alto' => 1440,
            'autor' => ['id' => $otro->id, 'nombre' => 'Otro Usuario'],
            'url' => "/api/fotos/{$reciente->id}",
            'url_miniatura' => "/api/fotos/{$reciente->id}/miniatura",
        ]);
    }

    public function test_la_ficha_de_un_animal_sin_fotos(): void
    {
        $animal = Animal::factory()->create();

        $this->getJson("/api/animales/{$animal->id}")
            ->assertOk()
            ->assertJsonPath('data.fotos', [])
            ->assertJsonPath('data.tiene_foto_cara', false)
            ->assertJsonPath('data.tiene_foto_costado', false);
    }

    public function test_el_alta_responde_con_los_indicadores_y_sin_fotos(): void
    {
        $this->postJson('/api/animales', $this->datosAnimal())
            ->assertCreated()
            ->assertJsonPath('data.fotos', [])
            ->assertJsonPath('data.tiene_foto_cara', false)
            ->assertJsonPath('data.tiene_foto_costado', false);
    }

    // --- Renombrado de la carpeta --------------------------------------------

    public function test_al_corregir_el_codigo_se_renombra_la_carpeta(): void
    {
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
        $cara = $this->crearFoto($animal, TipoFoto::Cara, $this->usuario);
        $galeria = $this->crearFoto($animal, TipoFoto::Galeria, $this->usuario);

        $this->putJson("/api/animales/{$animal->id}", $this->datosAnimal(['codigo_oficial' => 'ES 0000 0000 0009']))
            ->assertOk()
            ->assertJsonPath('data.codigo_oficial', 'ES000000000009')
            ->assertJsonCount(2, 'data.fotos');

        $disco = $this->discoFotos();
        $this->assertFalse($disco->directoryExists('ovejas/ES000000000001'));
        $disco->assertExists('ovejas/ES000000000009/'.$cara->archivo);
        $disco->assertExists('ovejas/ES000000000009/'.$galeria->archivo);
        // Las direcciones de las fotos no cambian y siguen funcionando.
        $this->get("/api/fotos/{$cara->id}")->assertOk();
        $this->get("/api/fotos/{$galeria->id}/miniatura")->assertOk();
    }

    public function test_editar_otro_campo_no_toca_la_carpeta(): void
    {
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
        $cara = $this->crearFoto($animal, TipoFoto::Cara, $this->usuario);

        $this->putJson("/api/animales/{$animal->id}", $this->datosAnimal(['nombre_o_numero' => 'Nombre nuevo']))
            ->assertOk();

        $this->discoFotos()->assertExists('ovejas/ES000000000001/'.$cara->archivo);
    }

    public function test_corregir_el_codigo_de_un_animal_sin_fotos(): void
    {
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);

        $this->putJson("/api/animales/{$animal->id}", $this->datosAnimal(['codigo_oficial' => 'ES000000000009']))
            ->assertOk()
            ->assertJsonPath('data.codigo_oficial', 'ES000000000009');

        $this->assertFalse($this->discoFotos()->directoryExists('ovejas/ES000000000009'));
    }

    public function test_si_la_carpeta_de_destino_existe_la_edicion_se_deshace(): void
    {
        $autor = User::factory()->create();
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001', 'nombre_o_numero' => 'Antes']);
        $animal->forceFill(['modificado_por' => $autor->id])->save();
        $cara = $this->crearFoto($animal, TipoFoto::Cara, $this->usuario);
        $this->discoFotos()->put('ovejas/ES000000000009/resto.jpg', 'resto');

        $this->putJson("/api/animales/{$animal->id}", $this->datosAnimal([
            'codigo_oficial' => 'ES000000000009',
            'nombre_o_numero' => 'Después',
        ]))
            ->assertStatus(409)
            ->assertExactJson(['message' => 'No se puede renombrar la carpeta de fotos de este animal.']);

        // Nada ha cambiado: ni el animal ni sus fotos.
        $animal->refresh();
        $this->assertSame('ES000000000001', $animal->codigo_oficial);
        $this->assertSame('Antes', $animal->nombre_o_numero);
        $this->assertSame($autor->id, $animal->modificado_por);
        $this->discoFotos()->assertExists('ovejas/ES000000000001/'.$cara->archivo);
        $this->discoFotos()->assertExists('ovejas/ES000000000009/resto.jpg');
    }
}
