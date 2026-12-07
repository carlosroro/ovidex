<?php

namespace App\Http\Resources;

use App\Models\Baja;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos de una baja que se envían al frontend, siempre dentro del animal
 * (campo "baja" de AnimalResource).
 *
 * - creado_por solo aparece si se ha cargado el creador (en la ficha sí, en
 *   el listado no).
 * - Los nombres de los campos son los mismos que acepta la API al dar de baja
 *   y corregir, para que el formulario pueda reutilizarlos tal cual.
 *
 * @mixin Baja
 */
class BajaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'motivo' => $this->motivo->value,
            'fecha' => $this->fecha->toDateString(),
            'precision_fecha' => $this->precision_fecha->value,
            'causa' => $this->causa?->value,
            'detalle' => $this->detalle,
            'creado_por' => $this->whenLoaded('creador', fn () => $this->creador?->only('id', 'nombre')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
