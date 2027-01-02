<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\Material;
use App\Models\User;
use App\Servicios\RegistroActividad;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * El servicio que guarda las entradas de la actividad.
 */
class RegistroActividadTest extends TestCase
{
    use RefreshDatabase;

    private RegistroActividad $registro;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registro = app(RegistroActividad::class);
        $this->usuario = User::factory()->create();
    }

    public function test_guarda_quien_que_a_que_ficha_y_cuando(): void
    {
        $this->travelTo('2026-01-11 09:00:00');
        $animal = Animal::factory()->create();
        $operacion = (string) Str::uuid();

        $this->registro->registrar(TipoActividad::Baja, $this->usuario, $animal, ['motivo' => 'venta'], $operacion);

        $entrada = Actividad::sole();
        $this->assertSame(TipoActividad::Baja, $entrada->tipo);
        $this->assertSame($operacion, $entrada->operacion_id);
        $this->assertSame('animal', $entrada->ficha_type);
        $this->assertTrue($entrada->ficha->is($animal));
        $this->assertSame(['motivo' => 'venta'], $entrada->datos);
        $this->assertTrue($entrada->creador->is($this->usuario));
        foreach (['hecha_el', 'ordenada_el', 'created_at'] as $hora) {
            $this->assertSame('2026-01-11 09:00:00', $entrada->$hora->toDateTimeString());
        }
    }

    public function test_la_ficha_puede_ser_un_lote_un_material_o_ninguna(): void
    {
        $lote = Lote::factory()->create();
        $material = Material::factory()->create();

        $this->registro->registrar(TipoActividad::LoteArchivado, $this->usuario, $lote);
        $this->registro->registrar(TipoActividad::MaterialAlta, $this->usuario, $material);
        $this->registro->registrar(TipoActividad::CensoCargado, $this->usuario, datos: ['creados' => 3]);

        $entradas = Actividad::all()->keyBy(fn (Actividad $entrada) => $entrada->tipo->value);
        $this->assertSame('lote', $entradas['lote_archivado']->ficha_type);
        $this->assertTrue($entradas['lote_archivado']->ficha->is($lote));
        $this->assertNull($entradas['lote_archivado']->datos);
        $this->assertTrue($entradas['material_alta']->ficha->is($material));
        $this->assertNull($entradas['censo_cargado']->ficha);
    }

    public function test_sin_operacion_propia_cada_entrada_tiene_la_suya(): void
    {
        $lote = Lote::factory()->create();

        $una = $this->registro->registrar(TipoActividad::LoteEdicion, $this->usuario, $lote);
        $otra = $this->registro->registrar(TipoActividad::LoteEdicion, $this->usuario, $lote);

        $this->assertTrue(Str::isUuid($una->operacion_id));
        $this->assertNotSame($una->operacion_id, $otra->operacion_id);
    }

    public function test_la_misma_operacion_no_admite_dos_entradas_del_mismo_tipo(): void
    {
        $operacion = (string) Str::uuid();
        $this->registro->registrar(TipoActividad::Baja, $this->usuario, operacionId: $operacion);
        // Dar de baja y anular comparten el id de la baja: son tipos distintos
        $this->registro->registrar(TipoActividad::BajaAnulada, $this->usuario, operacionId: $operacion);

        try {
            // En su propia transacción, para poder seguir consultando después
            DB::transaction(fn () => $this->registro->registrar(TipoActividad::Baja, $this->usuario, operacionId: $operacion));
            $this->fail('Se ha guardado una entrada repetida.');
        } catch (UniqueConstraintViolationException) {
            $this->assertSame(2, Actividad::count());
        }
    }

    public function test_la_hora_del_movil_se_guarda_en_utc_y_ordena(): void
    {
        $this->travelTo('2026-01-11 08:00:00');

        $this->registro->registrar(
            TipoActividad::Conteo,
            $this->usuario,
            hechaEl: CarbonImmutable::parse('2026-01-10T20:00:00+01:00'),
        );

        $entrada = Actividad::sole();
        $this->assertSame('2026-01-10 19:00:00', $entrada->hecha_el->toDateTimeString());
        $this->assertSame('2026-01-10 19:00:00', $entrada->ordenada_el->toDateTimeString());
        $this->assertSame('2026-01-11 08:00:00', $entrada->created_at->toDateTimeString());
    }

    public function test_con_el_movil_adelantado_ordena_la_hora_del_servidor(): void
    {
        $this->travelTo('2026-01-11 08:00:00');

        $this->registro->registrar(
            TipoActividad::Conteo,
            $this->usuario,
            hechaEl: CarbonImmutable::parse('2026-01-11T12:00:00+01:00'),
        );

        $entrada = Actividad::sole();
        $this->assertSame('2026-01-11 11:00:00', $entrada->hecha_el->toDateTimeString());
        $this->assertSame('2026-01-11 08:00:00', $entrada->ordenada_el->toDateTimeString());
    }

    public function test_las_fotos_de_una_tanda_dejan_una_entrada_con_la_hora_y_la_ficha_de_la_primera(): void
    {
        $tanda = (string) Str::uuid();
        [$primero, $segundo] = Animal::factory()->count(2)->create();

        $this->travelTo('2026-01-11 08:00:00');
        $this->registro->registrarTanda($tanda, $this->usuario, $primero);
        $id = Actividad::sole()->id;

        $this->travelTo('2026-01-11 08:05:00');
        $this->registro->registrarTanda(strtoupper($tanda), $this->usuario, $segundo);

        $entrada = Actividad::sole();
        $this->assertSame($id, $entrada->id);
        $this->assertSame(TipoActividad::FotosAnadidas, $entrada->tipo);
        $this->assertSame($tanda, $entrada->operacion_id);
        $this->assertTrue($entrada->ficha->is($primero));
        $this->assertSame($this->usuario->id, $entrada->creado_por);
        foreach (['hecha_el', 'ordenada_el', 'created_at'] as $hora) {
            $this->assertSame('2026-01-11 08:00:00', $entrada->$hora->toDateTimeString());
        }

        $this->registro->registrarTanda((string) Str::uuid(), $this->usuario, $segundo);
        $this->assertSame(2, Actividad::count());
    }

    public function test_si_se_borra_el_usuario_la_entrada_queda_sin_autor(): void
    {
        $this->registro->registrar(TipoActividad::CensoCargado, $this->usuario);

        $this->usuario->delete();

        $this->assertNull(Actividad::sole()->creado_por);
        $this->assertNull(Actividad::sole()->creador);
    }
}
