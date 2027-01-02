<?php

namespace App\Http\Resources;

use App\Models\Actividad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una entrada de la actividad, ya completada por ConsultaActividad. Lleva
 * datos y no frases: los textos los pone el frontend.
 *
 * - ordenada_el es la hora que se muestra. Solo es distinta de hecha_el (la
 *   del móvil) si hora_adelantada es true.
 * - ficha es null si no es de una sola. Su nombre es el crotal en un animal.
 *
 * @mixin Actividad
 */
class ActividadResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo->value,
            'operacion_id' => $this->operacion_id,
            'hecha_el' => $this->hecha_el->toIso8601String(),
            'ordenada_el' => $this->ordenada_el->toIso8601String(),
            'hora_adelantada' => $this->hecha_el->greaterThan($this->ordenada_el),
            'recibida_el' => $this->created_at->toIso8601String(),
            'autor' => $this->creador?->only('id', 'nombre'),
            'ficha' => $this->ficha_type === null ? null : [
                'tipo' => $this->ficha_type,
                'id' => $this->ficha_id,
                'nombre' => $this->nombreFicha,
            ],
            // Como objeto: un array de PHP vacío sería [] en JSON, y no {}
            'datos' => (object) $this->detalle,
            'marca' => $this->marca?->value,
        ];
    }
}
