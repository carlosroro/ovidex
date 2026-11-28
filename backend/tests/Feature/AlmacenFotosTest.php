<?php

namespace Tests\Feature;

use App\Enums\TipoFoto;
use App\Exceptions\CarpetaFotosNoRenombrable;
use App\Exceptions\FotoNoBorrable;
use App\Models\Animal;
use App\Models\Foto;
use App\Models\User;
use App\Servicios\AlmacenFotos;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Servicio AlmacenFotos: nombres, carpetas, sustitución, deshacer ante un
 * fallo, borrado y renombrado de carpetas.
 *
 * El disco "fotos" apunta, en cada prueba, a una carpeta nueva dentro de la
 * carpeta temporal del sistema (lo prepara Tests\TestCase): nunca se toca la
 * carpeta de fotos de desarrollo ni nada dentro del proyecto.
 * Las imágenes se generan con GD (rectángulos de color), nunca son fotos.
 */
class AlmacenFotosTest extends TestCase
{
    use RefreshDatabase;

    private AlmacenFotos $almacen;

    private User $usuario;

    private Animal $oveja;

    protected function setUp(): void
    {
        parent::setUp();

        $this->almacen = new AlmacenFotos;
        $this->usuario = User::factory()->create();
        $this->oveja = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);

        // Fecha y hora "actuales" fijas durante la prueba.
        $this->travelTo('2026-11-28 10:00:00');
    }

    // --- Nombres -----------------------------------------------------------

    public function test_nombres_de_archivo_segun_el_tipo(): void
    {
        $id = 'ab12cd34-0000-4000-8000-000000000000';

        $this->assertSame('2026-11-28_cara.jpg', AlmacenFotos::nombreArchivo(TipoFoto::Cara, '2026-11-28', $id));
        $this->assertSame('2026-11-28_costado.jpg', AlmacenFotos::nombreArchivo(TipoFoto::Costado, '2026-11-28', $id));
        $this->assertSame('galeria/2026-11-28_ab12cd34.jpg', AlmacenFotos::nombreArchivo(TipoFoto::Galeria, '2026-11-28', $id));
        $this->assertSame('miniaturas/galeria/2026-11-28_ab12cd34.jpg', AlmacenFotos::archivoMiniatura('galeria/2026-11-28_ab12cd34.jpg'));
    }

    // --- Subir -------------------------------------------------------------

    public function test_guarda_una_foto_de_galeria_con_su_miniatura_y_sus_datos(): void
    {
        $id = (string) Str::uuid();
        $foto = $this->subir(TipoFoto::Galeria, '2026-11-20T18:00:00+01:00', id: $id);

        $archivo = 'galeria/2026-11-20_'.substr($id, 0, 8).'.jpg';
        $this->disco()->assertExists('ovejas/ES000000000001/'.$archivo);
        $this->disco()->assertExists('ovejas/ES000000000001/miniaturas/'.$archivo);

        $foto->refresh();
        $this->assertSame(TipoFoto::Galeria, $foto->tipo);
        $this->assertSame($archivo, $foto->archivo);
        $this->assertSame('animal', $foto->ficha_type);
        $this->assertSame($this->oveja->id, $foto->ficha_id);
        $this->assertSame([1920, 1440], [$foto->ancho, $foto->alto]);
        $this->assertGreaterThan(0, $foto->tamano);
        $this->assertSame($this->usuario->id, $foto->creado_por);
    }

    public function test_guarda_la_cara_con_su_nombre_legible(): void
    {
        $this->subir(TipoFoto::Cara, '2026-11-20T18:00:00+01:00');

        $this->disco()->assertExists('ovejas/ES000000000001/2026-11-20_cara.jpg');
        $this->disco()->assertExists('ovejas/ES000000000001/miniaturas/2026-11-20_cara.jpg');
    }

    public function test_la_fecha_del_nombre_es_la_del_movil_y_en_la_base_de_datos_se_guarda_en_utc(): void
    {
        // 00:30 en el móvil (UTC+1) son las 23:30 del día anterior en UTC.
        $foto = $this->subir(TipoFoto::Cara, '2026-11-20T00:30:00+01:00');

        $this->assertSame('2026-11-20_cara.jpg', $foto->archivo);
        $this->assertSame('2026-11-19 23:30:00', $foto->refresh()->tomada_el->format('Y-m-d H:i:s'));
    }

    public function test_sin_fecha_se_usa_la_hora_actual(): void
    {
        $foto = $this->subir(TipoFoto::Cara, null);

        $this->assertSame('2026-11-28_cara.jpg', $foto->archivo);
        $this->assertSame('2026-11-28 10:00:00', $foto->refresh()->tomada_el->format('Y-m-d H:i:s'));
    }

    public function test_una_fecha_futura_se_cambia_por_la_hora_actual(): void
    {
        $foto = $this->subir(TipoFoto::Galeria, '2026-11-29T09:00:00+01:00');

        $this->assertStringStartsWith('galeria/2026-11-28_', $foto->archivo);
        $this->assertSame('2026-11-28 10:00:00', $foto->refresh()->tomada_el->format('Y-m-d H:i:s'));
    }

    // --- Sustituir ---------------------------------------------------------

    public function test_al_sustituir_la_cara_la_anterior_pasa_a_la_galeria_con_su_fecha_y_su_autor(): void
    {
        $autor = User::factory()->create();
        $anterior = $this->subir(TipoFoto::Cara, '2026-05-10T12:00:00+02:00', $autor);

        $nueva = $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');

        $anterior->refresh();
        $nuevoArchivo = 'galeria/2026-05-10_cara_'.substr($anterior->id, 0, 8).'.jpg';
        $this->assertSame(TipoFoto::Galeria, $anterior->tipo);
        $this->assertSame($nuevoArchivo, $anterior->archivo);
        $this->assertSame('2026-05-10 10:00:00', $anterior->tomada_el->format('Y-m-d H:i:s'));
        $this->assertSame($autor->id, $anterior->creado_por);
        $this->assertSame($this->usuario->id, $anterior->modificado_por);

        $disco = $this->disco();
        $disco->assertMissing('ovejas/ES000000000001/2026-05-10_cara.jpg');
        $disco->assertMissing('ovejas/ES000000000001/miniaturas/2026-05-10_cara.jpg');
        $disco->assertExists('ovejas/ES000000000001/'.$nuevoArchivo);
        $disco->assertExists('ovejas/ES000000000001/miniaturas/'.$nuevoArchivo);
        $disco->assertExists('ovejas/ES000000000001/2026-11-20_cara.jpg');

        $this->assertSame([$nueva->id], $this->oveja->fotos()->where('tipo', TipoFoto::Cara)->pluck('id')->all());
    }

    public function test_se_puede_sustituir_la_cara_el_mismo_dia(): void
    {
        $anterior = $this->subir(TipoFoto::Cara, '2026-11-20T09:00:00+01:00');
        $this->subir(TipoFoto::Cara, '2026-11-20T11:00:00+01:00');

        $this->assertStringStartsWith('galeria/2026-11-20_cara_', $anterior->refresh()->archivo);
        $this->disco()->assertExists('ovejas/ES000000000001/2026-11-20_cara.jpg');
        $this->disco()->assertExists('ovejas/ES000000000001/'.$anterior->archivo);
    }

    public function test_sustituir_la_cara_no_afecta_al_costado(): void
    {
        $costado = $this->subir(TipoFoto::Costado, '2026-05-10T12:00:00+02:00');
        $this->subir(TipoFoto::Cara, '2026-05-10T12:00:00+02:00');

        $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');

        $this->assertSame(TipoFoto::Costado, $costado->refresh()->tipo);
        $this->assertSame('2026-05-10_costado.jpg', $costado->archivo);
    }

    // --- Deshacer ante un fallo ----------------------------------------------

    public function test_si_falla_la_escritura_de_la_nueva_la_cara_anterior_se_queda_como_estaba(): void
    {
        $anterior = $this->subir(TipoFoto::Cara, '2026-05-10T12:00:00+02:00');

        // Un archivo que ya ocupa el nombre de la cara nueva hace fallar la
        // escritura, después de haber movido la anterior a la galería.
        $disco = $this->disco();
        $disco->put('ovejas/ES000000000001/2026-11-20_cara.jpg', 'ocupado');

        try {
            $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');
            $this->fail('Debería haber fallado');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('Ya existe el archivo', $error->getMessage());
        }

        $anterior->refresh();
        $this->assertSame(TipoFoto::Cara, $anterior->tipo);
        $this->assertSame('2026-05-10_cara.jpg', $anterior->archivo);
        $disco->assertExists('ovejas/ES000000000001/2026-05-10_cara.jpg');
        $disco->assertExists('ovejas/ES000000000001/miniaturas/2026-05-10_cara.jpg');
        $this->assertSame([], $disco->allFiles('ovejas/ES000000000001/galeria'));
        $this->assertSame('ocupado', $disco->get('ovejas/ES000000000001/2026-11-20_cara.jpg'));
        $this->assertSame(1, Foto::count());
    }

    public function test_si_falla_la_base_de_datos_se_deshacen_los_archivos_movidos_y_escritos(): void
    {
        $anterior = $this->subir(TipoFoto::Cara, '2026-05-10T12:00:00+02:00');
        $galeria = $this->subir(TipoFoto::Galeria, '2026-05-11T12:00:00+02:00');

        // Reutilizar el UUID de una foto existente hace fallar el guardado
        // de la fila, cuando ya se han movido y escrito los archivos.
        try {
            $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00', id: $galeria->id);
            $this->fail('Debería haber fallado');
        } catch (QueryException) {
            // Esperado
        }

        $disco = $this->disco();
        $this->assertSame(TipoFoto::Cara, $anterior->refresh()->tipo);
        $disco->assertExists('ovejas/ES000000000001/2026-05-10_cara.jpg');
        $disco->assertExists('ovejas/ES000000000001/miniaturas/2026-05-10_cara.jpg');
        $disco->assertMissing('ovejas/ES000000000001/2026-11-20_cara.jpg');
        $disco->assertMissing('ovejas/ES000000000001/miniaturas/2026-11-20_cara.jpg');
        // En la galería solo sigue la foto de galería que ya había.
        $this->assertSame(['ovejas/ES000000000001/'.$galeria->archivo], $disco->files('ovejas/ES000000000001/galeria'));
        $this->assertSame(2, Foto::count());
    }

    // --- Borrar ------------------------------------------------------------

    public function test_borra_una_foto_de_la_galeria_y_sus_archivos(): void
    {
        $foto = $this->subir(TipoFoto::Galeria, '2026-11-20T12:00:00+01:00');
        $ruta = $this->almacen->rutaFoto($foto);
        $miniatura = $this->almacen->rutaMiniatura($foto);

        $this->almacen->borrar($foto);

        $this->assertModelMissing($foto);
        $this->disco()->assertMissing($ruta);
        $this->disco()->assertMissing($miniatura);
    }

    public function test_no_borra_la_cara(): void
    {
        $foto = $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');

        $this->expectException(FotoNoBorrable::class);

        try {
            $this->almacen->borrar($foto);
        } finally {
            $this->assertModelExists($foto);
            $this->disco()->assertExists($this->almacen->rutaFoto($foto));
        }
    }

    // --- Renombrar la carpeta ------------------------------------------------

    public function test_renombra_la_carpeta_y_las_fotos_se_siguen_encontrando(): void
    {
        $foto = $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');
        $galeria = $this->subir(TipoFoto::Galeria, '2026-11-21T12:00:00+01:00');

        $this->almacen->renombrarCarpeta('ovejas/ES000000000001', 'ovejas/ES000000000009');
        $this->oveja->update(['codigo_oficial' => 'ES000000000009']);

        $disco = $this->disco();
        $this->assertFalse($disco->directoryExists('ovejas/ES000000000001'));
        foreach ([$foto, $galeria] as $f) {
            $f->refresh();
            $disco->assertExists($this->almacen->rutaFoto($f));
            $disco->assertExists($this->almacen->rutaMiniatura($f));
            $this->assertStringStartsWith('ovejas/ES000000000009/', $this->almacen->rutaFoto($f));
        }
    }

    public function test_renombrar_sin_carpeta_no_hace_nada(): void
    {
        $this->almacen->renombrarCarpeta('ovejas/ES000000000001', 'ovejas/ES000000000009');

        $this->assertFalse($this->disco()->directoryExists('ovejas/ES000000000009'));
    }

    public function test_no_renombra_si_la_carpeta_de_destino_ya_existe(): void
    {
        $foto = $this->subir(TipoFoto::Cara, '2026-11-20T12:00:00+01:00');
        $disco = $this->disco();
        $disco->put('ovejas/ES000000000009/otro.jpg', 'resto');

        try {
            $this->almacen->renombrarCarpeta('ovejas/ES000000000001', 'ovejas/ES000000000009');
            $this->fail('Debería haber fallado');
        } catch (CarpetaFotosNoRenombrable) {
            // Esperado
        }

        $disco->assertExists($this->almacen->rutaFoto($foto));
        $disco->assertMissing('ovejas/ES000000000009/2026-11-20_cara.jpg');
        $disco->assertExists('ovejas/ES000000000009/otro.jpg');
    }

    // --- Ayudantes ---------------------------------------------------------

    /**
     * Disco de las fotos (en la carpeta temporal de la prueba). El tipo exacto
     * permite que el editor reconozca assertExists() y assertMissing().
     */
    private function disco(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk('fotos');
    }

    /**
     * Sube una foto (con imágenes generadas) al animal de la prueba.
     */
    private function subir(TipoFoto $tipo, ?string $tomadaEl, ?User $usuario = null, ?string $id = null): Foto
    {
        return $this->almacen->guardar(
            $this->oveja,
            $id ?? (string) Str::uuid(),
            $tipo,
            $tomadaEl,
            UploadedFile::fake()->image('foto.jpg', 1920, 1440),
            UploadedFile::fake()->image('miniatura.jpg', 480, 360),
            $usuario ?? $this->usuario,
        );
    }
}
