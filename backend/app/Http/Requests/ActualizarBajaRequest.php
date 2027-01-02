<?php

namespace App\Http\Requests;

use App\Enums\MotivoBaja;
use App\Models\Animal;

/**
 * Corregir una baja (PATCH o PUT /api/bajas/{baja}): solo los campos
 * recibidos (ver EditaPorCampos).
 *
 * - El identificador y el animal son los de la baja guardada: si llegan otros
 *   en el cuerpo, se ignoran (no están en las reglas, así que no forman parte
 *   de validated()).
 * - Que la baja no esté anulada lo comprueba el servicio Bajas, antes de
 *   validar los datos.
 */
class ActualizarBajaRequest extends DatosBajaRequest
{
    use EditaPorCampos;

    protected function animal(): ?Animal
    {
        return $this->bloqueada->animal;
    }

    /**
     * Solo una muerte tiene causa: al recibir otro motivo, se vacía aunque no
     * llegue.
     */
    protected function prepareForValidation(): void
    {
        $yaNoEsMuerte = $this->has('motivo') && $this->input('motivo') !== MotivoBaja::Muerte->value;

        $this->completarConLoGuardado(
            ['motivo', 'fecha', 'precision_fecha', 'causa', 'detalle'],
            juntos: [['fecha', 'precision_fecha']],
            vaciar: $yaNoEsMuerte ? ['causa'] : [],
        );

        parent::prepareForValidation();
    }
}
