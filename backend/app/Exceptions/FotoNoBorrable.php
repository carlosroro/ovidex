<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Se intenta borrar una foto de cara o de costado. Esas fotos no se borran:
 * solo se sustituyen (y la anterior pasa a la galería).
 *
 * Laravel llama a render() cuando esta excepción llega sin capturar hasta el
 * final de la petición, así que la API responde 422 con el mensaje sin que el
 * controlador tenga que hacer nada.
 */
class FotoNoBorrable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Las fotos de cara y costado no se borran; solo se sustituyen.');
    }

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
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
