<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una operación con bajas que las reglas no permiten: dar de baja un animal
 * que ya está de baja (o que no existe) o corregir una baja anulada.
 *
 * Normalmente la validación de la petición ya lo detecta antes. El servicio
 * Bajas lo vuelve a comprobar con las filas bloqueadas, por si otra persona
 * ha cambiado algo justo entre la validación y el guardado (por ejemplo, dos
 * personas dando de baja el mismo animal a la vez).
 *
 * Se convierte en una respuesta 422 con el formato de un error de validación
 * (ver RespondeComoErrorDeValidacion).
 */
class BajaNoPermitida extends RuntimeException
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

    public static function animalYaDeBaja(): self
    {
        return new self('Este animal ya está de baja.', 'animal_id');
    }

    public static function animalInexistente(): self
    {
        return new self('El animal elegido no existe en el censo.', 'animal_id');
    }

    public static function bajaAnulada(): self
    {
        return new self('Esta baja está anulada y no se puede corregir.', null);
    }
}
