<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\CambioMaterial;
use App\Models\Conteo;
use App\Models\Foto;
use App\Models\Lote;
use App\Models\Material;
use App\Models\MovimientoLote;
use App\Models\OperacionMaterial;
use App\Models\User;
use App\Servicios\RegistroActividad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Soporte\ComprobarActividad;
use Tests\Soporte\DatosDeBaja;
use Tests\Soporte\DatosDeConteo;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\FotosDePrueba;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * La entrada que dejan las bajas, los conteos, el material y las fotos, por
 * la API. Como en ActividadCensoTest, se cuentan todas las que hay.
 */
class ActividadModulosTest extends TestCase
{
    use ComprobarActividad, DatosDeBaja, DatosDeConteo, DatosDeMaterial, FotosDePrueba, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        // Las 10:00 en UTC son las 11:00 del móvil (+01:00)
        $this->travelTo('2026-01-11 10:00:00');
        $this->usuario = $this->entrar();
    }

    private function assertHoras(Actividad $entrada, string $hecha, string $ordenada, string $recibida): void
    {
        $this->assertSame(
            [$hecha, $ordenada, $recibida],
            [$entrada->hecha_el->toDateTimeString(), $entrada->ordenada_el->toDateTimeString(), $entrada->created_at->toDateTimeString()],
        );
    }

    // --- Bajas ------------------------------------------------------------------

    public function test_dar_de_baja(): void
    {
        $animal = Animal::factory()->create(['fecha_nacimiento' => '2021-03-14']);
        $datos = $this->datosBaja($animal->id, [
            'motivo' => 'muerte', 'causa' => 'accidente', 'fecha' => '2026-01-05', 'precision_fecha' => 'mes',
            'detalle' => 'Detalle de prueba',
        ]);

        $this->postJson('/api/bajas', $datos)->assertCreated();
        // Otra vez: el animal ya está de baja
        $this->postJson('/api/bajas', $datos)->assertUnprocessable();

        $this->assertUnicaActividad(TipoActividad::Baja, $this->usuario, $animal, [
            'motivo' => 'muerte', 'fecha' => '2026-01-01', 'precision_fecha' => 'mes', 'causa' => 'accidente',
        ], $datos['id']);
        $this->assertHoras(Actividad::sole(), '2026-01-11 10:00:00', '2026-01-11 10:00:00', '2026-01-11 10:00:00');
    }

    public function test_corregir_solo_el_motivo_deja_constancia_de_la_causa_que_se_quita(): void
    {
        $baja = Baja::factory()->muerte()->create();

        $this->patchJson("/api/bajas/{$baja->id}", ['motivo' => 'venta'])->assertOk();

        $this->assertUnicaActividad(TipoActividad::BajaCorregida, $this->usuario, $baja->animal, [
            'baja_id' => $baja->id,
            'cambios' => [
                ['campo' => 'motivo', 'antes' => 'muerte', 'despues' => 'venta'],
                ['campo' => 'causa', 'antes' => 'enfermedad', 'despues' => null],
            ],
        ]);
    }

    public function test_corregir_sin_cambiar_nada_o_con_error_no_deja_entrada(): void
    {
        $baja = Baja::factory()->create();

        $this->patchJson("/api/bajas/{$baja->id}", ['motivo' => 'venta'])->assertOk();
        $this->patchJson("/api/bajas/{$baja->id}", ['motivo' => 'muerte'])->assertUnprocessable();

        $this->assertSinActividad();
    }

    public function test_anular_una_baja_y_repetirlo(): void
    {
        $lote = Lote::factory()->create();
        $baja = Animal::factory()->enLote($lote)->deBaja()->create()->bajaVigente;

        $this->postJson("/api/bajas/{$baja->id}/anular")->assertOk();
        $this->postJson("/api/bajas/{$baja->id}/anular")->assertOk();

        $this->assertUnicaActividad(TipoActividad::BajaAnulada, $this->usuario, $baja->animal, null, $baja->id);
    }

    public function test_anular_con_el_lote_archivado_es_una_entrada_con_el_lote_del_que_sale(): void
    {
        $archivado = Lote::factory()->archivado()->create();
        $baja = Animal::factory()->enLote($archivado)->deBaja()->create()->bajaVigente;

        $this->postJson("/api/bajas/{$baja->id}/anular")
            ->assertOk()
            ->assertJsonPath('data.estado', 'activa')
            ->assertJsonPath('data.lote_id', null);

        $this->assertSame(1, MovimientoLote::count());
        $this->assertUnicaActividad(
            TipoActividad::BajaAnulada, $this->usuario, $baja->animal, ['lote_id' => $archivado->id], $baja->id,
        );
    }

    // --- Conteos ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  ...$conteos
     */
    private function contar(array ...$conteos): TestResponse
    {
        return $this->postJson('/api/conteos', ['conteos' => $conteos]);
    }

    public function test_contar_tres_lotes_a_la_vez_es_una_entrada_con_la_hora_del_ultimo(): void
    {
        [$a, $b, $c] = Lote::factory()->count(3)->create();
        $conteos = [
            $this->datosConteo($b, '2026-01-11T10:40:00+01:00'),
            $this->datosConteo($a, '2026-01-11T10:30:00+01:00'),
            $this->datosConteo($c, '2026-01-11T10:50:00+01:00'),
        ];

        $this->contar(...$conteos)->assertCreated();

        $this->assertUnicaActividad(TipoActividad::Conteo, $this->usuario, null, [
            'fecha' => '2026-01-11',
            // Por orden de hora
            'conteos' => [$conteos[1]['id'], $conteos[0]['id'], $conteos[2]['id']],
            'correcciones' => 0,
        ], $conteos[1]['id']);
        $this->assertHoras(Actividad::sole(), '2026-01-11 09:50:00', '2026-01-11 09:50:00', '2026-01-11 10:00:00');
    }

    public function test_corregir_un_dia_pasado(): void
    {
        $lote = Lote::factory()->create();
        Conteo::factory()->for($lote)->create(['fecha' => '2026-01-08', 'contado_el' => '2026-01-08 19:00:00', 'ordenado_el' => '2026-01-08 19:00:00']);
        $correccion = $this->datosConteo($lote, '2026-01-11T10:55:00+01:00', ['fecha' => '2026-01-08']);

        $this->contar($correccion)->assertCreated();

        // El día corregido está en los datos; la hora es la de la corrección
        $this->assertUnicaActividad(TipoActividad::Conteo, $this->usuario, null, [
            'fecha' => '2026-01-08', 'conteos' => [$correccion['id']], 'correcciones' => 1,
        ], $correccion['id']);
        $this->assertHoras(Actividad::sole(), '2026-01-11 09:55:00', '2026-01-11 09:55:00', '2026-01-11 10:00:00');
    }

    public function test_contar_un_lote_nuevo_y_corregir_otro_a_la_vez(): void
    {
        [$a, $b] = Lote::factory()->count(2)->create();
        $this->contar($this->datosConteo($a, '2026-01-11T10:00:00+01:00'))->assertCreated();
        Actividad::query()->delete();

        $this->contar(
            $this->datosConteo($a, '2026-01-11T10:30:00+01:00'),
            $this->datosConteo($b, '2026-01-11T10:31:00+01:00'),
        )->assertCreated();

        $this->assertSame(1, Actividad::sole()->datos['correcciones']);
        $this->assertCount(2, Actividad::sole()->datos['conteos']);
    }

    public function test_un_conteo_y_su_correccion_en_el_mismo_envio_no_cuentan_como_correccion(): void
    {
        $lote = Lote::factory()->create();

        $this->contar(
            $this->datosConteo($lote, '2026-01-11T10:30:00+01:00', ['adultos' => 9]),
            $this->datosConteo($lote, '2026-01-11T10:31:00+01:00'),
        )->assertCreated();

        $this->assertSame(0, Actividad::sole()->datos['correcciones']);
    }

    public function test_un_conteo_que_llega_tarde_conserva_su_hora_y_no_es_una_correccion(): void
    {
        $lote = Lote::factory()->create();
        $this->contar($this->datosConteo($lote, '2026-01-10T20:10:00+01:00'))->assertCreated();
        $tarde = $this->datosConteo($lote, '2026-01-10T20:00:00+01:00');

        $this->contar($tarde)->assertCreated();

        $entrada = Actividad::where('operacion_id', $tarde['id'])->sole();
        $this->assertSame(0, $entrada->datos['correcciones']);
        $this->assertHoras($entrada, '2026-01-10 19:00:00', '2026-01-10 19:00:00', '2026-01-11 10:00:00');
        $this->assertSame(2, Actividad::count());
    }

    public function test_varios_dias_en_un_envio_son_una_entrada_por_dia(): void
    {
        $lote = Lote::factory()->create();

        $this->contar(
            $this->datosConteo($lote, '2026-01-09T20:00:00+01:00'),
            $this->datosConteo($lote, '2026-01-10T20:00:00+01:00'),
        )->assertCreated();

        $this->assertSame(
            ['2026-01-09', '2026-01-10'],
            Actividad::orderBy('ordenada_el')->get()->map(fn (Actividad $entrada) => $entrada->datos['fecha'])->all(),
        );
    }

    public function test_reenviar_un_conteo_no_deja_otra_entrada(): void
    {
        [$a, $b] = Lote::factory()->count(2)->create();
        $primero = $this->datosConteo($a, '2026-01-11T10:30:00+01:00');

        $this->contar($primero)->assertCreated();
        $this->contar($primero)->assertOk();
        $this->assertSame(1, Actividad::count());

        // Junto con uno nuevo: la entrada nueva solo tiene el nuevo
        $nuevo = $this->datosConteo($b, '2026-01-11T10:40:00+01:00');
        $this->contar($primero, $nuevo)->assertCreated();
        $this->assertSame(2, Actividad::count());
        $this->assertSame([$nuevo['id']], Actividad::where('operacion_id', $nuevo['id'])->sole()->datos['conteos']);
    }

    public function test_un_conteo_con_la_hora_adelantada(): void
    {
        $conteo = $this->datosConteo(Lote::factory()->create(), '2026-01-11T15:00:00+01:00');

        $this->contar($conteo)->assertCreated();

        $this->assertHoras(Actividad::sole(), '2026-01-11 14:00:00', '2026-01-11 10:00:00', '2026-01-11 10:00:00');
    }

    // --- Material -------------------------------------------------------------------

    /**
     * El material, dado de alta por la API, y la actividad vacía.
     *
     * @param  array<string, mixed>  $campos
     */
    private function materialYaGuardado(array $campos = []): Material
    {
        $material = $this->darDeAlta($campos);
        Actividad::query()->delete();

        return $material;
    }

    /**
     * La entrada apunta a esa operación del historial y dice lo mismo: autor,
     * ficha y horas. No copia ningún valor.
     */
    private function assertIgualQueElHistorial(Actividad $entrada, OperacionMaterial $operacion): void
    {
        $this->assertSame($operacion->id, $entrada->operacion_id);
        $this->assertSame($operacion->material_id, $entrada->ficha_id);
        $this->assertSame($operacion->creado_por, $entrada->creado_por);
        $this->assertTrue($operacion->cambiado_el->equalTo($entrada->hecha_el));
        $this->assertTrue($operacion->ordenado_el->equalTo($entrada->ordenada_el));
        $this->assertNull($entrada->datos);
    }

    public function test_alta_de_material_y_su_reenvio(): void
    {
        $datos = $this->datosAlta();

        $this->postJson('/api/materiales', $datos)->assertCreated();
        $this->postJson('/api/materiales', $datos)->assertOk();

        $this->assertUnicaActividad(
            TipoActividad::MaterialAlta, $this->usuario, Material::sole(), null, $datos['id'],
        );
        $this->assertIgualQueElHistorial(Actividad::sole(), OperacionMaterial::sole());
    }

    public function test_cambio_de_material_y_su_reenvio(): void
    {
        $material = $this->materialYaGuardado();
        $id = (string) Str::uuid();

        $this->enviarCambio($material, '11:00', ['cantidad' => 8], $id)->assertOk();
        $this->enviarCambio($material, '11:00', ['cantidad' => 8], $id)->assertOk();

        $this->assertUnicaActividad(TipoActividad::MaterialEdicion, $this->usuario, $material, null, $id);
        $this->assertIgualQueElHistorial(Actividad::sole(), OperacionMaterial::findOrFail($id));
    }

    /**
     * @param  array<string, mixed>  $campos
     * @param  list<string>  $sinAplicar
     */
    #[DataProvider('cambiosQueLleganTarde')]
    public function test_un_cambio_que_llega_tarde_deja_su_entrada_y_el_historial_dice_que_no_se_aplico(
        array $campos,
        array $sinAplicar,
    ): void {
        $material = $this->materialYaGuardado();
        $this->enviarCambio($material, '11:05', ['cantidad' => 8])->assertOk();
        Actividad::query()->delete();
        $id = (string) Str::uuid();

        // Hecho a las 11:00, antes que el de las 11:05
        $this->enviarCambio($material, '11:00', $campos, $id)
            ->assertOk()
            ->assertJsonPath('sin_aplicar', $sinAplicar);

        $this->assertUnicaActividad(TipoActividad::MaterialEdicion, $this->usuario, $material, null, $id);
        $this->assertIgualQueElHistorial(Actividad::sole(), OperacionMaterial::findOrFail($id));
        $this->assertSame($sinAplicar, CambioMaterial::where('operacion_id', $id)->where('aplicado', false)->pluck('campo')->all());
        $this->assertSame(8, $material->fresh()->cantidad);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function cambiosQueLleganTarde(): array
    {
        return [
            'se aplica uno de los dos' => [['cantidad' => 5, 'notas' => 'Notas de prueba'], ['cantidad']],
            'no se aplica ninguno' => [['cantidad' => 5], ['cantidad']],
        ];
    }

    public function test_confirmar_el_valor_que_ya_habia_va_al_historial_pero_no_a_la_actividad(): void
    {
        $compra = ['fecha' => '2021-01-01', 'precision' => 'anio'];
        $material = $this->materialYaGuardado(['precio_unitario' => '12.50', 'fecha_compra' => $compra]);

        $this->enviarCambio($material, '11:00', [
            'cantidad' => 10, 'precio_unitario' => '12.5', 'fecha_compra' => $compra, 'nombre' => 'Comedero  de prueba',
        ])->assertOk();

        $this->assertSame(2, OperacionMaterial::count());
        $this->assertSinActividad();
    }

    public function test_un_cambio_de_material_con_la_hora_adelantada(): void
    {
        $material = $this->materialYaGuardado();
        $id = (string) Str::uuid();

        $this->postJson("/api/materiales/{$material->id}/cambios", [
            'id' => $id, 'cambiado_el' => '2026-01-12T11:00:00+01:00', 'campos' => ['cantidad' => 8],
        ])->assertOk();

        $this->assertHoras(Actividad::sole(), '2026-01-12 10:00:00', '2026-01-11 10:00:00', '2026-01-11 10:00:00');
        $this->assertIgualQueElHistorial(Actividad::sole(), OperacionMaterial::findOrFail($id));
    }

    // --- Fotos ------------------------------------------------------------------------

    public function test_cinco_fotos_seguidas_y_falla_una(): void
    {
        $animal = Animal::factory()->create();
        $tanda = (string) Str::uuid();
        $fotos = array_map(fn () => $this->datosFoto(['tanda_id' => $tanda]), range(1, 5));
        $buena = $fotos[2]['foto'];
        $fotos[2]['foto'] = UploadedFile::fake()->create('notas.txt', 1, 'text/plain');

        foreach ($fotos as $numero => $foto) {
            $this->travelTo("2026-01-11 10:0{$numero}:00");
            $respuesta = $this->subirFoto($animal, $foto);
            $numero === 2 ? $respuesta->assertUnprocessable() : $respuesta->assertCreated();
        }

        $this->assertSame(4, Foto::where('tanda_id', $tanda)->count());
        $this->assertUnicaActividad(TipoActividad::FotosAnadidas, $this->usuario, $animal, null, $tanda);
        $this->assertHoras(Actividad::sole(), '2026-01-11 10:00:00', '2026-01-11 10:00:00', '2026-01-11 10:00:00');

        // Al reintentarla, entra en la misma entrada
        $this->subirFoto($animal, [...$fotos[2], 'foto' => $buena])->assertCreated();
        $this->assertSame(5, Foto::where('tanda_id', $tanda)->count());
        $this->assertSame(1, Actividad::count());
    }

    public function test_si_falla_la_primera_al_guardarse_la_entrada_es_de_la_segunda(): void
    {
        $tanda = (string) Str::uuid();
        $animal = Animal::factory()->create();
        $falla = true;
        Foto::creating(function () use (&$falla) {
            if ($falla) {
                throw new RuntimeException('Fallo de prueba');
            }
        });

        $this->subirFoto($animal, $this->datosFoto(['tanda_id' => $tanda]))->assertServerError();
        $this->assertSinActividad();

        $falla = false;
        $this->travelTo('2026-01-11 10:05:00');
        $this->subirFoto($animal, $this->datosFoto(['tanda_id' => $tanda]))->assertCreated();

        $this->assertUnicaActividad(TipoActividad::FotosAnadidas, $this->usuario, $animal, null, $tanda);
        $this->assertSame('2026-01-11 10:05:00', Actividad::sole()->hecha_el->toDateTimeString());
    }

    public function test_sin_tanda_cada_foto_es_la_suya_y_repetirla_no_deja_otra(): void
    {
        $animal = Animal::factory()->create();
        $foto = $this->datosFoto();

        $this->subirFoto($animal, $foto)->assertCreated();
        $this->subirFoto($animal, $foto)->assertUnprocessable();

        $this->assertSame($foto['id'], Foto::sole()->tanda_id);
        $this->assertUnicaActividad(TipoActividad::FotosAnadidas, $this->usuario, $animal, null, $foto['id']);
    }

    public function test_una_tanda_no_valida_no_guarda_nada(): void
    {
        $datos = $this->datosFoto(['tanda_id' => 'no-es-un-uuid']);

        $this->subirFoto(Animal::factory()->create(), $datos)->assertUnprocessable()->assertJsonValidationErrors('tanda_id');

        $this->assertSame(0, Foto::count());
        $this->assertSinActividad();
    }

    public function test_una_tanda_puede_tener_fotos_de_varios_animales_y_la_cara_sustituida_no_deja_entrada(): void
    {
        [$uno, $otro] = Animal::factory()->count(2)->create();
        $tanda = (string) Str::uuid();

        foreach ([$uno, $otro, $uno] as $animal) {
            $this->subirFoto($animal, $this->datosFoto(['tipo' => 'cara', 'tanda_id' => strtoupper($tanda)]))->assertCreated();
        }

        $this->assertSame(3, Foto::where('tanda_id', $tanda)->count());
        $this->assertUnicaActividad(TipoActividad::FotosAnadidas, $this->usuario, $uno, null, $tanda);
    }

    public function test_dos_fotos_de_material_son_dos_operaciones_del_historial_y_una_entrada(): void
    {
        $material = $this->materialYaGuardado();
        $tanda = (string) Str::uuid();

        $this->subirFotoMaterial($material, $this->datosFoto(['tanda_id' => $tanda]))->assertCreated();
        $this->subirFotoMaterial($material, $this->datosFoto(['tanda_id' => $tanda]))->assertCreated();

        $this->assertSame(2, OperacionMaterial::where('tipo', 'foto_anadida')->count());
        $this->assertSame(2, Foto::where('tanda_id', $tanda)->count());
        $this->assertUnicaActividad(TipoActividad::FotosAnadidas, $this->usuario, $material, null, $tanda);
    }

    public function test_borrar_una_foto_de_un_animal_o_de_un_material(): void
    {
        $tanda = (string) Str::uuid();
        $animal = Animal::factory()->create();
        $material = $this->darDeAlta();
        $deAnimal = $this->datosFoto(['tanda_id' => $tanda]);
        $deMaterial = $this->datosFoto(['tanda_id' => $tanda]);
        $this->subirFoto($animal, $deAnimal)->assertCreated();
        $this->subirFotoMaterial($material, $deMaterial)->assertCreated();

        foreach ([[$deAnimal['id'], $animal], [$deMaterial['id'], $material]] as [$id, $ficha]) {
            Actividad::query()->delete();

            $this->deleteJson("/api/fotos/{$id}")->assertNoContent();
            $this->deleteJson("/api/fotos/{$id}")->assertNotFound();

            $this->assertUnicaActividad(TipoActividad::FotoBorrada, $this->usuario, $ficha, null, $id);
            $this->assertSame($tanda, Actividad::sole()->tanda_id);
        }

        $this->assertSame(1, OperacionMaterial::where('tipo', 'foto_borrada')->count());
    }

    public function test_una_cara_no_se_borra_y_no_deja_entrada(): void
    {
        $cara = $this->datosFoto(['tipo' => 'cara']);
        $this->subirFoto(Animal::factory()->create(), $cara)->assertCreated();
        Actividad::query()->delete();

        $this->deleteJson("/api/fotos/{$cara['id']}")->assertUnprocessable();

        $this->assertSinActividad();
    }

    public function test_si_no_se_puede_registrar_la_foto_sigue_con_sus_archivos(): void
    {
        $datos = $this->datosFoto();
        $this->subirFoto(Animal::factory()->create(), $datos)->assertCreated();
        $archivos = $this->discoFotos()->allFiles();

        $this->mock(RegistroActividad::class)
            ->shouldReceive('registrarFotoBorrada')->once()->andThrow(new RuntimeException('Fallo de prueba'));
        $this->deleteJson("/api/fotos/{$datos['id']}")->assertServerError();

        $this->assertSame(1, Foto::count());
        $this->assertSame($archivos, $this->discoFotos()->allFiles());
    }
}
