<?php

namespace App\Enums;

/**
 * Cómo está conservado un material. No dice si está archivado: eso va en su
 * propia columna, porque algo "Para reparar" puede estar archivado o no.
 *
 * El orden de los casos es el orden en que se muestran.
 */
enum EstadoMaterial: string
{
    case Nuevo = 'nuevo';
    case Bueno = 'bueno';
    case Regular = 'regular';
    case ParaReparar = 'para_reparar';

    /**
     * Nombre que ve el usuario.
     */
    public function texto(): string
    {
        return match ($this) {
            self::Nuevo => 'Nuevo',
            self::Bueno => 'Bueno',
            self::Regular => 'Regular',
            self::ParaReparar => 'Para reparar',
        };
    }
}
