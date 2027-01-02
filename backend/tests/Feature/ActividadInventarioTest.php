<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\Material;
use App\Servicios\RegistroActividad;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route as Rutas;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeAnimal;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\DatosDeConteo;
use Tests\Soporte\DatosDeLote;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\FilasDeCarga;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\Soporte\RegistroQueFalla;
use Tests\TestCase;

/**
 * Que ninguna operación se quede sin registrar en la actividad.
 *
 * Al añadir a la API una ruta que modifica datos hay que decidir aquí qué deja:
 * - una operación de ejemplo en operaciones(), con su tipo; o
 * - la ruta en SIN_ACTIVIDAD, con el motivo.
 *
 * Con cada operación de la lista se comprueba además, sin escribir más pruebas,
 * que deja su entrada y que se guardan las dos cosas o ninguna.
 */
class ActividadInventarioTest extends TestCase
{
    use DatosDeAnimal, DatosDeBaja, DatosDeConteo, DatosDeLote, DatosDeMaterial, FilasDeCarga, FotosDePrueba;
    use PeticionesDelFrontend, RefreshDatabase;

    /** Rutas que no cambian datos de la explotación: ruta => motivo. */
    private const SIN_ACTIVIDAD = [
        'POST api/login' => 'Solo inicia la sesión.',
        'POST api/logout' => 'Solo cierra la sesión.',
        'POST api/carga-censo/validar' => 'Es la vista previa: no guarda nada.',
    ];

    /**
     * Operaciones de ejemplo: [ruta, tipo que deja, función]. La función
     * prepara los datos y devuelve otra, que es la que hace la petición.
     *
     * @return array<string, array{string, TipoActividad, Closure(self): (Closure(): TestResponse)}>
     */
    public static function operaciones(): array
    {
        return [
            'alta de un animal' => ['POST api/animales', TipoActividad::AnimalAlta, function (self $p) {
                $datos = $p->datosAnimal(['lote_id' => Lote::factory()->create()->id]);

                return fn () => $p->postJson('/api/animales', $datos);
            }],
            'alta histórica' => ['POST api/animales', TipoActividad::AnimalAltaHistorica, function (self $p) {
                $baja = $p->datosBaja(null);
                unset($baja['animal_id']);

                return fn () => $p->postJson('/api/animales', $p->datosAnimal(['baja' => $baja]));
            }],
            'editar un animal' => ['PUT|PATCH api/animales/{animal}', TipoActividad::AnimalEdicion, function (self $p) {
                $animal = Animal::factory()->create();
                $cambios = ['raza' => 'Raza de prueba B', 'lote_id' => Lote::factory()->create()->id];

                return fn () => $p->patchJson("/api/animales/{$animal->id}", $cambios);
            }],
            'cargar el censo' => ['POST api/carga-censo/importar', TipoActividad::CensoCargado, function (self $p) {
                Lote::factory()->create(['nombre' => 'Lote de prueba A']);
                $filas = [$p->fila(2, ['Lote' => 'Lote de prueba A']), $p->filaHistorica(3)];

                return fn () => $p->postJson('/api/carga-censo/importar', ['filas' => $filas]);
            }],
            'mover animales' => ['POST api/movimientos-lote', TipoActividad::AnimalesMovidos, function (self $p) {
                $datos = [
                    'operacion_id' => (string) Str::uuid(),
                    'animales' => Animal::factory()->count(2)->create()->modelKeys(),
                    'lote_id' => Lote::factory()->create()->id,
                ];

                return fn () => $p->postJson('/api/movimientos-lote', $datos);
            }],
            'dar de baja' => ['POST api/bajas', TipoActividad::Baja, function (self $p) {
                $datos = $p->datosBaja(Animal::factory()->create()->id);

                return fn () => $p->postJson('/api/bajas', $datos);
            }],
            'corregir una baja' => ['PUT|PATCH api/bajas/{baja}', TipoActividad::BajaCorregida, function (self $p) {
                $baja = Baja::factory()->create();

                return fn () => $p->patchJson("/api/bajas/{$baja->id}", ['motivo' => 'sacrificio']);
            }],
            'anular una baja' => ['POST api/bajas/{baja}/anular', TipoActividad::BajaAnulada, function (self $p) {
                $archivado = Lote::factory()->archivado()->create();
                $baja = Animal::factory()->enLote($archivado)->deBaja()->create()->bajaVigente;

                return fn () => $p->postJson("/api/bajas/{$baja->id}/anular");
            }],
            'crear un lote' => ['POST api/lotes', TipoActividad::LoteAlta, function (self $p) {
                return fn () => $p->postJson('/api/lotes', $p->datosLote());
            }],
            'editar un lote' => ['PUT|PATCH api/lotes/{lote}', TipoActividad::LoteEdicion, function (self $p) {
                $lote = Lote::factory()->create();

                return fn () => $p->patchJson("/api/lotes/{$lote->id}", ['nombre' => 'Lote de prueba Z']);
            }],
            'archivar un lote' => ['POST api/lotes/{lote}/archivar', TipoActividad::LoteArchivado, function (self $p) {
                $lote = Lote::factory()->create();

                return fn () => $p->postJson("/api/lotes/{$lote->id}/archivar");
            }],
            'reactivar un lote' => ['POST api/lotes/{lote}/reactivar', TipoActividad::LoteReactivado, function (self $p) {
                $lote = Lote::factory()->archivado()->create();

                return fn () => $p->postJson("/api/lotes/{$lote->id}/reactivar");
            }],
            'contar' => ['POST api/conteos', TipoActividad::Conteo, function (self $p) {
                $conteos = Lote::factory()->count(2)->create()
                    ->map(fn (Lote $lote) => $p->datosConteo($lote, now()->toIso8601String()))->all();

                return fn () => $p->postJson('/api/conteos', ['conteos' => $conteos]);
            }],
            'alta de material' => ['POST api/materiales', TipoActividad::MaterialAlta, function (self $p) {
                return fn () => $p->postJson('/api/materiales', $p->datosAlta());
            }],
            'cambiar un material' => ['POST api/materiales/{material}/cambios', TipoActividad::MaterialEdicion, function (self $p) {
                $material = Material::factory()->create();

                return fn () => $p->enviarCambio($material, '11:00', ['cantidad' => 8]);
            }],
            'foto de un animal' => ['POST api/animales/{animal}/fotos', TipoActividad::FotosAnadidas, function (self $p) {
                $animal = Animal::factory()->create();

                return fn () => $p->subirFoto($animal, $p->datosFoto());
            }],
            'foto de un material' => ['POST api/materiales/{material}/fotos', TipoActividad::FotosAnadidas, function (self $p) {
                $material = Material::factory()->create();

                return fn () => $p->subirFotoMaterial($material, $p->datosFoto());
            }],
            'borrar la foto de un animal' => ['DELETE api/fotos/{foto}', TipoActividad::FotoBorrada, function (self $p) {
                $datos = $p->datosFoto();
                $p->subirFoto(Animal::factory()->create(), $datos)->assertCreated();

                return fn () => $p->deleteJson("/api/fotos/{$datos['id']}");
            }],
            'borrar la foto de un material' => ['DELETE api/fotos/{foto}', TipoActividad::FotoBorrada, function (self $p) {
                $datos = $p->datosFoto();
                $p->subirFotoMaterial(Material::factory()->create(), $datos)->assertCreated();

                return fn () => $p->deleteJson("/api/fotos/{$datos['id']}");
            }],
        ];
    }

    // --- El inventario --------------------------------------------------------

    public function test_toda_ruta_que_modifica_datos_tiene_decidida_su_actividad(): void
    {
        $decididas = [...array_column(self::operaciones(), 0), ...array_keys(self::SIN_ACTIVIDAD)];
        $sinDecidir = array_diff($this->rutasQueModifican(), $decididas);

        $this->assertSame([], array_values($sinDecidir), implode("\n", [
            'Falta decidir qué actividad deja cada una de estas rutas:',
            ...array_map(fn (string $ruta) => "  - $ruta", $sinDecidir),
            '',
            'Si cambia datos de la explotación:',
            '  1. Elige su tipo en App\Enums\TipoActividad, o añade uno nuevo.',
            '  2. Llama a RegistroActividad::registrar() dentro de la transacción de la operación.',
            '  3. Añade una operación de ejemplo a operaciones(), en tests/Feature/ActividadInventarioTest.php.',
            'Si no los cambia: añádela a SIN_ACTIVIDAD, en ese mismo archivo, con el motivo.',
            '',
        ]));
    }

    public function test_el_inventario_no_nombra_rutas_que_ya_no_existen(): void
    {
        $decididas = [...array_column(self::operaciones(), 0), ...array_keys(self::SIN_ACTIVIDAD)];

        $this->assertSame(
            [],
            array_values(array_diff($decididas, $this->rutasQueModifican())),
            'Estas rutas ya no existen: quítalas de ActividadInventarioTest.',
        );
    }

    public function test_cada_tipo_de_actividad_lo_deja_alguna_operacion(): void
    {
        $valores = fn (array $tipos) => array_map(fn (TipoActividad $tipo) => $tipo->value, $tipos);

        $this->assertSame(
            [],
            array_values(array_diff($valores(TipoActividad::cases()), $valores(array_column(self::operaciones(), 1)))),
            'Ninguna operación deja estos tipos: añade un ejemplo a operaciones() o quítalos de TipoActividad.',
        );
    }

    /**
     * Las rutas de la API que no son de solo lectura, como "POST api/lotes".
     *
     * @return list<string>
     */
    private function rutasQueModifican(): array
    {
        return collect(Rutas::getRoutes()->getRoutes())
            ->filter(fn (Route $ruta) => str_starts_with($ruta->uri(), 'api/')
                && array_intersect($ruta->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
            ->map(self::nombre(...))
            ->unique()->values()->all();
    }

    private static function nombre(Route $ruta): string
    {
        return implode('|', $ruta->methods()).' '.$ruta->uri();
    }

    // --- Cada operación de la lista ----------------------------------------------

    /**
     * @param  Closure(self): (Closure(): TestResponse)  $preparar
     */
    #[DataProvider('operaciones')]
    public function test_deja_exactamente_la_entrada_que_dice_el_inventario(string $ruta, TipoActividad $tipo, Closure $preparar): void
    {
        $usuario = $this->entrar();
        $hacer = $preparar($this);
        Actividad::query()->delete();
        $usada = null;
        Event::listen(RouteMatched::class, function (RouteMatched $evento) use (&$usada) {
            $usada = self::nombre($evento->route);
        });

        $hacer()->assertSuccessful();

        $this->assertSame($ruta, $usada, 'La operación de ejemplo no usa la ruta que dice.');
        $this->assertSame(
            [[$tipo->value, $usuario->id]],
            Actividad::all()->map(fn (Actividad $entrada) => [$entrada->tipo->value, $entrada->creado_por])->all(),
            "«{$ruta}» tiene que dejar una sola entrada, de tipo «{$tipo->value}» y del usuario de la sesión.",
        );
    }

    /**
     * Todo o nada, en los dos sentidos: si no se puede guardar la entrada, no
     * queda la operación; y si algo falla con la entrada ya guardada, tampoco
     * queda la entrada.
     *
     * @param  Closure(self): (Closure(): TestResponse)  $preparar
     */
    #[DataProvider('operaciones')]
    public function test_si_falla_no_queda_ni_la_operacion_ni_la_entrada(string $ruta, TipoActividad $tipo, Closure $preparar): void
    {
        $this->entrar();
        $hacer = $preparar($this);
        $antes = $this->todoLoGuardado();

        foreach ([false, true] as $despuesDeGuardar) {
            $falla = new RegistroQueFalla($despuesDeGuardar);
            $this->app->instance(RegistroActividad::class, $falla);
            // Cada ruta recuerda su controlador, con los servicios ya creados
            collect(Rutas::getRoutes()->getRoutes())->each->flushController();

            $hacer()->assertServerError();

            $this->assertSame(1, $falla->llamadas, 'El error no ha sido el del registro, o se ha registrado más de una vez.');
            $this->assertEquals(
                $antes,
                $this->todoLoGuardado(),
                "«{$ruta}» ha fallado al registrar la actividad, pero ha dejado algo guardado. "
                .'¿Se llama a registrar() dentro de la misma transacción que la operación?',
            );
        }
    }

    /**
     * Contenido de todas las tablas y los archivos de fotos que hay.
     *
     * @return array<string, mixed>
     */
    private function todoLoGuardado(): array
    {
        $tablas = collect(Schema::getTableListing(schemaQualified: false))
            ->mapWithKeys(fn (string $tabla) => [
                $tabla => DB::table($tabla)->get()->map(fn (object $fila) => (array) $fila)->all(),
            ])->all();

        return [...$tablas, 'archivos' => $this->discoFotos()->allFiles()];
    }

    // --- Fallos reales después de registrar -------------------------------------------

    public function test_si_la_carpeta_de_fotos_no_se_puede_renombrar_no_queda_entrada(): void
    {
        $this->entrar();
        $animal = Animal::factory()->create(['codigo_oficial' => 'ES000000000001']);
        $material = Material::factory()->create(['nombre' => 'Comedero de prueba']);
        $nuevo = clone $material;
        $nuevo->nombre = 'Otro nombre de prueba';
        // La carpeta nueva ya existe: el cambio de nombre responde 409
        foreach ([$animal->carpetaFotos(), 'ovejas/ES000000000002', $material->carpetaFotos(), $nuevo->carpetaFotos()] as $carpeta) {
            $this->discoFotos()->put("$carpeta/prueba.jpg", 'x');
        }
        $antes = $this->todoLoGuardado();

        $this->patchJson("/api/animales/{$animal->id}", ['codigo_oficial' => 'ES000000000002'])->assertConflict();
        $this->enviarCambio($material, '11:00', ['nombre' => 'Otro nombre de prueba'])->assertConflict();

        $this->assertEquals($antes, $this->todoLoGuardado());
    }
}
