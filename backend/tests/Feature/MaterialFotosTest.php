<?php

namespace Tests\Feature;

use App\Models\Foto;
use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use App\Servicios\Materiales;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * Fotos de un material: subir, ver, borrar, foto principal, historial y
 * carpeta. Las validaciones de los archivos son las de los animales y se
 * prueban a fondo en FotoSubirTest.
 */
class MaterialFotosTest extends TestCase
{
    use DatosDeMaterial, FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private const CARPETA = 'material/comedero-de-prueba_ab12cd34';

    private User $usuario;

    private Material $material;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-10T12:00:00+01:00');
        $this->usuario = $this->entrar();
        $datos = [...$this->datosAlta(), 'id' => 'ab12cd34-0000-4000-8000-000000000001'];
        $this->postJson('/api/materiales', $datos)->assertCreated();
        $this->material = Material::findOrFail($datos['id']);
    }

    // --- Subir ----------------------------------------------------------------

    public function test_subida_correcta(): void
    {
        $id = $this->subir('2026-01-05');

        $foto = Foto::findOrFail($id);
        $this->assertSame('material', $foto->ficha_type);
        $this->assertSame($this->material->id, $foto->ficha_id);
        $this->assertSame($this->usuario->id, $foto->creado_por);

        $archivo = 'galeria/2026-01-05_'.substr($id, 0, 8).'.jpg';
        $this->discoFotos()->assertExists(self::CARPETA.'/'.$archivo);
        $this->discoFotos()->assertExists(self::CARPETA.'/miniaturas/'.$archivo);
        $this->get("/api/fotos/{$id}")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/api/fotos/{$id}/miniatura")->assertOk();

        $ficha = $this->ficha();
        $this->assertSame([$id], array_column($ficha['fotos'], 'id'));
        $this->assertSame('foto_anadida', $ficha['historial'][0]['tipo']);
        $this->assertSame($id, $ficha['historial'][0]['foto_id']);
        $this->assertSame($this->usuario->id, $ficha['historial'][0]['autor']['id']);
        $this->assertSame([], $ficha['historial'][0]['cambios']);
    }

    public function test_cara_y_costado_no_se_admiten(): void
    {
        foreach (['cara', 'costado'] as $tipo) {
            $this->subirFotoMaterial($this->material, $this->datosFoto(['tipo' => $tipo]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['tipo' => 'Las fotos de un material tienen que ser de galería.']);
        }

        $this->assertNadaGuardado();
    }

    public function test_se_aplican_las_validaciones_de_los_archivos(): void
    {
        $this->subirFotoMaterial($this->material, $this->datosFoto([
            'foto' => UploadedFile::fake()->create('notas.txt', 1, 'text/plain'),
        ]))->assertUnprocessable()->assertJsonValidationErrors(['foto' => 'La foto tiene que ser una imagen JPEG.']);

        $this->assertNadaGuardado();
    }

    public function test_a_un_material_archivado_tambien_se_le_suben_fotos(): void
    {
        $this->enviarCambio($this->material, '11:00', ['archivado' => true])->assertOk();

        $this->subir();

        $this->assertTrue($this->material->fresh()->archivado);
    }

    public function test_material_inexistente(): void
    {
        $this->subirFotoMaterial((string) Str::uuid(), $this->datosFoto())->assertNotFound();
        $this->assertNadaGuardado();
    }

    public function test_la_misma_foto_dos_veces(): void
    {
        $id = $this->subir();

        $this->subirFotoMaterial($this->material, $this->datosFoto(['id' => $id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id' => 'Ya existe una foto con ese identificador.']);

        $this->assertSame(1, Foto::count());
        $this->assertSame(1, $this->operaciones('foto_anadida'));
    }

    public function test_si_la_repetida_pasa_la_validacion_la_para_el_servicio(): void
    {
        // Es lo que ocurre si llegan a la vez: la petición no la ve todavía.
        $id = $this->subir();
        $datos = $this->datosFoto();

        $this->expectException(ValidationException::class);
        app(Materiales::class)->subirFoto($this->material, $id, null, $datos['foto'], $datos['miniatura'], $this->usuario);
    }

    public function test_un_reenvio_atrasado_no_devuelve_una_foto_borrada(): void
    {
        $id = $this->subir();
        $this->deleteJson("/api/fotos/{$id}")->assertNoContent();

        $this->subirFotoMaterial($this->material, $this->datosFoto(['id' => $id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id']);

        $this->assertSame(0, Foto::count());
    }

    public function test_si_fallan_los_archivos_no_queda_nada(): void
    {
        $datos = $this->datosFoto();
        // La miniatura ya existe: falla cuando la foto ya está escrita.
        $archivo = 'galeria/2026-11-20_'.substr($datos['id'], 0, 8).'.jpg';
        $this->travelTo('2026-11-28T10:00:00Z');
        $this->discoFotos()->put(self::CARPETA.'/miniaturas/'.$archivo, 'x');

        $this->subirFotoMaterial($this->material, $datos)->assertServerError();

        $this->assertSame(0, Foto::count());
        $this->assertSame(0, $this->operaciones('foto_anadida'));
        $this->discoFotos()->assertMissing(self::CARPETA.'/'.$archivo);
    }

    // --- Borrar ---------------------------------------------------------------

    public function test_borrar_una_foto(): void
    {
        $id = $this->subir();
        $otra = User::factory()->create();
        $this->entrar($otra);

        $this->deleteJson("/api/fotos/{$id}")->assertNoContent();

        $this->assertSame(0, Foto::count());
        $this->assertSame([], $this->discoFotos()->allFiles());
        $ficha = $this->ficha();
        $borrada = collect($ficha['historial'])->firstWhere('tipo', 'foto_borrada');
        $this->assertSame($id, $borrada['foto_id']);
        $this->assertSame($otra->id, $borrada['autor']['id']);
        $this->assertSame('2026-01-10T11:00:00+00:00', $borrada['cambiado_el']);
        // Las fotos no cambian quién modificó los datos por última vez.
        $this->assertSame($this->usuario->id, $ficha['modificado_por']['id']);
    }

    public function test_si_otra_persona_ya_la_ha_borrado_responde_404_y_no_se_apunta_dos_veces(): void
    {
        $foto = Foto::findOrFail($this->subir());
        $this->deleteJson("/api/fotos/{$foto->id}")->assertNoContent();
        $this->deleteJson("/api/fotos/{$foto->id}")->assertNotFound();

        // Y si las dos la habían leído antes de borrarla, la para el servicio.
        try {
            app(Materiales::class)->borrarFoto($foto, $this->usuario);
            $this->fail('Tenía que fallar');
        } catch (ModelNotFoundException) {
        }

        $this->assertSame(1, $this->operaciones('foto_borrada'));
    }

    public function test_si_el_borrado_se_deshace_los_archivos_siguen(): void
    {
        $foto = Foto::findOrFail($this->subir());
        $archivos = $this->discoFotos()->allFiles();

        try {
            DB::transaction(function () use ($foto) {
                app(Materiales::class)->borrarFoto($foto, $this->usuario);
                throw new RuntimeException('Fallo de prueba');
            });
        } catch (RuntimeException) {
        }

        $this->assertModelExists($foto);
        $this->assertCount(2, $archivos);
        $this->assertSame($archivos, $this->discoFotos()->allFiles());
    }

    // --- Foto principal ---------------------------------------------------------

    public function test_sin_elegir_la_principal_es_la_mas_reciente(): void
    {
        $reciente = $this->subir('2026-01-05');
        $this->subir('2026-01-01');

        $this->assertPrincipal($reciente, null);
    }

    public function test_la_elegida_se_mantiene_aunque_se_suban_otras(): void
    {
        $elegida = $this->subir('2026-01-01');
        $this->enviarCambio($this->material, '11:00', ['foto_principal_id' => $elegida])->assertOk();
        $this->subir('2026-01-05');

        $this->assertPrincipal($elegida, $elegida);
    }

    public function test_al_borrar_la_elegida_pasa_a_la_mas_reciente_sin_referencia_rota(): void
    {
        $elegida = $this->subir('2026-01-01');
        $reciente = $this->subir('2026-01-05');
        $intermedia = $this->subir('2026-01-03');
        $this->enviarCambio($this->material, '11:00', ['foto_principal_id' => $elegida])->assertOk();

        $this->deleteJson("/api/fotos/{$elegida}")->assertNoContent();
        $this->assertDatabaseHas('materiales', ['id' => $this->material->id, 'foto_principal_id' => null]);
        $this->assertPrincipal($reciente, null);

        $this->deleteJson("/api/fotos/{$reciente}")->assertNoContent();
        $this->assertPrincipal($intermedia, null);

        $this->deleteJson("/api/fotos/{$intermedia}")->assertNoContent();
        $this->assertPrincipal(null, null);
    }

    public function test_borrar_otra_foto_no_cambia_la_elegida(): void
    {
        $elegida = $this->subir('2026-01-01');
        $otra = $this->subir('2026-01-05');
        $this->enviarCambio($this->material, '11:00', ['foto_principal_id' => $elegida])->assertOk();

        $this->deleteJson("/api/fotos/{$otra}")->assertNoContent();

        $this->assertPrincipal($elegida, $elegida);
    }

    public function test_elegir_una_foto_que_ya_se_ha_borrado(): void
    {
        $borrada = $this->subir('2026-01-01');
        $queda = $this->subir('2026-01-02');
        $this->deleteJson("/api/fotos/{$borrada}")->assertNoContent();

        $this->enviarCambio($this->material, '11:00', ['foto_principal_id' => $borrada])
            ->assertOk()
            ->assertJsonPath('sin_aplicar', ['foto_principal_id']);

        $this->assertPrincipal($queda, null);
    }

    // --- Carpeta ----------------------------------------------------------------

    public function test_al_cambiar_el_nombre_las_fotos_se_siguen_viendo(): void
    {
        $id = $this->subir();

        $this->enviarCambio($this->material, '11:05', ['nombre' => 'Bebedero de prueba'])->assertOk();
        $this->get("/api/fotos/{$id}")->assertOk();

        // Un cambio anterior que llega después no se aplica ni toca la carpeta.
        $this->enviarCambio($this->material, '11:00', ['nombre' => 'Antiguo de prueba'])
            ->assertJsonPath('sin_aplicar', ['nombre']);
        $this->get("/api/fotos/{$id}")->assertOk();
        $this->assertSame(['material/bebedero-de-prueba_ab12cd34'], $this->discoFotos()->directories('material'));
    }

    public function test_una_foto_que_llega_tras_el_cambio_de_nombre_va_a_la_carpeta_nueva(): void
    {
        $datos = $this->datosFoto();
        $sinActualizar = Material::findOrFail($this->material->id);
        $this->enviarCambio($this->material, '11:00', ['nombre' => 'Bebedero de prueba'])->assertOk();

        // La petición había leído el material con el nombre anterior.
        app(Materiales::class)->subirFoto(
            $sinActualizar, $datos['id'], null, $datos['foto'], $datos['miniatura'], $this->usuario,
        );

        $this->assertSame(['material/bebedero-de-prueba_ab12cd34'], $this->discoFotos()->directories('material'));
        $this->get("/api/fotos/{$datos['id']}")->assertOk();
    }

    public function test_dos_materiales_con_el_mismo_nombre_no_comparten_carpeta(): void
    {
        $this->subir();
        $this->subirFotoMaterial($this->darDeAlta(), $this->datosFoto())->assertCreated();

        $this->assertCount(2, $this->discoFotos()->directories('material'));
    }

    public function test_si_no_se_puede_renombrar_responde_409_y_no_cambia_nada(): void
    {
        $id = $this->subir();
        $this->discoFotos()->put('material/bebedero-de-prueba_ab12cd34/otro.jpg', 'x');

        $this->enviarCambio($this->material, '11:00', ['nombre' => 'Bebedero de prueba', 'cantidad' => 8])
            ->assertConflict()
            ->assertExactJson(['message' => 'No se puede renombrar la carpeta de fotos de esta ficha.']);

        $this->assertSame('Comedero de prueba', $this->material->fresh()->nombre);
        $this->assertSame(10, $this->material->fresh()->cantidad);
        $this->assertSame(0, $this->operaciones('edicion'));
        $this->get("/api/fotos/{$id}")->assertOk();
    }

    // --- Ayudas -------------------------------------------------------------------

    /** Sube una foto hecha ese día y devuelve su UUID. */
    private function subir(string $dia = '2026-01-05'): string
    {
        $datos = $this->datosFoto(['tomada_el' => "{$dia}T12:00:00+01:00"]);
        $this->subirFotoMaterial($this->material, $datos)->assertCreated();

        return $datos['id'];
    }

    /** @return array<string, mixed> */
    private function ficha(): array
    {
        return $this->getJson("/api/materiales/{$this->material->id}")->assertOk()->json('data');
    }

    /** La que se muestra, en la ficha y en el listado, y la elegida. */
    private function assertPrincipal(?string $mostrada, ?string $elegida): void
    {
        foreach ([$this->ficha(), $this->getJson('/api/materiales')->json('data.0')] as $datos) {
            $this->assertSame($mostrada, $datos['foto_principal']['id'] ?? null);
            $this->assertSame($elegida, $datos['foto_principal_id']);
        }
    }

    private function operaciones(string $tipo): int
    {
        return OperacionMaterial::where('tipo', $tipo)->count();
    }

    private function assertNadaGuardado(): void
    {
        $this->assertSame(0, Foto::count());
        $this->assertSame(0, $this->operaciones('foto_anadida'));
        $this->assertSame([], $this->discoFotos()->allFiles());
    }
}
