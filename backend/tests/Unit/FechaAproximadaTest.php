<?php

namespace Tests\Unit;

use App\Enums\PrecisionFecha;
use App\Utilidades\FechaAproximada;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Fechas aproximadas como periodos y comparación "es seguro anterior".
 */
class FechaAproximadaTest extends TestCase
{
    public function test_periodo_de_una_fecha_exacta(): void
    {
        $fecha = FechaAproximada::desde('2021-03-14', PrecisionFecha::Exacta);

        $this->assertSame('2021-03-14', $fecha->inicio()->toDateString());
        $this->assertSame('2021-03-14', $fecha->fin()->toDateString());
    }

    public function test_periodo_de_un_mes(): void
    {
        $fecha = FechaAproximada::desde('2024-02-01', PrecisionFecha::Mes);

        $this->assertSame('2024-02-01', $fecha->inicio()->toDateString());
        $this->assertSame('2024-02-29', $fecha->fin()->toDateString());
    }

    public function test_periodo_de_un_anio(): void
    {
        $fecha = FechaAproximada::desde('2021-01-01', 'anio');

        $this->assertSame('2021-01-01', $fecha->inicio()->toDateString());
        $this->assertSame('2021-12-31', $fecha->fin()->toDateString());
    }

    public function test_acepta_objetos_de_fecha(): void
    {
        $fecha = FechaAproximada::desde(Carbon::parse('2021-03-14 10:30:00'));

        $this->assertSame('2021-03-14', $fecha->inicio()->toDateString());
    }

    /**
     * @return array<string, array{mixed, mixed}>
     */
    public static function sinComparacion(): array
    {
        return [
            'sin fecha' => [null, PrecisionFecha::Exacta],
            'precisión desconocida' => ['2021-03-14', PrecisionFecha::Desconocida],
            'sin precisión' => ['2021-03-14', null],
            'precisión no válida' => ['2021-03-14', 'semana'],
            'formato incorrecto' => ['14/03/2021', PrecisionFecha::Exacta],
            'día que no existe' => ['2021-02-30', PrecisionFecha::Exacta],
        ];
    }

    #[DataProvider('sinComparacion')]
    public function test_devuelve_null_si_no_se_puede_comparar(mixed $fecha, mixed $precision): void
    {
        $this->assertNull(FechaAproximada::desde($fecha, $precision));
    }

    /**
     * Casos con un nacimiento exacto el 10/05/2021 y una baja posterior a
     * comprobar: true si es seguro que la baja es anterior al nacimiento.
     *
     * @return array<string, array{string, PrecisionFecha, bool}>
     */
    public static function bajasFrenteANacimiento(): array
    {
        return [
            'exacta, el día anterior' => ['2021-05-09', PrecisionFecha::Exacta, true],
            'exacta, el mismo día' => ['2021-05-10', PrecisionFecha::Exacta, false],
            'exacta, después' => ['2021-06-01', PrecisionFecha::Exacta, false],
            'mes anterior' => ['2021-04-01', PrecisionFecha::Mes, true],
            'mismo mes' => ['2021-05-01', PrecisionFecha::Mes, false],
            'año anterior' => ['2020-01-01', PrecisionFecha::Anio, true],
            'mismo año' => ['2021-01-01', PrecisionFecha::Anio, false],
        ];
    }

    #[DataProvider('bajasFrenteANacimiento')]
    public function test_es_seguro_anterior_frente_a_una_fecha_exacta(string $baja, PrecisionFecha $precision, bool $esperado): void
    {
        $nacimiento = FechaAproximada::desde('2021-05-10', PrecisionFecha::Exacta);

        $this->assertSame($esperado, FechaAproximada::desde($baja, $precision)->esSeguroAnteriorA($nacimiento));
    }

    public function test_dos_fechas_aproximadas(): void
    {
        $nacimiento = FechaAproximada::desde('2021-01-01', PrecisionFecha::Anio);

        // Una baja en marzo de 2021 pudo ser después del nacimiento.
        $this->assertFalse(FechaAproximada::desde('2021-03-01', PrecisionFecha::Mes)->esSeguroAnteriorA($nacimiento));
        // Una baja en diciembre de 2020 es seguro anterior a cualquier día de 2021.
        $this->assertTrue(FechaAproximada::desde('2020-12-01', PrecisionFecha::Mes)->esSeguroAnteriorA($nacimiento));
    }
}
