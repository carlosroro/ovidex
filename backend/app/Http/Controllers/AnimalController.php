<?php

namespace App\Http\Controllers;

use App\Enums\EstadoAnimal;
use App\Http\Requests\ActualizarAnimalRequest;
use App\Http\Requests\GuardarAnimalRequest;
use App\Http\Resources\AnimalResource;
use App\Models\Animal;
use App\Models\Lote;
use App\Servicios\AlmacenFotos;
use App\Servicios\CambiosLote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API del censo: listar, ver, crear y editar animales. No se borran.
 *
 * La validación ya está hecha cuando se llega aquí: si los datos no son
 * válidos, el Form Request responde 422 y el método ni se ejecuta.
 */
class AnimalController extends Controller
{
    /**
     * GET /api/animales — el censo completo, activos y de baja, sin paginar.
     * El frontend busca y filtra sobre esta lista.
     */
    public function index(): AnonymousResourceCollection
    {
        return AnimalResource::collection(
            Animal::withExists(Animal::indicadoresFotos())->orderBy('codigo_oficial')->get()
        );
    }

    /**
     * GET /api/animales/{animal} — un animal con su madre, su padre y quién
     * lo creó y modificó. Laravel busca el animal por el UUID de la dirección
     * (route model binding) y responde 404 si no existe.
     */
    public function show(Animal $animal): AnimalResource
    {
        return new AnimalResource($this->conDetalle($animal));
    }

    /**
     * POST /api/animales — alta con el UUID enviado por el cliente.
     *
     * Si se indica un lote, el animal entra en él con el servicio
     * CambiosLote (que guarda el movimiento en el historial), dentro de la
     * misma transacción: si algo falla, no queda ni el animal ni el
     * movimiento.
     */
    public function store(GuardarAnimalRequest $request, CambiosLote $cambios): JsonResponse
    {
        $animal = DB::transaction(function () use ($request, $cambios) {
            // validated() solo trae los campos de las reglas: aunque el
            // cliente envíe "estado" o "creado_por", no llegan aquí. El lote
            // se quita: solo lo cambia el servicio.
            $animal = new Animal(Arr::except($request->validated(), 'lote_id'));

            // Esto no se acepta del cliente: se fija aquí.
            $animal->estado = EstadoAnimal::Activa;
            $animal->creado_por = $request->user()->id;
            $animal->modificado_por = $request->user()->id;
            $animal->save();

            $this->aplicarLote($request, $animal, $cambios);

            return $animal;
        });

        return (new AnimalResource($this->conDetalle($animal)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT /api/animales/{animal} — edición. El id y el estado no cambian.
     *
     * Si cambia el código oficial, su carpeta de fotos se renombra dentro de
     * la misma transacción: si no se puede renombrar, el servicio lanza
     * CarpetaFotosNoRenombrable, la transacción deshace la edición y la API
     * responde 409. Así nunca queda un animal apuntando a una carpeta que no
     * existe.
     *
     * Si cambia el lote, se aplica con el servicio CambiosLote en la misma
     * transacción.
     */
    public function update(
        ActualizarAnimalRequest $request,
        Animal $animal,
        AlmacenFotos $almacen,
        CambiosLote $cambios,
    ): AnimalResource {
        $carpetaAntes = $animal->carpetaFotos();

        DB::transaction(function () use ($request, $animal, $almacen, $cambios, $carpetaAntes) {
            $animal->fill(Arr::except($request->validated(), 'lote_id'));
            $animal->modificado_por = $request->user()->id;
            $animal->save();

            if ($animal->wasChanged('codigo_oficial')) {
                $almacen->renombrarCarpeta($carpetaAntes, $animal->carpetaFotos());
            }

            $this->aplicarLote($request, $animal, $cambios);
        });

        return new AnimalResource($this->conDetalle($animal));
    }

    /**
     * Si la petición trae el campo lote_id y es distinto del lote actual,
     * mueve el animal con el servicio (que guarda el movimiento con un
     * identificador de operación propio). Si el campo no viene, el animal
     * conserva su lote.
     */
    private function aplicarLote(FormRequest $request, Animal $animal, CambiosLote $cambios): void
    {
        if (! $request->has('lote_id')) {
            return;
        }

        $loteId = $request->validated('lote_id');

        if ($loteId === $animal->lote_id) {
            return;
        }

        $destino = $loteId === null ? null : Lote::findOrFail($loteId);
        $cambios->mover([$animal->id], $destino, $request->user(), (string) Str::uuid());

        // El servicio cambia la base de datos, no este objeto: se vuelve a
        // leer para que la respuesta lleve el lote nuevo.
        $animal->refresh();
    }

    /**
     * Carga lo que muestra la ficha: madre, padre, usuarios de auditoría,
     * indicadores de fotos y todas sus fotos (con su autor), de la más
     * reciente a la más antigua según cuándo se hicieron.
     */
    private function conDetalle(Animal $animal): Animal
    {
        return $animal
            ->load([
                'madre',
                'padre',
                'lote',
                'creador',
                'modificador',
                'fotos' => fn ($consulta) => $consulta->with('creador')
                    ->orderByDesc('tomada_el')
                    ->orderByDesc('created_at'),
            ])
            ->loadExists(Animal::indicadoresFotos());
    }
}
