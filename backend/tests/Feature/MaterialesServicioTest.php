<?php

namespace Tests\Feature;

use App\Enums\TipoOperacionMaterial;
use App\Exceptions\CarpetaFotosNoRenombrable;
use App\Models\CambioMaterial;
use App\Models\Foto;
use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use App\Servicios\Materiales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Servicio Materiales: altas, cambios campo a campo, historial y reenvíos.
 *
 * El material de partida se da de alta a las 09:00 con 10 unidades en la
 * "Nave de prueba 1". El servidor marca siempre las 12:00 (todo en UTC). Las
 * pruebas llaman a cambiar() en el orden en que LLEGAN los cambios; la hora
 * que se indica es la que marcaba el móvil al hacerlos.
 */
class MaterialesServicioTest extends TestCase
{
    use RefreshDatabase;

    private Materiales $materiales;

    private User $ana;

    private User $luis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->materiales = app(Materiales::class);
        $this->ana = User::factory()->create(['nombre' => 'Ana de prueba']);
        $this->luis = User::factory()->create(['nombre' => 'Luis de prueba']);
        $this->travelTo('2026-01-10T12:00:00Z');
    }

    // --- Alta ---------------------------------------------------------------

    public function test_alta_con_los_datos_minimos(): void
    {
        ['material' => $material, 'nuevo' => $nuevo] = $this->materiales->crear(
            (string) Str::uuid(),
            '2026-01-10T10:00:00+01:00',
            ['nombre' => 'Comedero de prueba', 'categoria' => 'comederos', 'cantidad' => 3, 'estado' => 'nuevo'],
            $this->ana,
        );
        $material->refresh();

        $this->assertTrue($nuevo);
        $this->assertNull($material->ubicacion);
        $this->assertNull($material->fecha_compra);
        $this->assertNull($material->precio_unitario);
        $this->assertFalse($material->archivado);
        $this->assertSame($this->ana->id, $material->creado_por);
        $this->assertSame($this->ana->id, $material->modificado_por);
        $this->assertSame('2026-01-10 09:00:00', $material->ultimo_cambio_el->toDateTimeString());

        $operacion = $material->operaciones()->sole();
        $this->assertSame(TipoOperacionMaterial::Alta, $operacion->tipo);
        $this->assertSame($this->ana->id, $operacion->creado_por);
        $this->assertCount(8, $operacion->cambios);
    }

    public function test_un_alta_enviada_dos_veces_no_se_duplica(): void
    {
        $id = (string) Str::uuid();
        $material = $this->alta($id);

        // Lo mismo escrito de otra forma sigue siendo lo mismo.
        $reenvio = $this->materiales->crear($id, '2026-01-10T10:00:00+01:00', [
            ...$this->camposAlta(), 'nombre' => ' Comedero  de prueba ', 'precio_unitario' => '12.500',
        ], $this->ana);

        $this->assertFalse($reenvio['nuevo']);
        $this->assertTrue($material->is($reenvio['material']));
        $this->assertSame(1, Material::count());
        $this->assertSame(1, OperacionMaterial::count());
    }

    public function test_el_reenvio_del_alta_no_deshace_una_edicion_posterior(): void
    {
        $material = $this->alta();
        $this->cambiar($material, '10:00', ['cantidad' => 8]);

        $reenvio = $this->materiales->crear($material->id, '2026-01-10T09:00:00Z', $this->camposAlta(), $this->ana);

        $this->assertFalse($reenvio['nuevo']);
        $this->assertSame(8, $reenvio['material']->cantidad);
        $this->assertSame(8, $material->fresh()->cantidad);
    }

    public function test_el_mismo_uuid_con_otros_datos_se_rechaza(): void
    {
        $material = $this->alta();

        $this->assertRechazado('id', fn () => $this->materiales->crear(
            $material->id, '2026-01-10T09:00:00Z', [...$this->camposAlta(), 'cantidad' => 99], $this->ana,
        ));
        $this->assertSame(10, $material->fresh()->cantidad);
    }

    public function test_si_falla_el_historial_no_queda_el_material(): void
    {
        CambioMaterial::creating(fn (CambioMaterial $cambio) => $cambio->campo === 'notas'
            ? throw new RuntimeException('Fallo de prueba')
            : null);

        try {
            $this->alta();
            $this->fail('Tenía que fallar');
        } catch (RuntimeException) {
        }

        $this->assertSame(0, Material::count());
        $this->assertSame(0, OperacionMaterial::count());
        $this->assertSame(0, CambioMaterial::count());
    }

    public function test_si_otra_peticion_se_adelanta_el_alta_se_repite_una_sola_vez(): void
    {
        $intentos = 0;
        Material::creating(function () use (&$intentos) {
            if (++$intentos === 1) {
                throw $this->claveRepetida();
            }
        });

        $this->alta();

        $this->assertSame(2, $intentos);
        $this->assertSame(1, Material::count());
    }

    public function test_si_vuelve_a_fallar_el_error_sigue_adelante(): void
    {
        $intentos = 0;
        Material::creating(function () use (&$intentos) {
            $intentos++;
            throw $this->claveRepetida();
        });

        try {
            $this->alta();
            $this->fail('Tenía que fallar');
        } catch (UniqueConstraintViolationException) {
        }

        $this->assertSame(2, $intentos);
        $this->assertSame(0, Material::count());
    }

    // --- Un cambio ----------------------------------------------------------

    public function test_cambia_solo_los_campos_enviados(): void
    {
        $material = $this->alta();

        $sinAplicar = $this->cambiar($material, '10:00', ['cantidad' => 8], $this->luis);

        $material->refresh();
        $this->assertSame([], $sinAplicar);
        $this->assertSame(8, $material->cantidad);
        $this->assertSame('Nave de prueba 1', $material->ubicacion);
        // El precio por unidad no depende de la cantidad.
        $this->assertSame('12.500000', $material->precio_unitario);
        $this->assertSame($this->ana->id, $material->creado_por);
        $this->assertSame($this->luis->id, $material->modificado_por);
        $this->assertSame([['10:00', 'Luis de prueba', 'cantidad', 10, 8, true]], $this->historial($material));
    }

    public function test_la_fecha_de_compra_y_su_precision_cambian_juntas(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:00', ['fecha_compra' => ['fecha' => '2021-03-14', 'precision' => 'anio']]);
        $this->assertSame('2021-01-01', $material->fresh()->fecha_compra->toDateString());
        $this->assertSame('anio', $material->fresh()->precision_compra->value);

        $this->cambiar($material, '10:01', ['fecha_compra' => null]);
        $this->assertNull($material->fresh()->fecha_compra);
        $this->assertNull($material->fresh()->precision_compra);

        $cambios = $this->historial($material);
        $this->assertSame(['fecha' => '2021-01-01', 'precision' => 'anio'], $cambios[1][3]);
        $this->assertNull($cambios[1][4]);
    }

    public function test_una_edicion_vale_mas_que_el_alta_aunque_su_hora_sea_anterior(): void
    {
        $material = $this->alta();

        // El otro móvil lleva el reloj atrasado: dice que fue antes del alta.
        $this->assertSame([], $this->cambiar($material, '08:00', ['cantidad' => 8]));
        $this->assertSame(8, $material->fresh()->cantidad);
    }

    // --- Dos personas, el mismo campo -----------------------------------------

    public function test_mismo_campo_vale_el_hecho_mas_tarde(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:00', ['cantidad' => 8], $this->ana);
        $this->cambiar($material, '10:05', ['cantidad' => 9], $this->luis);

        $this->assertSame(9, $material->fresh()->cantidad);
        $this->assertSame([
            ['10:00', 'Ana de prueba', 'cantidad', 10, 8, true],
            ['10:05', 'Luis de prueba', 'cantidad', 8, 9, true],
        ], $this->historial($material));
    }

    public function test_un_cambio_antiguo_que_llega_despues_no_pisa_al_reciente(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:05', ['cantidad' => 9], $this->luis);
        $sinAplicar = $this->cambiar($material, '10:00', ['cantidad' => 8], $this->ana);

        $material->refresh();
        $this->assertSame(['cantidad'], $sinAplicar);
        $this->assertSame(9, $material->cantidad);
        // Ana ha sido la última en llegar, pero no en modificarlo.
        $this->assertSame($this->luis->id, $material->modificado_por);
        $this->assertSame('2026-01-10 10:05:00', $material->ultimo_cambio_el->toDateTimeString());
        $this->assertSame([
            ['10:00', 'Ana de prueba', 'cantidad', 9, 8, false],
            ['10:05', 'Luis de prueba', 'cantidad', 10, 9, true],
        ], $this->historial($material));
    }

    public function test_un_cambio_antiguo_se_aplica_solo_en_los_campos_que_nadie_toco_despues(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:05', ['cantidad' => 9], $this->luis);
        $sinAplicar = $this->cambiar($material, '10:00', ['cantidad' => 8, 'ubicacion' => 'Nave de prueba 2'], $this->ana);

        $this->assertSame(['cantidad'], $sinAplicar);
        $this->assertSame(9, $material->fresh()->cantidad);
        $this->assertSame('Nave de prueba 2', $material->fresh()->ubicacion);
    }

    public function test_confirmar_el_mismo_valor_tambien_cuenta(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:05', ['cantidad' => 10], $this->luis);
        $this->cambiar($material, '10:02', ['cantidad' => 5], $this->ana);

        $this->assertSame(10, $material->fresh()->cantidad);
    }

    // --- Dos personas, campos distintos -----------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function horasDeLosDos(): array
    {
        return [
            'llegan en orden' => ['10:00', '10:05'],
            'llegan al revés' => ['10:05', '10:00'],
            'hechos a la vez' => ['10:00', '10:00'],
        ];
    }

    #[DataProvider('horasDeLosDos')]
    public function test_campos_distintos_se_conservan_los_dos_cambios(string $horaAna, string $horaLuis): void
    {
        $material = $this->alta();

        $this->assertSame([], $this->cambiar($material, $horaAna, ['cantidad' => 8], $this->ana));
        // $material es el objeto de antes: Luis no ha visto el cambio de Ana.
        $this->assertSame([], $this->cambiar($material, $horaLuis, ['ubicacion' => 'Nave de prueba 2'], $this->luis));

        $this->assertSame(8, $material->fresh()->cantidad);
        $this->assertSame('Nave de prueba 2', $material->fresh()->ubicacion);
        $this->assertCount(2, $this->historial($material));
    }

    // --- Archivado ------------------------------------------------------------

    /**
     * @return array<string, array{string}>
     */
    public static function horasDelCambio(): array
    {
        return ['hecho antes de archivar' => ['09:50'], 'hecho después, sin saberlo' => ['10:10']];
    }

    #[DataProvider('horasDelCambio')]
    public function test_un_cambio_de_un_material_archivado_se_aplica_y_sigue_archivado(string $hora): void
    {
        $material = $this->alta();
        $this->cambiar($material, '10:00', ['archivado' => true], $this->luis);

        $sinAplicar = $this->cambiar($material, $hora, ['cantidad' => 8], $this->ana);

        $this->assertSame([], $sinAplicar);
        $this->assertTrue($material->fresh()->archivado);
        $this->assertSame(8, $material->fresh()->cantidad);
        $this->assertCount(2, $this->historial($material));
    }

    public function test_entre_archivar_y_reactivar_tambien_vale_lo_ultimo(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '10:05', ['archivado' => false], $this->luis);
        $sinAplicar = $this->cambiar($material, '10:00', ['archivado' => true], $this->ana);

        $this->assertSame(['archivado'], $sinAplicar);
        $this->assertFalse($material->fresh()->archivado);
    }

    // --- El orden de llegada no importa -----------------------------------------

    public function test_el_resultado_es_el_mismo_lleguen_en_el_orden_que_lleguen(): void
    {
        // Los dos últimos empatan a la misma hora: decide el UUID.
        $cambios = [
            ['10:00', ['cantidad' => 8, 'nombre' => 'Uno de prueba'], $this->ana],
            ['10:05', ['cantidad' => 9, 'estado' => 'regular'], $this->luis],
            ['10:07', ['ubicacion' => 'Nave de prueba 2', 'archivado' => true], $this->ana],
            ['10:07', ['ubicacion' => 'Nave de prueba 3', 'estado' => 'para_reparar'], $this->luis],
        ];

        $ordenes = self::permutaciones(array_keys($cambios));
        $this->assertCount(24, $ordenes);

        foreach ($ordenes as $vuelta => $orden) {
            $material = $this->alta();

            foreach ($orden as $n) {
                [$hora, $campos, $usuario] = $cambios[$n];
                // Distinto en cada vuelta, pero siempre mayor el del cuarto.
                $id = sprintf('0000000%d-0000-4000-8000-%012d', $n, $vuelta);
                $this->cambiar($material, $hora, $campos, $usuario, $id);
            }

            $material->refresh();
            $this->assertSame(
                ['Uno de prueba', 9, 'Nave de prueba 3', 'para_reparar', true, $this->luis->id, '10:07'],
                [
                    $material->nombre, $material->cantidad, $material->ubicacion, $material->estado->value,
                    $material->archivado, $material->modificado_por, $material->ultimo_cambio_el->format('H:i'),
                ],
                'Orden de llegada: '.implode(', ', $orden),
            );
        }
    }

    // --- Reenvíos -------------------------------------------------------------

    public function test_un_cambio_enviado_dos_veces_se_guarda_una_sola_vez(): void
    {
        $material = $this->alta();
        $id = (string) Str::uuid();

        $this->cambiar($material, '10:00', ['cantidad' => 8, 'ubicacion' => null], id: $id);
        $this->cambiar($material, '10:05', ['cantidad' => 9], $this->luis);
        $sinAplicar = $this->cambiar($material, '10:00', ['ubicacion' => null, 'cantidad' => 8], id: $id);

        // La primera vez se aplicó, y el reenvío responde lo mismo.
        $this->assertSame([], $sinAplicar);
        $this->assertSame(9, $material->fresh()->cantidad);
        $this->assertCount(3, $this->historial($material));
    }

    public function test_el_reenvio_de_un_cambio_no_aplicado_lo_sigue_indicando(): void
    {
        $material = $this->alta();
        $id = (string) Str::uuid();

        $this->cambiar($material, '10:05', ['cantidad' => 9]);
        $this->cambiar($material, '10:00', ['cantidad' => 8], id: $id);

        $this->assertSame(['cantidad'], $this->cambiar($material, '10:00', ['cantidad' => 8], id: $id));
    }

    public function test_un_uuid_de_cambio_ya_usado_con_otra_cosa_se_rechaza(): void
    {
        $material = $this->alta();
        $otro = $this->alta();
        $id = (string) Str::uuid();
        $this->cambiar($material, '10:00', ['cantidad' => 8], id: $id);

        $this->assertRechazado('id', fn () => $this->cambiar($material, '10:00', ['cantidad' => 7], id: $id));
        $this->assertRechazado('id', fn () => $this->cambiar($material, '10:01', ['cantidad' => 8], id: $id));
        $this->assertRechazado('id', fn () => $this->cambiar($otro, '10:00', ['cantidad' => 8], id: $id));
        // El de un alta tampoco vale para un cambio.
        $this->assertRechazado('id', fn () => $this->cambiar($material, '10:00', ['cantidad' => 8], id: $material->id));

        $this->assertSame(8, $material->fresh()->cantidad);
        $this->assertSame(10, $otro->fresh()->cantidad);
    }

    // --- Hora adelantada --------------------------------------------------------

    public function test_un_movil_adelantado_no_gana_siempre(): void
    {
        $material = $this->alta();

        // Son las 12:00 y su móvil marca las 13:00.
        $this->cambiar($material, '13:00', ['cantidad' => 8], $this->ana);
        $this->assertSame(8, $material->fresh()->cantidad);
        $this->assertTrue($material->operaciones()->where('tipo', 'edicion')->sole()->tieneHoraAdelantada());

        $this->travelTo('2026-01-10T12:10:00Z');
        $this->cambiar($material, '12:10', ['cantidad' => 9], $this->luis);

        $this->assertSame(9, $material->fresh()->cantidad);
    }

    public function test_dentro_del_margen_se_usa_la_hora_del_movil(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '12:02', ['cantidad' => 8]);

        $operacion = $material->operaciones()->where('tipo', 'edicion')->sole();
        $this->assertFalse($operacion->tieneHoraAdelantada());
        $this->assertSame('12:02', $operacion->ordenado_el->format('H:i'));
    }

    public function test_una_correccion_adelantada_vale_mas_que_lo_que_corrige(): void
    {
        $material = $this->alta();

        $this->cambiar($material, '12:01', ['cantidad' => 8]);
        $this->cambiar($material, '12:03', ['cantidad' => 9]);

        $this->assertSame(9, $material->fresh()->cantidad);
    }

    // --- Nombre y carpeta de fotos ------------------------------------------------

    public function test_al_cambiar_el_nombre_se_renombra_la_carpeta(): void
    {
        $material = $this->alta();
        $antes = $material->carpetaFotos();
        Storage::disk('fotos')->put($antes.'/galeria/foto.jpg', 'x');

        $this->cambiar($material, '10:05', ['nombre' => 'Otro de prueba']);
        // Llega tarde y no se aplica: la carpeta no se toca.
        $this->cambiar($material, '10:00', ['nombre' => 'Antiguo de prueba']);

        $this->assertStringStartsWith('material/otro-de-prueba_', $material->fresh()->carpetaFotos());
        Storage::disk('fotos')->assertExists($material->fresh()->carpetaFotos().'/galeria/foto.jpg');
        Storage::disk('fotos')->assertMissing($antes);
        $this->assertCount(1, Storage::disk('fotos')->directories('material'));
    }

    public function test_si_la_carpeta_no_se_puede_renombrar_no_se_guarda_nada(): void
    {
        $material = $this->alta();
        Storage::disk('fotos')->put($material->carpetaFotos().'/galeria/foto.jpg', 'x');
        $ocupada = 'material/otro-de-prueba_'.substr($material->id, 0, 8);
        Storage::disk('fotos')->put($ocupada.'/ajena.jpg', 'x');

        try {
            $this->cambiar($material, '10:00', ['nombre' => 'Otro de prueba', 'cantidad' => 8]);
            $this->fail('Tenía que fallar');
        } catch (CarpetaFotosNoRenombrable) {
        }

        $this->assertSame('Comedero de prueba', $material->fresh()->nombre);
        $this->assertSame(10, $material->fresh()->cantidad);
        $this->assertSame([], $this->historial($material));
        Storage::disk('fotos')->assertExists($material->carpetaFotos().'/galeria/foto.jpg');
    }

    // --- Foto principal -------------------------------------------------------------

    public function test_elegir_y_quitar_la_foto_principal(): void
    {
        $material = $this->alta();
        $foto = $this->foto($material);

        $this->assertSame([], $this->cambiar($material, '10:00', ['foto_principal_id' => $foto->id]));
        $this->assertSame($foto->id, $material->fresh()->foto_principal_id);

        $this->cambiar($material, '10:01', ['foto_principal_id' => null]);
        $this->assertNull($material->fresh()->foto_principal_id);
    }

    public function test_una_foto_de_otro_material_o_inexistente_se_rechaza(): void
    {
        $material = $this->alta();
        $ajena = $this->foto($this->alta());

        foreach ([$ajena->id, (string) Str::uuid()] as $id) {
            $this->assertRechazado('campos.foto_principal_id', fn () => $this->cambiar(
                $material, '10:00', ['cantidad' => 8, 'foto_principal_id' => $id],
            ));
        }
        $this->assertSame(10, $material->fresh()->cantidad);
    }

    public function test_elegir_una_foto_ya_borrada_no_se_aplica_ni_da_error(): void
    {
        $material = $this->alta();
        $borrada = $this->foto($material);
        $otra = $this->foto($material);
        $this->borrar($borrada, $material);

        $sinAplicar = $this->cambiar($material, '10:05', ['foto_principal_id' => $borrada->id]);
        $this->assertSame(['foto_principal_id'], $sinAplicar);

        // Y no impide elegir otra con un cambio anterior que llega después.
        $this->assertSame([], $this->cambiar($material, '10:02', ['foto_principal_id' => $otra->id]));
        $this->assertSame($otra->id, $material->fresh()->foto_principal_id);
    }

    // --- Ayudas ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function camposAlta(): array
    {
        return [
            'nombre' => 'Comedero de prueba',
            'categoria' => 'comederos',
            'cantidad' => 10,
            'ubicacion' => 'Nave de prueba 1',
            'estado' => 'bueno',
            'precio_unitario' => '12.5',
        ];
    }

    private function alta(?string $id = null): Material
    {
        return $this->materiales->crear(
            $id ?? (string) Str::uuid(), '2026-01-10T09:00:00Z', $this->camposAlta(), $this->ana,
        )['material'];
    }

    /**
     * @param  array<string, mixed>  $campos
     * @return list<string> los campos que no se han aplicado
     */
    private function cambiar(Material $material, string $hora, array $campos, ?User $usuario = null, ?string $id = null): array
    {
        return $this->materiales->cambiar(
            $material, $id ?? (string) Str::uuid(), "2026-01-10T{$hora}:00Z", $campos, $usuario ?? $this->ana,
        )['sin_aplicar'];
    }

    /**
     * Las ediciones, por hora del móvil: [hora, autor, campo, anterior, nuevo,
     * aplicado].
     *
     * @return list<array<int, mixed>>
     */
    private function historial(Material $material): array
    {
        return $material->operaciones()
            ->where('tipo', TipoOperacionMaterial::Edicion)
            ->with('cambios', 'creador')
            ->orderBy('cambiado_el')
            ->get()
            ->flatMap(fn (OperacionMaterial $operacion) => $operacion->cambios->map(fn (CambioMaterial $cambio) => [
                $operacion->cambiado_el->format('H:i'), $operacion->creador->nombre,
                $cambio->campo, $cambio->valor_anterior, $cambio->valor_nuevo, $cambio->aplicado,
            ]))
            ->all();
    }

    private function foto(Model $ficha): Foto
    {
        $foto = new Foto([
            'tipo' => 'galeria', 'archivo' => 'galeria/prueba.jpg', 'tomada_el' => now(),
            'ancho' => 100, 'alto' => 100, 'tamano' => 1000,
        ]);
        $foto->ficha()->associate($ficha);
        $foto->save();

        return $foto;
    }

    private function borrar(Foto $foto, Material $material): void
    {
        $operacion = new OperacionMaterial([
            'material_id' => $material->id, 'tipo' => TipoOperacionMaterial::FotoBorrada,
            'foto_id' => $foto->id, 'cambiado_el' => now(),
        ]);
        $operacion->ordenado_el = now();
        $operacion->save();
        $foto->delete();
    }

    private function claveRepetida(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException('sqlite', 'insert', [], new RuntimeException('Clave repetida de prueba'));
    }

    private function assertRechazado(string $campo, callable $accion): void
    {
        try {
            $accion();
            $this->fail('Tenía que rechazarse');
        } catch (ValidationException $e) {
            $this->assertSame([$campo], array_keys($e->errors()));
        }
    }

    /**
     * @param  list<int>  $elementos
     * @return list<list<int>>
     */
    private static function permutaciones(array $elementos): array
    {
        if (count($elementos) <= 1) {
            return [$elementos];
        }

        $todas = [];
        foreach ($elementos as $i => $primero) {
            $resto = $elementos;
            unset($resto[$i]);
            foreach (self::permutaciones(array_values($resto)) as $orden) {
                $todas[] = [$primero, ...$orden];
            }
        }

        return $todas;
    }
}
