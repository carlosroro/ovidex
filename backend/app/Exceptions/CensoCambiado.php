<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * Mientras se guardaba una carga del censo, otra operación cambió el censo de
 * una forma que la carga no podía tener en cuenta: otra carga a la vez guardó
 * el mismo crotal antes, o se renombró un lote del archivo. La carga entera
 * se deshace y la API responde 409 ("conflicto"): hay que volver a comprobar
 * el archivo, y la nueva vista previa ya mostrará lo que ha cambiado.
 */
class CensoCambiado extends RuntimeException
{
    public function __construct(?Throwable $causa = null)
    {
        parent::__construct('El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.', previous: $causa);
    }

    /**
     * Es una situación prevista, no un fallo: no se escribe en el log.
     */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 409);
    }
}
