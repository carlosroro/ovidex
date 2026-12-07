<?php

namespace App\Http\Requests;

use App\Models\Animal;
use App\Models\Baja;

/**
 * Corregir una baja (PUT /api/bajas/{baja}).
 *
 * - El identificador y el animal son los de la baja guardada: si llegan otros
 *   en el cuerpo, se ignoran (no están en las reglas, así que no forman parte
 *   de validated()).
 * - Que la baja no esté anulada lo comprueba el servicio Bajas con la fila
 *   bloqueada.
 */
class ActualizarBajaRequest extends DatosBajaRequest
{
    /**
     * Baja que se corrige. Laravel la busca a partir de {baja} en la
     * dirección (route model binding).
     */
    private function baja(): Baja
    {
        return $this->route('baja');
    }

    protected function animal(): ?Animal
    {
        return $this->baja()->animal;
    }
}
