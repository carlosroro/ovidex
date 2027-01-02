<?php

namespace App\Enums;

/**
 * Qué ha pasado después con lo que cuenta una entrada de la actividad. No se
 * guarda: se calcula al leer, con lo que hay ahora en cada módulo.
 */
enum MarcaActividad: string
{
    case Anulada = 'anulada';
    case Corregida = 'corregida';
    case CorregidaEnParte = 'corregida_en_parte';
    case NoAplicada = 'no_aplicada';
    case NoAplicadaEnParte = 'no_aplicada_en_parte';
    case Borradas = 'borradas';
    case BorradasEnParte = 'borradas_en_parte';

    /**
     * Según a cuántos de sus elementos les ha pasado: a ninguno, a algunos o a
     * todos.
     */
    public static function segun(int $afectados, int $total, self $todos, self $algunos): ?self
    {
        return match (true) {
            $afectados === 0 => null,
            $afectados === $total => $todos,
            default => $algunos,
        };
    }
}
