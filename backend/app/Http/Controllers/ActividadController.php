<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultarActividadRequest;
use App\Http\Resources\ActividadResource;
use App\Servicios\ConsultaActividad\ConsultaActividad;
use Illuminate\Http\JsonResponse;

/**
 * API de la actividad. Solo se lee: las entradas las deja cada operación.
 */
class ActividadController extends Controller
{
    /**
     * GET /api/actividad?cantidad=&cursor= — lo que se ha hecho, de lo más
     * reciente a lo más antiguo.
     *
     * "siguiente" es el cursor con el que pedir la página siguiente, o null si
     * ya no hay más.
     */
    public function __invoke(ConsultarActividadRequest $request, ConsultaActividad $consulta): JsonResponse
    {
        $pagina = $consulta->pagina($request->cantidad(), $request->cursor());

        return response()->json([
            'data' => ActividadResource::collection($pagina->items()),
            'siguiente' => $pagina->nextCursor()?->encode(),
        ]);
    }
}
