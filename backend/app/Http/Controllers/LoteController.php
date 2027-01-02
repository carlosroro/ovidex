<?php

namespace App\Http\Controllers;

use App\Enums\EstadoLote;
use App\Enums\TipoActividad;
use App\Http\Requests\ActualizarLoteRequest;
use App\Http\Requests\GuardarLoteRequest;
use App\Http\Resources\LoteResource;
use App\Models\Lote;
use App\Servicios\CambiosLote;
use App\Servicios\RegistroActividad;
use App\Utilidades\Cambios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * API de lotes: listar, ver, crear, editar, archivar y reactivar. No se
 * borran.
 *
 * La validación ya está hecha cuando se llega aquí (Form Requests). Los
 * cambios de estado los hace el servicio CambiosLote, que bloquea el lote
 * para que no choquen con un movimiento de animales a la vez, y que deja su
 * entrada en la actividad. Las de crear y editar se dejan aquí.
 */
class LoteController extends Controller
{
    /**
     * GET /api/lotes — todos los lotes (activos y archivados), por nombre,
     * sin paginar. El frontend filtra sobre esta lista.
     */
    public function index(): AnonymousResourceCollection
    {
        return LoteResource::collection(Lote::orderBy('nombre')->get());
    }

    /**
     * GET /api/lotes/{lote} — un lote con quién lo creó y lo modificó.
     * Laravel busca el lote por el UUID de la dirección y responde 404 si no
     * existe.
     */
    public function show(Lote $lote): LoteResource
    {
        return new LoteResource($this->conDetalle($lote));
    }

    /**
     * POST /api/lotes — alta con el UUID enviado por el cliente. Siempre
     * queda activo.
     */
    public function store(GuardarLoteRequest $request, RegistroActividad $registro): JsonResponse
    {
        // validated() solo trae los campos de las reglas: aunque el cliente
        // envíe "estado" o "creado_por", no llegan aquí.
        $lote = new Lote($request->validated());

        $lote->estado = EstadoLote::Activo;
        $lote->creado_por = $request->user()->id;
        $lote->modificado_por = $request->user()->id;

        // El lote y su entrada en la actividad: los dos o ninguno.
        DB::transaction(function () use ($request, $registro, $lote) {
            $lote->save();
            $registro->registrar(TipoActividad::LoteAlta, $request->user(), $lote, operacionId: $lote->id);
        });

        return (new LoteResource($this->conDetalle($lote)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH (o PUT) /api/lotes/{lote} — nombre, notas y si se cuentan
     * corderos. Solo cambian los campos recibidos; el id y el estado, nunca.
     */
    public function update(ActualizarLoteRequest $request, Lote $lote, RegistroActividad $registro): LoteResource
    {
        $lote = DB::transaction(function () use ($request, $lote, $registro) {
            // Lo primero, bloquear y leer de nuevo: los campos que no llegan
            // se quedan como estén ahora, no como estaban al empezar.
            $lote = Lote::whereKey($lote->id)->lockForUpdate()->firstOrFail();
            $antes = clone $lote;
            $lote->fill($request->validarCon($lote));

            if ($lote->isDirty()) {
                $lote->modificado_por = $request->user()->id;
                $lote->save();

                $registro->registrar(
                    TipoActividad::LoteEdicion,
                    $request->user(),
                    $lote,
                    ['cambios' => Cambios::entre($antes, $lote)],
                );
            }

            return $lote;
        });

        return new LoteResource($this->conDetalle($lote));
    }

    /**
     * POST /api/lotes/{lote}/archivar — si tiene animales activos, el
     * servicio lanza CambioLoteNoPermitido y la API responde 422.
     */
    public function archivar(Request $request, Lote $lote, CambiosLote $cambios): LoteResource
    {
        $lote = $cambios->archivar($lote, $request->user());

        return new LoteResource($this->conDetalle($lote));
    }

    /**
     * POST /api/lotes/{lote}/reactivar
     */
    public function reactivar(Request $request, Lote $lote, CambiosLote $cambios): LoteResource
    {
        $lote = $cambios->reactivar($lote, $request->user());

        return new LoteResource($this->conDetalle($lote));
    }

    /**
     * Carga los usuarios de auditoría, que se muestran al ver un lote.
     */
    private function conDetalle(Lote $lote): Lote
    {
        return $lote->load(['creador', 'modificador']);
    }
}
