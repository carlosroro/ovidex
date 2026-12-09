<?php

namespace App\Servicios\CargaCenso;

use App\Enums\CausaMuerte;
use App\Enums\MotivoBaja;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Enums\TipoElectronico;
use Illuminate\Support\Str;

/**
 * Convierte el texto de las celdas en los valores que entiende el censo:
 * "HEMBRA" → hembra, "03/2021" → 2021-03-01 con precisión de mes…
 *
 * No consulta la base de datos ni comprueba las reglas del animal (eso lo
 * hacen ReglasAnimal y ReglasBaja después): solo traduce. Si un texto no se
 * entiende, lanza ValorNoValido con un mensaje que dice cómo escribirlo.
 */
final class Interprete
{
    private const MENSAJE_FECHA = 'Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.';

    /**
     * Texto de una celda, sin espacios al principio ni al final. Las celdas
     * vacías (o solo con espacios) son null: "no se indica".
     */
    public static function texto(mixed $valor): ?string
    {
        if ($valor === null || is_array($valor)) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    public static function tipoElectronico(?string $texto): ?string
    {
        return self::deLista($texto, [
            'bolo' => TipoElectronico::Bolo,
            'crotal electronico' => TipoElectronico::CrotalElectronico,
            'ninguno' => TipoElectronico::Ninguno,
        ], 'Escribe Bolo, Crotal electrónico o Ninguno.');
    }

    public static function sexo(?string $texto): ?string
    {
        return self::deLista($texto, [
            'hembra' => Sexo::Hembra,
            'macho' => Sexo::Macho,
        ], 'Escribe Hembra o Macho.');
    }

    /**
     * Vacío equivale a "No": casi ningún animal es reproductor.
     */
    public static function reproductor(?string $texto): bool
    {
        if ($texto === null) {
            return false;
        }

        return match (self::comparable($texto)) {
            'si' => true,
            'no' => false,
            default => throw new ValorNoValido('Escribe Sí o No.'),
        };
    }

    public static function origen(?string $texto): ?string
    {
        return self::deLista($texto, [
            'nacida' => Origen::Nacida,
            // Como se ve en el formulario de alta.
            'nacida en la explotacion' => Origen::Nacida,
            'comprada' => Origen::Comprada,
        ], 'Escribe Nacida o Comprada.');
    }

    public static function motivoBaja(?string $texto): ?string
    {
        return self::deLista($texto, [
            'venta' => MotivoBaja::Venta,
            'muerte' => MotivoBaja::Muerte,
            'sacrificio' => MotivoBaja::Sacrificio,
        ], 'Escribe Venta, Muerte o Sacrificio.');
    }

    public static function causaMuerte(?string $texto): ?string
    {
        return self::deLista($texto, [
            'enfermedad' => CausaMuerte::Enfermedad,
            'parto' => CausaMuerte::Parto,
            'accidente' => CausaMuerte::Accidente,
            'ataque de animales' => CausaMuerte::AtaqueAnimales,
            'ataque animales' => CausaMuerte::AtaqueAnimales,
            'vejez' => CausaMuerte::Vejez,
            'desconocida' => CausaMuerte::Desconocida,
            'otra' => CausaMuerte::Otra,
        ], 'Escribe Enfermedad, Parto, Accidente, Ataque de animales, Vejez, Desconocida u Otra.');
    }

    /**
     * Fecha con su precisión, deducida de cómo está escrita:
     * - "14/03/2021" o "2021-03-14" (celda de fecha de Excel) → exacta.
     * - "03/2021" o "3/2021" → de mes, guardada como el día 1.
     * - "2021" → de año, guardada como el 1 de enero.
     * Vacía → null (qué significa lo decide cada columna).
     *
     * @return array{0: string, 1: PrecisionFecha}|null [AAAA-MM-DD, precisión]
     */
    public static function fecha(?string $texto): ?array
    {
        if ($texto === null) {
            return null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $texto, $p)) {
            return [self::dia((int) $p[3], (int) $p[2], (int) $p[1]), PrecisionFecha::Exacta];
        }

        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $texto, $p)) {
            return [self::dia((int) $p[1], (int) $p[2], (int) $p[3]), PrecisionFecha::Exacta];
        }

        if (preg_match('#^(\d{1,2})/(\d{4})$#', $texto, $p)) {
            return [self::dia((int) $p[2], (int) $p[1], 1), PrecisionFecha::Mes];
        }

        if (preg_match('#^\d{4}$#', $texto)) {
            return [self::dia((int) $texto, 1, 1), PrecisionFecha::Anio];
        }

        throw new ValorNoValido(self::MENSAJE_FECHA);
    }

    /**
     * Día en formato AAAA-MM-DD, comprobando que existe (no vale el 31 de
     * febrero) y que el año es razonable (una errata como "0221" no lo es).
     */
    private static function dia(int $anio, int $mes, int $dia): string
    {
        if ($anio < 1900 || ! checkdate($mes, $dia, $anio)) {
            throw new ValorNoValido(self::MENSAJE_FECHA);
        }

        return sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
    }

    /**
     * Valor de una lista cerrada, comparando sin mayúsculas ni tildes.
     * También se acepta el valor interno ("crotal_electronico").
     *
     * @param  array<string, \BackedEnum>  $opciones  texto comparable → valor
     */
    private static function deLista(?string $texto, array $opciones, string $mensaje): ?string
    {
        if ($texto === null) {
            return null;
        }

        $opcion = $opciones[self::comparable($texto)] ?? null;
        if ($opcion === null) {
            throw new ValorNoValido($mensaje);
        }

        return (string) $opcion->value;
    }

    /**
     * Texto para comparar: minúsculas, sin tildes, "_" como espacio y sin
     * espacios sobrantes. "Crotal Electrónico" → "crotal electronico".
     */
    private static function comparable(string $texto): string
    {
        return Str::of($texto)->ascii()->lower()->replace('_', ' ')->squish()->toString();
    }
}
