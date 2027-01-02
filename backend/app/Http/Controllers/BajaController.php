<?php

namespace App\Http\Controllers;

use App\Http\Requests\ActualizarBajaRequest;
use App\Http\Requests\GuardarBajaRequest;
use App\Http\Resources\AnimalResource;
use App\Models\Animal;
use App\Models\Baja;
use App\Servicios\Bajas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * API de bajas: dar de baja, corregir y anular. Las bajas no se borran ni se
 * consultan sueltas: se ven a través de su animal.
 *
 * Las tres acciones responden con el ANIMAL en formato de ficha (con su baja
 * vigente o sin ella), no con la baja: la pantalla que llama siempre acaba
 * mostrando la ficha y actualizando el censo en memoria, así que se ahorra
 * una petición.
 *
 * Todo el trabajo lo hace el servicio Bajas, que cambia la baja y el estado
 * del animal a la vez.
 */
class BajaController extends Controller
{
    /**
     * POST /api/bajas — da de baja un animal activo (201).
     */
    public function store(GuardarBajaRequest $request, Bajas $bajas): JsonResponse
    {
        $animal = Animal::findOrFail($request->validated('animal_id'));

        $bajas->darDeBaja($animal, Arr::except($request->validated(), 'animal_id'), $request->user());

        return (new AnimalResource($animal->refresh()->cargarParaFicha()))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH (o PUT) /api/bajas/{baja} — corrige una baja vigente. Solo cambian
     * los campos recibidos. Laravel busca la baja por el UUID de la dirección
     * y responde 404 si no existe.
     */
    public function update(ActualizarBajaRequest $request, Baja $baja, Bajas $bajas): AnimalResource
    {
        DB::transaction(function () use ($request, $baja, $bajas) {
            // Se valida con la baja ya bloqueada (ver EditaPorCampos).
            $bloqueada = $bajas->bloquearParaCorregir($baja);

            $bajas->corregir($bloqueada, $request->validarCon($bloqueada), $request->user());
        });

        return new AnimalResource($baja->animal->cargarParaFicha());
    }

    /**
     * POST /api/bajas/{baja}/anular — anula la baja y el animal vuelve a
     * estar activo. Anular una ya anulada no hace nada (200).
     */
    public function anular(Request $request, Baja $baja, Bajas $bajas): AnimalResource
    {
        $bajas->anular($baja, $request->user());

        return new AnimalResource($baja->animal->refresh()->cargarParaFicha());
    }
}
