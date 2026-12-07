<?php

namespace App\Utilidades;

use App\Enums\PrecisionFecha;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Una fecha que puede ser aproximada, vista como un periodo: el día en que
 * pudo empezar y el día en que pudo terminar.
 *
 * - Exacta 14/03/2021 → del 14/03/2021 al 14/03/2021.
 * - Mes 03/2021       → del 01/03/2021 al 31/03/2021.
 * - Año 2021          → del 01/01/2021 al 31/12/2021.
 *
 * Sirve para comprobar el orden de las fechas de un animal (nacimiento,
 * compra, baja) sin rechazar datos que podrían ser correctos: una fecha solo
 * es "seguro anterior" a otra si su periodo termina antes de que empiece el
 * de la otra. Por ejemplo, una baja en "2021" no es seguro anterior a un
 * nacimiento el 10/05/2021 (pudo ser en diciembre), pero una baja en "2020"
 * sí lo es.
 *
 * Es inmutable (CarbonImmutable): sumar o restar días crea fechas nuevas en
 * lugar de cambiar la original.
 */
final class FechaAproximada
{
    private function __construct(
        private readonly CarbonImmutable $inicio,
        private readonly CarbonImmutable $fin,
    ) {}

    /**
     * Crea el periodo a partir de una fecha (AAAA-MM-DD o un objeto de fecha)
     * y su precisión. Devuelve null si no se puede comparar: sin fecha, con
     * precisión desconocida o con una fecha que no es válida (de eso ya se
     * queja la regla de formato de la validación).
     */
    public static function desde(mixed $fecha, PrecisionFecha|string|null $precision = PrecisionFecha::Exacta): ?self
    {
        $precision = is_string($precision) ? PrecisionFecha::tryFrom($precision) : $precision;
        if ($precision === null || $precision === PrecisionFecha::Desconocida) {
            return null;
        }

        $dia = self::leerFecha($fecha);
        if ($dia === null) {
            return null;
        }

        return match ($precision) {
            PrecisionFecha::Exacta => new self($dia, $dia),
            PrecisionFecha::Mes => new self($dia->startOfMonth(), $dia->endOfMonth()->startOfDay()),
            PrecisionFecha::Anio => new self($dia->startOfYear(), $dia->endOfYear()->startOfDay()),
        };
    }

    /**
     * ¿Es seguro que esta fecha es anterior a la otra? Solo si todo su
     * periodo acaba antes de que empiece el de la otra.
     */
    public function esSeguroAnteriorA(self $otra): bool
    {
        return $this->fin->lt($otra->inicio);
    }

    public function inicio(): CarbonImmutable
    {
        return $this->inicio;
    }

    public function fin(): CarbonImmutable
    {
        return $this->fin;
    }

    private static function leerFecha(mixed $fecha): ?CarbonImmutable
    {
        if ($fecha instanceof DateTimeInterface) {
            return CarbonImmutable::instance($fecha)->startOfDay();
        }

        if (! is_string($fecha) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes)
            || ! checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $fecha);
    }
}
