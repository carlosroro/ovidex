<?php

namespace App\Utilidades;

/**
 * Ayudantes para los textos cortos que escribe el usuario.
 */
final class Texto
{
    /**
     * Quita los espacios sobrantes: "  Lote   A " → "Lote A". \s cubre
     * espacios, tabuladores y saltos de línea, y \x{00A0} el "espacio duro"
     * que a veces llega al pegar.
     */
    public static function sinEspaciosSobrantes(string $texto): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $texto));
    }
}
