<?php

namespace App\Http\Resources;

use App\Models\Lote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos de un lote que se envían al frontend.
 *
 * - Se responde dentro de "data", como los animales.
 * - Los nombres de los campos son los mismos que acepta la API al crear y
 *   editar, para que el formulario los reutilice tal cual.
 * - creado_por y modificado_por solo aparecen si el controlador ha cargado
 *   los usuarios (whenLoaded): al ver un lote sí, en la lista no.
 * - No incluye cuántos animales tiene: el frontend tiene el censo completo y
 *   lo calcula al momento.
 *
 * @mixin Lote
 */
class LoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'notas' => $this->notas,
            'cuenta_corderos' => $this->cuenta_corderos,
            'estado' => $this->estado->value,
            'creado_por' => $this->whenLoaded('creador', fn () => $this->creador?->only('id', 'nombre')),
            'modificado_por' => $this->whenLoaded('modificador', fn () => $this->modificador?->only('id', 'nombre')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
