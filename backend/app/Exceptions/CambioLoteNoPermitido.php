<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Un cambio de lote o de estado de un lote que las reglas no permiten: mover
 * animales a un lote archivado, mover un animal de baja o archivar un lote
 * que aún tiene animales activos.
 *
 * Normalmente la validación de la petición ya lo detecta antes. El servicio
 * CambiosLote lo vuelve a comprobar con las filas bloqueadas, por si otra
 * persona ha cambiado algo justo entre la validación y el guardado.
 *
 * Se convierte en una respuesta 422 con el formato de un error de validación
 * (ver RespondeComoErrorDeValidacion).
 *
 * Se crea con los métodos estáticos (loteArchivado(), animalDeBaja()…), que
 * fijan el mensaje y el campo al que corresponde.
 */
class CambioLoteNoPermitido extends RuntimeException
{
    use RespondeComoErrorDeValidacion;

    /**
     * @param  string|null  $campo  campo de la petición al que corresponde el
     *                              error, o null si es un error general
     */
    private function __construct(string $mensaje, public readonly ?string $campo)
    {
        parent::__construct($mensaje);
    }

    public static function loteArchivado(): self
    {
        return new self('No se puede asignar un animal a un lote archivado.', 'lote_id');
    }

    public static function animalDeBaja(): self
    {
        return new self('Un animal de baja no se puede cambiar de lote.', 'animales');
    }

    public static function animalInexistente(): self
    {
        return new self('Algún animal elegido no existe en el censo.', 'animales');
    }

    public static function loteConAnimales(): self
    {
        return new self('No se puede archivar un lote con animales activos.', null);
    }
}
