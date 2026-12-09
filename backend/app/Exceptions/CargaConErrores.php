<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Al confirmar una carga del censo, alguna fila tiene errores: o el usuario
 * confirmó sin corregirlos, o el censo cambió entre la vista previa y la
 * confirmación (por ejemplo, se archivó un lote). No se guarda nada.
 *
 * La API responde 422 con el mismo formato que la vista previa (resumen y
 * resultado de cada fila), para que la pantalla vuelva a mostrarla con los
 * errores nuevos.
 */
class CargaConErrores extends RuntimeException
{
    /**
     * @param  array{resumen: array<string, int>, filas: array<int, array<string, mixed>>}  $resultado
     */
    public function __construct(public readonly array $resultado)
    {
        parent::__construct('Hay filas con errores. Corrige el archivo y vuelve a subirlo.');
    }

    /**
     * Es un error de uso, no un fallo: no se escribe en el log.
     */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), ...$this->resultado], 422);
    }
}
