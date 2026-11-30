<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * No se ha podido renombrar la carpeta de fotos de una ficha (por ejemplo,
 * porque ya existe una carpeta con el nombre nuevo o porque Windows tiene un
 * archivo abierto). La API responde 409 ("conflicto") y la edición que lo
 * provocó se deshace.
 */
class CarpetaFotosNoRenombrable extends RuntimeException
{
    public function __construct(string $motivo, ?Throwable $causa = null)
    {
        // El motivo técnico queda en el mensaje para el log; al usuario se le
        // muestra un texto fijo en render().
        parent::__construct($motivo, previous: $causa);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'No se puede renombrar la carpeta de fotos de este animal.',
        ], 409);
    }
}
