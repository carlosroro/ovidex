<?php

namespace App\Enums;

/**
 * Qué parte de una fecha se conoce de verdad.
 *
 * La fecha se guarda siempre completa; la precisión dice cuánto fiarse de ella:
 * - Exacta: día, mes y año.
 * - Mes: mes y año (la fecha se guarda con el día 1).
 * - Anio: solo el año (la fecha se guarda como el 1 de enero).
 * - Desconocida: no hay fecha.
 *
 * La usan la fecha de nacimiento del animal y la fecha de una baja (esta
 * última sin Desconocida: toda baja tiene una fecha, al menos aproximada).
 */
enum PrecisionFecha: string
{
    case Exacta = 'exacta';
    case Mes = 'mes';
    case Anio = 'anio';
    case Desconocida = 'desconocida';

    /**
     * Fecha tal como se guarda con esta precisión: con precisión de mes, el
     * día 1; con precisión de año, el 1 de enero. Con las demás, sin cambios.
     *
     * Solo toca fechas válidas en formato AAAA-MM-DD: cualquier otra cosa se
     * devuelve tal cual, para que la regla de formato de la validación dé su
     * error en lugar de esconderlo.
     */
    public function normalizar(mixed $fecha): mixed
    {
        if (! is_string($fecha) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $partes)) {
            return $fecha;
        }

        [, $anio, $mes, $dia] = $partes;
        if (! checkdate((int) $mes, (int) $dia, (int) $anio)) {
            return $fecha;
        }

        return match ($this) {
            self::Mes => "{$anio}-{$mes}-01",
            self::Anio => "{$anio}-01-01",
            default => $fecha,
        };
    }
}
