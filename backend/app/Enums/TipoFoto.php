<?php

namespace App\Enums;

/**
 * Tipo de una foto dentro de su ficha.
 *
 * - Cara y Costado: fotos de identificación. Cada ficha tiene como mucho una
 *   de cada; al subir otra, la anterior pasa a la galería.
 * - Galeria: el resto de fotos (heridas, evolución, partos…).
 */
enum TipoFoto: string
{
    case Cara = 'cara';
    case Costado = 'costado';
    case Galeria = 'galeria';

    /**
     * ¿Es una foto de identificación (cara o costado)?
     */
    public function esIdentificacion(): bool
    {
        return $this !== self::Galeria;
    }
}
