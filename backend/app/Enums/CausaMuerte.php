<?php

namespace App\Enums;

/**
 * Causa de una baja por muerte. Es una lista fija para poder agrupar las
 * muertes en estadísticas; lo que no encaje va en "otra", con su detalle.
 */
enum CausaMuerte: string
{
    case Enfermedad = 'enfermedad';
    case Parto = 'parto';
    case Accidente = 'accidente';
    case AtaqueAnimales = 'ataque_animales';
    case Vejez = 'vejez';
    case Desconocida = 'desconocida';
    case Otra = 'otra';
}
