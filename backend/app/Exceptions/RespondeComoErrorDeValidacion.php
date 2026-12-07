<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * Para las excepciones de "regla de negocio no cumplida" que lanzan los
 * servicios (CambioLoteNoPermitido, BajaNoPermitida).
 *
 * Laravel llama a render() cuando una de estas excepciones llega sin
 * capturar hasta el final de la petición: la API responde 422 con el mismo
 * formato que un error de validación ({ message, errors: { campo: [mensaje] } }),
 * para que el frontend lo muestre igual. Si el error no corresponde a ningún
 * campo ($campo null), solo lleva "message".
 *
 * La clase que lo usa tiene que tener una propiedad pública $campo.
 */
trait RespondeComoErrorDeValidacion
{
    /**
     * Es un error de uso, no un fallo: true le dice a Laravel que ya está
     * "registrada" y no la escribe en el log.
     */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        $cuerpo = ['message' => $this->getMessage()];

        if ($this->campo !== null) {
            $cuerpo['errors'] = [$this->campo => [$this->getMessage()]];
        }

        return response()->json($cuerpo, 422);
    }
}
