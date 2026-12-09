<?php

namespace App\Http\Controllers;

use App\Http\Requests\CargaCensoRequest;
use App\Servicios\CargaCenso\CargaCenso;
use Illuminate\Http\JsonResponse;

/**
 * Carga inicial del censo desde una hoja de cálculo.
 *
 * El navegador lee el archivo y envía solo el texto de las celdas; aquí no
 * llega ningún archivo. Todo el trabajo lo hace el servicio CargaCenso: el
 * controlador solo recibe la petición ya comprobada y elige el código de la
 * respuesta.
 */
class CargaCensoController extends Controller
{
    /**
     * POST /api/carga-censo/validar — vista previa: el resultado de cada fila
     * (nueva, ya existe o con errores) sin guardar nada. Siempre 200, aunque
     * haya filas con errores: los errores son la respuesta que se pide.
     */
    public function validar(CargaCensoRequest $request, CargaCenso $carga): JsonResponse
    {
        return response()->json($carga->validar($request->validated('filas')));
    }

    /**
     * POST /api/carga-censo/importar — guarda los animales nuevos, todo o
     * nada.
     *
     * - 201 con el resumen si se ha creado algún animal.
     * - 200 con el mismo resumen si todas las filas ya estaban en el censo
     *   (por ejemplo, el mismo archivo cargado dos veces): no se crea nada.
     * - 422 con el resultado de cada fila si alguna tiene errores
     *   (CargaConErrores) y 409 si el censo cambió mientras se guardaba
     *   (CensoCambiado): esas excepciones generan su propia respuesta.
     */
    public function importar(CargaCensoRequest $request, CargaCenso $carga): JsonResponse
    {
        $resumen = $carga->importar($request->validated('filas'), $request->user());

        return response()->json($resumen, $resumen['creados'] > 0 ? 201 : 200);
    }
}
