<?php

namespace App\Http\Controllers;

use App\Http\Requests\MoverAnimalesRequest;
use App\Http\Resources\AnimalResource;
use App\Models\Animal;
use App\Models\Lote;
use App\Servicios\CambiosLote;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * POST /api/movimientos-lote — mueve uno o varios animales a un lote, o los
 * saca de su lote, en una sola operación que se aplica entera o no se aplica.
 *
 * Es un controlador "invocable" (una sola acción, en __invoke): la ruta lo
 * nombra sin indicar método.
 */
class MovimientoLoteController extends Controller
{
    /**
     * Responde con todos los animales indicados, ya actualizados y con el
     * mismo formato que el listado del censo, para que el frontend los
     * sustituya en su lista sin descargarla entera. "movidos" dice cuántos
     * han cambiado de lote de verdad (los que ya estaban en el destino no
     * cuentan).
     */
    public function __invoke(MoverAnimalesRequest $request, CambiosLote $cambios): AnonymousResourceCollection
    {
        $datos = $request->validated();
        $destino = $datos['lote_id'] === null ? null : Lote::findOrFail($datos['lote_id']);

        $movidos = $cambios->mover($datos['animales'], $destino, $request->user(), $datos['operacion_id']);

        $animales = Animal::withExists(Animal::indicadoresFotos())
            ->whereKey($datos['animales'])
            ->orderBy('codigo_oficial')
            ->get();

        return AnimalResource::collection($animales)->additional(['movidos' => $movidos]);
    }
}
