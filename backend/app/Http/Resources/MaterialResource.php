<?php

namespace App\Http\Resources;

use App\Models\Material;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos de un material que se envían al frontend.
 *
 * - Los nombres y formatos de los campos son los mismos que acepta la API en
 *   "campos", para que el formulario pueda reutilizarlos tal cual.
 * - precio_unitario va como TEXTO ("33.333333"): un número de JSON se leería
 *   en coma flotante. El valor total no se envía: lo calcula el frontend, en
 *   un solo sitio.
 * - foto_principal_id es la elegida a mano (o null); foto_principal, la que
 *   hay que mostrar: la elegida o, si no hay, la más reciente.
 * - creado_por, modificado_por, fotos e historial solo aparecen en la ficha
 *   (whenLoaded: si el controlador los ha cargado).
 *
 * @mixin Material
 */
class MaterialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $principal = $this->fotoElegida ?? $this->fotoMasReciente;

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'categoria' => $this->categoria->value,
            'cantidad' => $this->cantidad,
            'ubicacion' => $this->ubicacion,
            'estado' => $this->estado->value,
            'fecha_compra' => $this->fecha_compra === null ? null : [
                'fecha' => $this->fecha_compra->toDateString(),
                'precision' => $this->precision_compra->value,
            ],
            'precio_unitario' => $this->precio_unitario,
            'notas' => $this->notas,
            'archivado' => $this->archivado,
            'foto_principal_id' => $this->foto_principal_id,
            'foto_principal' => $principal === null ? null : new FotoResource($principal),
            // El siguiente cambio tiene que llevar una hora posterior a esta.
            'ultimo_cambio_el' => $this->ultimo_cambio_el->toIso8601String(),
            'creado_por' => $this->whenLoaded('creador', fn () => $this->creador?->only('id', 'nombre')),
            'modificado_por' => $this->whenLoaded('modificador', fn () => $this->modificador?->only('id', 'nombre')),
            'fotos' => FotoResource::collection($this->whenLoaded('fotos')),
            'historial' => $this->whenLoaded('operaciones', fn () => OperacionMaterialResource::collection($this->historial())),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
