<?php

namespace App\Http\Controllers;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Http\Requests\CambiarMaterialRequest;
use App\Http\Requests\GuardarMaterialRequest;
use App\Http\Resources\MaterialResource;
use App\Models\Material;
use App\Servicios\Materiales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * API del material. Las reglas están en el servicio Materiales; aquí solo se
 * recibe la petición (ya validada) y se da forma a la respuesta.
 */
class MaterialController extends Controller
{
    public function __construct(private readonly Materiales $materiales) {}

    /**
     * GET /api/materiales — todos, también los archivados, por nombre y sin
     * paginar. El frontend filtra sobre esta lista.
     */
    public function index(): AnonymousResourceCollection
    {
        return MaterialResource::collection(
            // with() trae todas las fotos principales de una vez, en lugar de
            // hacer una consulta por material. Como el nombre se puede
            // repetir, el id fija el orden entre los iguales.
            Material::with(Material::FOTO_PRINCIPAL)->orderBy('nombre')->orderBy('id')->get(),
        );
    }

    /**
     * GET /api/materiales/opciones — categorías y estados, en el orden en que
     * se muestran.
     */
    public function opciones(): JsonResponse
    {
        $lista = fn (array $casos) => array_map(
            fn (CategoriaMaterial|EstadoMaterial $caso) => ['valor' => $caso->value, 'texto' => $caso->texto()],
            $casos,
        );

        return response()->json(['data' => [
            'categorias' => $lista(CategoriaMaterial::cases()),
            'estados' => $lista(EstadoMaterial::cases()),
        ]]);
    }

    /**
     * GET /api/materiales/{material} — la ficha, con sus fotos e historial.
     */
    public function show(Material $material): MaterialResource
    {
        return new MaterialResource($material->cargarParaFicha());
    }

    /**
     * POST /api/materiales — alta. 201 si es nueva; 200 si ya estaba guardada
     * (un reenvío), con el material tal como está ahora.
     */
    public function store(GuardarMaterialRequest $request): JsonResponse
    {
        $resultado = $this->materiales->crear(
            $request->validated('id'),
            $request->validated('cambiado_el'),
            $request->validated('campos'),
            $request->user(),
        );

        return (new MaterialResource($resultado['material']->cargarParaFicha()))
            ->response()
            ->setStatusCode($resultado['nuevo'] ? 201 : 200);
    }

    /**
     * POST /api/materiales/{material}/cambios — editar, archivar, reactivar o
     * elegir la foto principal.
     *
     * Junto a la ficha va "sin_aplicar": los campos que no se han aplicado
     * porque ya había un cambio posterior.
     */
    public function cambiar(CambiarMaterialRequest $request, Material $material): MaterialResource
    {
        $resultado = $this->materiales->cambiar(
            $material,
            $request->validated('id'),
            $request->validated('cambiado_el'),
            $request->validated('campos'),
            $request->user(),
        );

        return (new MaterialResource($resultado['material']->cargarParaFicha()))
            ->additional(['sin_aplicar' => $resultado['sin_aplicar']]);
    }
}
