<?php

namespace App\Enums;

/**
 * Qué se hizo en una operación del historial de un material.
 *
 * Archivar, reactivar y elegir la foto principal son ediciones: cambian un
 * campo del material, como la cantidad o la ubicación.
 */
enum TipoOperacionMaterial: string
{
    case Alta = 'alta';
    case Edicion = 'edicion';
    case FotoAnadida = 'foto_anadida';
    case FotoBorrada = 'foto_borrada';
}
