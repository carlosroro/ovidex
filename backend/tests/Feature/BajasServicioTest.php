<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use App\Exceptions\BajaNoPermitida;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use App\Servicios\RegistroActividad;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Soporte\ComprobarBajas;
use Tests\TestCase;

/**
 * Servicio Bajas: dar de baja, alta histórica, corregir y anular, y que el
 * estado del animal y su baja nunca se contradicen, tampoco si algo falla a
 * mitad de una operación.
 */
class BajasServicioTest extends TestCase
{
    use ComprobarBajas, RefreshDatabase;

    private Bajas $bajas;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bajas = app(Bajas::class);
        $this->usuario = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function datosBaja(array $cambios = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'motivo' => MotivoBaja::Venta->value,
            'fecha' => now()->subDay()->toDateString(),
            'precision_fecha' => PrecisionFecha::Exacta->value,
            'causa' => null,
            'detalle' => null,
        ], $cambios);
    }

    /**
     * Ejecuta algo que debe fallar con la excepción indicada.
     *
     * @param  class-string<\Throwable>  $excepcion
     */
    private function debeFallar(string $excepcion, callable $accion): void
    {
        try {
            $accion();
            $this->fail("Se esperaba {$excepcion}");
        } catch (\Throwable $error) {
            $this->assertInstanceOf($excepcion, $error);
        }
    }

    // --- Dar de baja -----------------------------------------------------

    public function test_da_de_baja_con_estado_y_auditoria(): void
    {
        $animal = Animal::factory()->create();
        $id = (string) Str::uuid();

        $baja = $this->bajas->darDeBaja($animal, $this->datosBaja([
            'id' => $id,
            'motivo' => 'muerte',
            'causa' => 'vejez',
            'detalle' => 'Detalle de prueba',
        ]), $this->usuario);

        $this->assertSame($id, $baja->id);
        $this->assertSame(MotivoBaja::Muerte, $baja->motivo);
        $this->assertSame(CausaMuerte::Vejez, $baja->causa);
        $this->assertSame('Detalle de prueba', $baja->detalle);
        $this->assertSame($this->usuario->id, $baja->creado_por);
        $this->assertSame($this->usuario->id, $baja->modificado_por);
        $this->assertTrue($baja->estaVigente());

        $animal->refresh();
        $this->assertSame(EstadoAnimal::Baja, $animal->estado);
        $this->assertSame($this->usuario->id, $animal->modificado_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_normaliza_la_fecha_segun_su_precision(): void
    {
        $baja = $this->bajas->darDeBaja(Animal::factory()->create(), $this->datosBaja([
            'fecha' => '2021-03-14',
            'precision_fecha' => 'mes',
        ]), $this->usuario);

        $this->assertSame('2021-03-01', $baja->fresh()->fecha->toDateString());
    }

    public function test_el_animal_conserva_su_lote(): void
    {
        $lote = Lote::factory()->create();
        $animal = Animal::factory()->enLote($lote)->create();

        $this->bajas->darDeBaja($animal, $this->datosBaja(), $this->usuario);

        $this->assertSame($lote->id, $animal->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
    }

    public function test_un_animal_ya_de_baja_no_se_da_de_baja_otra_vez(): void
    {
        $animal = Animal::factory()->deBaja()->create();

        $this->debeFallar(BajaNoPermitida::class, fn () => $this->bajas->darDeBaja($animal, $this->datosBaja(), $this->usuario));

        $this->assertSame(1, $animal->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_usa_el_estado_actual_y_no_el_del_objeto_recibido(): void
    {
        // El objeto se leyó activo, pero otra persona lo ha dado de baja
        // después: el servicio lo vuelve a leer y lo rechaza.
        $animal = Animal::factory()->create();
        $this->bajas->darDeBaja(Animal::findOrFail($animal->id), $this->datosBaja(), $this->usuario);

        $this->debeFallar(BajaNoPermitida::class, fn () => $this->bajas->darDeBaja($animal, $this->datosBaja(), $this->usuario));

        $this->assertSame(1, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Alta histórica --------------------------------------------------

    public function test_alta_historica_guarda_el_animal_de_baja_con_su_baja(): void
    {
        $animal = Animal::factory()->make(['tipo_electronico' => null, 'origen' => null]);

        $baja = $this->bajas->registrarHistorica($animal, $this->datosBaja([
            'motivo' => 'muerte',
            'causa' => 'desconocida',
            'fecha' => '2019-07-20',
            'precision_fecha' => 'anio',
        ]), $this->usuario);

        $guardado = Animal::findOrFail($animal->id);
        $this->assertSame(EstadoAnimal::Baja, $guardado->estado);
        $this->assertSame($baja->id, $guardado->bajaVigente->id);
        $this->assertSame('2019-01-01', $guardado->bajaVigente->fecha->toDateString());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_alta_historica_solo_para_animales_nuevos(): void
    {
        $animal = Animal::factory()->create();

        $this->debeFallar(\LogicException::class, fn () => $this->bajas->registrarHistorica($animal, $this->datosBaja(), $this->usuario));

        $this->assertSame(EstadoAnimal::Activa, $animal->fresh()->estado);
        $this->assertSame(0, Baja::count());
    }

    // --- Corregir --------------------------------------------------------

    public function test_corrige_los_datos_y_solo_la_auditoria_de_la_baja(): void
    {
        $creador = User::factory()->create();
        $animal = Animal::factory()->deBaja(fn ($baja) => $baja->state([
            'creado_por' => $creador->id,
            'modificado_por' => $creador->id,
        ]))->create();
        $baja = $animal->bajaVigente;
        $modificadoPorAntes = $animal->modificado_por;

        $this->bajas->corregir($baja, $this->datosBaja([
            'id' => (string) Str::uuid(),
            'motivo' => 'muerte',
            'causa' => 'accidente',
            'fecha' => '2026-01-01',
            'precision_fecha' => 'anio',
        ]), $this->usuario);

        $baja->refresh();
        $this->assertSame(MotivoBaja::Muerte, $baja->motivo);
        $this->assertSame(CausaMuerte::Accidente, $baja->causa);
        $this->assertSame(PrecisionFecha::Anio, $baja->precision_fecha);
        $this->assertSame($creador->id, $baja->creado_por);
        $this->assertSame($this->usuario->id, $baja->modificado_por);
        // El id no cambia aunque se envíe otro, ni cambian el animal ni su auditoría.
        $this->assertSame($animal->bajaVigente->id, $baja->id);
        $this->assertSame(EstadoAnimal::Baja, $animal->fresh()->estado);
        $this->assertSame($modificadoPorAntes, $animal->fresh()->modificado_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_una_baja_anulada_no_se_corrige(): void
    {
        $baja = Baja::factory()->anulada()->create();

        $this->debeFallar(BajaNoPermitida::class, fn () => $this->bajas->corregir($baja, $this->datosBaja(['motivo' => 'sacrificio']), $this->usuario));

        $this->assertSame(MotivoBaja::Venta, $baja->fresh()->motivo);
    }

    // --- Anular ----------------------------------------------------------

    public function test_anular_sin_lote(): void
    {
        $animal = Animal::factory()->deBaja()->create();

        $baja = $this->bajas->anular($animal->bajaVigente, $this->usuario);

        $this->assertFalse($baja->estaVigente());
        $this->assertNotNull($baja->anulada_el);
        $this->assertSame($this->usuario->id, $baja->anulada_por);
        $animal->refresh();
        $this->assertSame(EstadoAnimal::Activa, $animal->estado);
        $this->assertSame($this->usuario->id, $animal->modificado_por);
        $this->assertNull($animal->lote_id);
        // La baja anulada no se borra.
        $this->assertSame(1, $animal->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_anular_con_lote_activo_lo_conserva_sin_movimiento(): void
    {
        $lote = Lote::factory()->create();
        $animal = Animal::factory()->enLote($lote)->deBaja()->create();

        $this->bajas->anular($animal->bajaVigente, $this->usuario);

        $this->assertSame($lote->id, $animal->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_anular_con_lote_archivado_lo_saca_con_movimiento(): void
    {
        $lote = Lote::factory()->archivado()->create();
        $animal = Animal::factory()->enLote($lote)->deBaja()->create();

        $this->bajas->anular($animal->bajaVigente, $this->usuario);

        $animal->refresh();
        $this->assertSame(EstadoAnimal::Activa, $animal->estado);
        $this->assertNull($animal->lote_id);

        $movimiento = MovimientoLote::sole();
        $this->assertSame($animal->id, $movimiento->animal_id);
        $this->assertSame($lote->id, $movimiento->lote_origen_id);
        $this->assertNull($movimiento->lote_destino_id);
        $this->assertSame($this->usuario->id, $movimiento->creado_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_anular_dos_veces_no_cambia_nada(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $baja = $this->bajas->anular($animal->bajaVigente, $this->usuario);
        $anuladaEl = $baja->anulada_el;

        $otro = User::factory()->create();
        $otraVez = $this->bajas->anular($baja, $otro);

        $this->assertEquals($anuladaEl, $otraVez->anulada_el);
        $this->assertSame($this->usuario->id, $otraVez->fresh()->anulada_por);
        $this->assertSame($this->usuario->id, $animal->fresh()->modificado_por);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_anular_una_baja_antigua_no_toca_la_vigente(): void
    {
        // Baja, anulación y nueva baja: anular otra vez la primera no
        // reactiva el animal.
        $animal = Animal::factory()->deBaja()->create();
        $primera = $this->bajas->anular($animal->bajaVigente, $this->usuario);
        $segunda = $this->bajas->darDeBaja($animal, $this->datosBaja(), $this->usuario);

        $this->bajas->anular($primera, $this->usuario);

        $this->assertSame(EstadoAnimal::Baja, $animal->fresh()->estado);
        $this->assertTrue($segunda->fresh()->estaVigente());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_volver_a_dar_de_baja_tras_anular(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $this->bajas->anular($animal->bajaVigente, $this->usuario);

        $this->bajas->darDeBaja($animal, $this->datosBaja(['motivo' => 'sacrificio']), $this->usuario);

        $this->assertSame(2, $animal->bajas()->count());
        $this->assertSame(1, $animal->bajas()->whereNull('anulada_el')->count());
        $this->assertSame(MotivoBaja::Sacrificio, $animal->fresh()->bajaVigente->motivo);
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Fallos a mitad de una operación ---------------------------------

    public function test_si_falla_la_escritura_de_la_baja_el_animal_sigue_activo(): void
    {
        // Una baja con un id que ya existe: la base de datos rechaza la fila.
        $existente = Baja::factory()->create();
        $animal = Animal::factory()->create();

        $this->debeFallar(QueryException::class, fn () => $this->bajas->darDeBaja($animal, $this->datosBaja(['id' => $existente->id]), $this->usuario));

        $this->assertSame(EstadoAnimal::Activa, $animal->fresh()->estado);
        $this->assertSame(0, $animal->bajas()->count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_si_falla_el_cambio_del_animal_al_dar_de_baja_no_queda_la_baja(): void
    {
        $animal = Animal::factory()->create();
        Animal::saving(fn () => throw new RuntimeException('Fallo de prueba'));

        $this->debeFallar(RuntimeException::class, fn () => $this->bajas->darDeBaja($animal, $this->datosBaja(), $this->usuario));

        $this->assertSame(EstadoAnimal::Activa, $animal->fresh()->estado);
        $this->assertSame(0, Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_si_falla_el_cambio_del_animal_al_anular_la_baja_sigue_vigente(): void
    {
        $animal = Animal::factory()->deBaja()->create();
        $baja = $animal->bajaVigente;
        Animal::saving(fn () => throw new RuntimeException('Fallo de prueba'));

        $this->debeFallar(RuntimeException::class, fn () => $this->bajas->anular($baja, $this->usuario));

        $this->assertTrue($baja->fresh()->estaVigente());
        $this->assertSame(EstadoAnimal::Baja, $animal->fresh()->estado);
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_si_falla_la_salida_del_lote_archivado_no_cambia_nada(): void
    {
        $lote = Lote::factory()->archivado()->create();
        $animal = Animal::factory()->enLote($lote)->deBaja()->create();
        $baja = $animal->bajaVigente;

        // Un CambiosLote que falla al mover, después de haber reactivado el
        // animal y anulado la baja dentro de la transacción.
        $falla = new class(app(RegistroActividad::class)) extends CambiosLote
        {
            public function aplicarMovimiento(array $idsAnimales, ?Lote $destino, ?User $usuario, string $operacionId): Collection
            {
                throw new RuntimeException('Fallo de prueba');
            }
        };

        $this->debeFallar(RuntimeException::class, fn () => (new Bajas($falla, app(RegistroActividad::class)))->anular($baja, $this->usuario));

        $this->assertTrue($baja->fresh()->estaVigente());
        $animal->refresh();
        $this->assertSame(EstadoAnimal::Baja, $animal->estado);
        $this->assertSame($lote->id, $animal->lote_id);
        $this->assertSame(0, MovimientoLote::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_si_falla_el_alta_historica_no_queda_el_animal(): void
    {
        $existente = Baja::factory()->create();
        $animal = Animal::factory()->make();

        $this->debeFallar(QueryException::class, fn () => $this->bajas->registrarHistorica($animal, $this->datosBaja(['id' => $existente->id]), $this->usuario));

        $this->assertNull(Animal::find($animal->id));
        $this->assertEstadoYBajasCoinciden();
    }
}
