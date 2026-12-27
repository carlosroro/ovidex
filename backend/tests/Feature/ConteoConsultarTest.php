<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Conteo;
use App\Models\Lote;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * GET /api/conteos?desde=&hasta= y GET /api/conteos/{fecha}
 */
class ConteoConsultarTest extends TestCase
{
    use PeticionesDelFrontend, RefreshDatabase;

    private Lote $loteA;

    private Lote $loteB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->entrar();
        // B antes que A, para que el orden no salga bien por casualidad.
        $this->loteB = Lote::factory()->create(['nombre' => 'Lote de prueba B']);
        $this->loteA = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
    }

    private function contar(Lote $lote, string $momento, int $adultos = 10): Conteo
    {
        return Conteo::factory()->for($lote)->contadoEl($momento)->create(['adultos' => $adultos]);
    }

    public function test_el_periodo_trae_solo_los_que_valen_y_ordenados(): void
    {
        $this->contar($this->loteA, '2026-01-04 20:00'); // fuera
        $this->contar($this->loteB, '2026-01-05 20:00', 1);
        $this->contar($this->loteB, '2026-01-06 20:00', 3);
        $this->contar($this->loteA, '2026-01-06 20:10', 2);
        $this->contar($this->loteA, '2026-01-06 20:00', 99); // sustituido
        $this->contar($this->loteA, '2026-01-07 20:00'); // fuera

        $datos = $this->getJson('/api/conteos?desde=2026-01-05&hasta=2026-01-06')->assertOk()->json('data');

        $this->assertSame(
            [['2026-01-06', 2, 1], ['2026-01-06', 3, 0], ['2026-01-05', 1, 0]],
            array_map(fn (array $conteo) => [$conteo['fecha'], $conteo['adultos'], $conteo['sustituidos']], $datos),
        );
        $this->assertSame([true], array_values(array_unique(array_column($datos, 'vigente'))));
    }

    public function test_el_periodo_no_hace_una_consulta_por_conteo(): void
    {
        foreach (range(1, 9) as $dia) {
            $this->contar($this->loteA, "2026-01-0$dia 20:00");
        }

        DB::enableQueryLog();
        $this->getJson('/api/conteos?desde=2026-01-01&hasta=2026-01-31')->assertJsonCount(9, 'data');

        // Conteos, lotes y autores.
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
    }

    #[DataProvider('periodosNoValidos')]
    public function test_periodo_no_valido(string $consulta, string $campo, string $mensaje): void
    {
        $this->getJson("/api/conteos$consulta")
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => $mensaje]);
    }

    public static function periodosNoValidos(): array
    {
        return [
            'sin fechas' => ['', 'desde', 'Falta la fecha inicial.'],
            'sin fecha final' => ['?desde=2026-01-01', 'hasta', 'Falta la fecha final.'],
            'fecha no válida' => ['?desde=2026-02-31&hasta=2026-03-01', 'desde', 'La fecha inicial no es válida.'],
            'al revés' => ['?desde=2026-01-02&hasta=2026-01-01', 'hasta', 'La fecha final no puede ser anterior a la inicial.'],
            '367 días' => ['?desde=2025-01-01&hasta=2026-01-02', 'hasta', 'El periodo no puede tener más de 366 días.'],
        ];
    }

    public function test_admite_un_periodo_de_366_dias(): void
    {
        $this->getJson('/api/conteos?desde=2025-01-01&hasta=2026-01-01')->assertOk();
    }

    public function test_el_detalle_trae_tambien_los_sustituidos(): void
    {
        $this->contar($this->loteB, '2026-01-06 20:00', 3);
        $this->contar($this->loteA, '2026-01-06 20:00', 1);
        $this->contar($this->loteA, '2026-01-06 20:10', 2);

        $datos = $this->getJson('/api/conteos/2026-01-06')->assertOk()->json('data');

        $this->assertSame(
            [[2, true, 1], [1, false, 0], [3, true, 0]],
            array_map(fn (array $conteo) => [$conteo['adultos'], $conteo['vigente'], $conteo['sustituidos']], $datos),
        );
    }

    public function test_un_dia_sin_conteos_es_una_lista_vacia(): void
    {
        $this->getJson('/api/conteos/2026-01-06')->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_un_movimiento_y_una_baja_posteriores_no_cambian_lo_esperado(): void
    {
        $usuario = $this->entrar();
        [$vendida, $movida] = Animal::factory()->count(2)->enLote($this->loteA)->create()->all();
        Conteo::factory()->for($this->loteA)->contadoEl('2026-01-06 20:00')
            ->create(['adultos' => 1, 'adultos_esperados' => 2]);

        app(Bajas::class)->darDeBaja($vendida, [
            'id' => (string) Str::uuid(), 'motivo' => 'venta', 'fecha' => now()->toDateString(), 'precision_fecha' => 'exacta',
        ], $usuario);
        app(CambiosLote::class)->mover([$movida->id], $this->loteB, $usuario, (string) Str::uuid());

        $this->getJson('/api/conteos/2026-01-06')
            ->assertJsonPath('data.0.adultos', 1)
            ->assertJsonPath('data.0.adultos_esperados', 2);
    }
}
