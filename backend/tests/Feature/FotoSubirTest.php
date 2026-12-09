<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Enums\TipoFoto;
use App\Http\Requests\SubirFotoRequest;
use App\Models\Animal;
use App\Models\Foto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/animales/{animal}/fotos
 */
class FotoSubirTest extends TestCase
{
    use FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    private Animal $oveja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-28 10:00:00');
        $this->usuario = User::factory()->create(['nombre' => 'Usuario Prueba']);
        $this->entrar($this->usuario);
        $this->oveja = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
    }

    public function test_subida_correcta(): void
    {
        $datos = $this->datosFoto(['tipo' => 'cara']);

        $respuesta = $this->subirFoto($this->oveja, $datos);

        $respuesta->assertCreated()->assertExactJson(['data' => [
            'id' => $datos['id'],
            'tipo' => 'cara',
            'tomada_el' => '2026-11-20T11:00:00+00:00',
            'ancho' => 1920,
            'alto' => 1440,
            'autor' => ['id' => $this->usuario->id, 'nombre' => 'Usuario Prueba'],
            'url' => "/api/fotos/{$datos['id']}",
            'url_miniatura' => "/api/fotos/{$datos['id']}/miniatura",
        ]]);

        $foto = Foto::findOrFail($datos['id']);
        $this->assertSame($this->oveja->id, $foto->ficha_id);
        $this->assertSame($this->usuario->id, $foto->creado_por);
        $this->discoFotos()->assertExists('ovejas/ES000000000001/2026-11-20_cara.jpg');
        $this->discoFotos()->assertExists('ovejas/ES000000000001/miniaturas/2026-11-20_cara.jpg');
    }

    public function test_el_uuid_se_acepta_en_mayusculas_y_se_guarda_en_minusculas(): void
    {
        $id = (string) Str::uuid();

        $this->subirFoto($this->oveja, $this->datosFoto(['id' => strtoupper($id)]))
            ->assertCreated()
            ->assertJsonPath('data.id', $id);
    }

    public function test_sin_fecha_se_usa_la_hora_actual(): void
    {
        $datos = $this->datosFoto();
        unset($datos['tomada_el']);

        $this->subirFoto($this->oveja, $datos)
            ->assertCreated()
            ->assertJsonPath('data.tomada_el', '2026-11-28T10:00:00+00:00');
    }

    public function test_una_fecha_futura_se_cambia_por_la_hora_actual(): void
    {
        $this->subirFoto($this->oveja, $this->datosFoto(['tomada_el' => '2026-12-01T10:00:00+01:00']))
            ->assertCreated()
            ->assertJsonPath('data.tomada_el', '2026-11-28T10:00:00+00:00');
    }

    public function test_se_pueden_subir_fotos_a_un_animal_de_baja(): void
    {
        $baja = Animal::factory()->create(['estado' => EstadoAnimal::Baja]);

        $this->subirFoto($baja, $this->datosFoto())->assertCreated();
    }

    public function test_animal_inexistente(): void
    {
        $this->subirFoto((string) Str::uuid(), $this->datosFoto())->assertNotFound();

        $this->assertSame(0, Foto::count());
        $this->assertSame([], $this->discoFotos()->allFiles());
    }

    public function test_direccion_de_animal_que_no_es_un_uuid(): void
    {
        $this->subirFoto('123', $this->datosFoto())->assertNotFound();
    }

    public function test_uuid_repetido(): void
    {
        $existente = $this->crearFoto($this->oveja, TipoFoto::Galeria, $this->usuario);

        $this->subirFoto($this->oveja, $this->datosFoto(['id' => $existente->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'Ya existe una foto con ese identificador.']);

        $this->assertSame(1, Foto::count());
    }

    public function test_uuid_no_valido(): void
    {
        $this->subirFoto($this->oveja, $this->datosFoto(['id' => 'no-es-un-uuid']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'El identificador de la foto no es un UUID válido.']);
    }

    public function test_tipo_no_valido(): void
    {
        $this->subirFoto($this->oveja, $this->datosFoto(['tipo' => 'perfil']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo' => 'El tipo de foto tiene que ser cara, costado o galería.']);
    }

    public function test_fecha_no_valida(): void
    {
        $this->subirFoto($this->oveja, $this->datosFoto(['tomada_el' => 'ayer']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tomada_el' => 'La fecha de la foto no es válida.']);
    }

    public function test_archivo_que_no_es_una_imagen(): void
    {
        $datos = $this->datosFoto(['foto' => UploadedFile::fake()->create('notas.txt', 1, 'text/plain')]);

        $this->subirFoto($this->oveja, $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['foto' => 'La foto tiene que ser una imagen JPEG.']);

        $this->assertSinFotos();
    }

    public function test_imagen_demasiado_grande(): void
    {
        // Un píxel más ancha que el máximo, y estrecha: una imagen de
        // 4000 × 3000 ocuparía unos 48 MB de memoria al fabricarla.
        $datos = $this->datosFoto(['foto' => UploadedFile::fake()->image('foto.jpg', SubirFotoRequest::FOTO_MAX_PX + 1, 100)]);

        $this->subirFoto($this->oveja, $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['foto' => 'La foto es demasiado grande: como máximo, 2560 × 2560 píxeles.']);

        $this->assertSinFotos();
    }

    public function test_miniatura_demasiado_grande(): void
    {
        $datos = $this->datosFoto(['miniatura' => UploadedFile::fake()->image('miniatura.jpg', 1000, 750)]);

        $this->subirFoto($this->oveja, $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['miniatura' => 'La miniatura es demasiado grande: como máximo, 640 × 640 píxeles.']);

        $this->assertSinFotos();
    }

    public function test_archivo_demasiado_pesado(): void
    {
        // size() hace que Laravel vea el archivo con 4000 KB sin generarlo.
        $datos = $this->datosFoto(['foto' => UploadedFile::fake()->image('foto.jpg', 800, 600)->size(4000)]);

        $this->subirFoto($this->oveja, $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['foto' => 'La foto no puede ocupar más de 3 MB.']);

        $this->assertSinFotos();
    }

    public function test_archivo_descartado_por_php(): void
    {
        // Así llega un archivo que PHP ha descartado por superar
        // upload_max_filesize: con un código de error en lugar de OK.
        $imagen = UploadedFile::fake()->image('foto.jpg', 800, 600);
        $descartado = new UploadedFile($imagen->getRealPath(), 'foto.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

        $this->subirFoto($this->oveja, $this->datosFoto(['foto' => $descartado]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['foto' => 'No se ha podido recibir la foto; puede que sea demasiado grande.']);
    }

    public function test_falta_la_miniatura(): void
    {
        $datos = $this->datosFoto();
        unset($datos['miniatura']);

        $this->subirFoto($this->oveja, $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['miniatura' => 'Falta la miniatura.']);

        $this->assertSinFotos();
    }

    /**
     * Tras un error de validación no se ha guardado nada: ni filas ni
     * archivos.
     */
    private function assertSinFotos(): void
    {
        $this->assertSame(0, Foto::count());
        $this->assertSame([], $this->discoFotos()->allFiles());
    }
}
