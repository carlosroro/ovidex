<?php

namespace Tests\Unit;

use App\Utilidades\HoraDelMovil;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Con qué momento se ordena algo hecho en el móvil. En todas las pruebas, el
 * servidor marca las 20:00:00 (UTC).
 */
class HoraDelMovilTest extends TestCase
{
    /**
     * @return array<string, array{string, bool, string}>
     */
    public static function horas(): array
    {
        return [
            'a la vez' => ['20:00:00', false, '20:00:00'],
            'llega tarde' => ['08:30:00', false, '08:30:00'],
            'justo en el margen' => ['20:02:00', false, '20:02:00'],
            'un segundo más que el margen' => ['20:02:01', true, '20:00:00'],
            'una hora adelantada' => ['21:00:00', true, '20:00:00'],
        ];
    }

    #[DataProvider('horas')]
    public function test_momento_de_orden(string $hora, bool $adelantada, string $orden): void
    {
        $movil = $this->movil($hora);

        $this->assertSame($adelantada, $movil->vaAdelantada());
        $this->assertSame("2026-01-10 {$orden}", $movil->momentoDeOrden([])->toDateTimeString());
    }

    public function test_el_momento_va_en_utc_aunque_el_movil_este_en_otra_zona(): void
    {
        $movil = new HoraDelMovil(CarbonImmutable::parse('2026-01-10T20:50:00+01:00'), $this->hora('20:00:00'));

        $this->assertFalse($movil->vaAdelantada());
        $this->assertSame('2026-01-10T19:50:00+00:00', $movil->momentoDeOrden([])->toIso8601String());
    }

    public function test_una_correccion_adelantada_no_queda_detras_de_lo_que_corrige(): void
    {
        // Lo anterior iba 1 min 30 s por delante (dentro del margen) y la
        // corrección, 2 min 30 s (fuera): sin la excepción iría a las 20:00:00.
        $orden = $this->movil('20:02:30')->momentoDeOrden([$this->anterior('20:01:30', '20:01:30')]);

        $this->assertSame('2026-01-10 20:01:30', $orden->toDateTimeString());
    }

    public function test_de_varios_anteriores_cuenta_el_de_orden_mas_alto(): void
    {
        $orden = $this->movil('20:02:30')->momentoDeOrden([
            $this->anterior('20:01:00', '20:01:00'),
            $this->anterior('20:01:45', '20:01:45'),
            $this->anterior('09:00:00', '09:00:00'),
        ]);

        $this->assertSame('2026-01-10 20:01:45', $orden->toDateTimeString());
    }

    public function test_lo_hecho_despues_segun_el_movil_no_cuenta_como_anterior(): void
    {
        $orden = $this->movil('20:02:30')->momentoDeOrden([
            $this->anterior('20:02:30', '20:01:30'),
            $this->anterior('20:05:00', '20:01:30'),
        ]);

        $this->assertSame('2026-01-10 20:00:00', $orden->toDateTimeString());
    }

    public function test_sin_adelanto_los_anteriores_no_cambian_nada(): void
    {
        $orden = $this->movil('19:00:00')->momentoDeOrden([$this->anterior('18:00:00', '20:01:30')]);

        $this->assertSame('2026-01-10 19:00:00', $orden->toDateTimeString());
    }

    private function movil(string $hora): HoraDelMovil
    {
        return new HoraDelMovil($this->hora($hora), $this->hora('20:00:00'));
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function anterior(string $hora, string $orden): array
    {
        return [$this->hora($hora), $this->hora($orden)];
    }

    private function hora(string $hora): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-01-10 {$hora}", 'UTC');
    }
}
