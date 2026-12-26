<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConsultarConteosRequest;
use App\Http\Requests\GuardarConteosRequest;
use App\Http\Resources\ConteoResource;
use App\Servicios\Conteos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * API del conteo diario. Las reglas están en el servicio Conteos; aquí solo
 * se recibe la petición y se da forma a la respuesta.
 */
class ConteoController extends Controller
{
    // Laravel crea el servicio y lo pasa aquí solo.
    public function __construct(private readonly Conteos $conteos) {}

    /**
     * POST /api/conteos — guarda uno o varios conteos (todos o ninguno).
     *
     * Responde con el que vale en cada lote y día, que puede ser el de otra
     * persona. 201 si se ha guardado alguno; 200 si ya estaban todos (un
     * reenvío).
     */
    public function store(GuardarConteosRequest $request): JsonResponse
    {
        $resultado = $this->conteos->guardar($request->validated('conteos'), $request->user());

        return ConteoResource::collection($resultado['vigentes'])
            ->response()
            ->setStatusCode($resultado['nuevos'] > 0 ? 201 : 200);
    }

    /**
     * GET /api/conteos?desde=&hasta= — los que valen en un periodo.
     */
    public function index(ConsultarConteosRequest $request): AnonymousResourceCollection
    {
        return ConteoResource::collection($this->conteos->delPeriodo(
            $request->validated('desde'),
            $request->validated('hasta'),
        ));
    }

    /**
     * GET /api/conteos/{fecha} — todos los de un día, también los
     * sustituidos. Un día sin conteos es una lista vacía, no un error.
     */
    public function show(string $fecha): AnonymousResourceCollection
    {
        // La ruta ya comprueba el formato; falta que el día exista (no el 31
        // de febrero).
        [$anio, $mes, $dia] = array_map(intval(...), explode('-', $fecha));
        abort_unless(checkdate($mes, $dia, $anio), 404);

        return ConteoResource::collection($this->conteos->delDia($fecha));
    }
}
