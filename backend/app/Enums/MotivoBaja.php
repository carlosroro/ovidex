<?php

namespace App\Enums;

/**
 * Por qué un animal deja el rebaño. En las muertes se indica además la causa
 * (CausaMuerte).
 */
enum MotivoBaja: string
{
    case Venta = 'venta';
    case Muerte = 'muerte';
    case Sacrificio = 'sacrificio';
}
