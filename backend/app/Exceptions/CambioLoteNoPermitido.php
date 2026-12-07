<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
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
 * Laravel llama a render() cuando esta excepción llega sin capturar hasta el
 * final de la petición: la API responde 422 con el mismo formato que un error
 * de validación ({ message, errors: { campo: [mensaje] } }), para que el
 * frontend lo muestre igual.
 *
 * Se crea con los métodos estáticos (loteArchivado(), animalDeBaja()…), que
 * fijan el mensaje y el campo al que corresponde.
 */
class CambioLoteNoPermitido extends RuntimeException
{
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
