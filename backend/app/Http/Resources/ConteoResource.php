<?php

namespace App\Http\Resources;

use App\Models\Conteo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Conteo de un lote que se envía al frontend.
 *
 * - De los adultos va lo contado y lo que esperaba el censo entonces; la
 *   diferencia la calcula el frontend.
 * - De los corderos solo va lo contado (null: no se contaron). No hay nada
 *   con qué compararlos hasta la fase de reproducción.
 * - contado_el es la hora del móvil y ordenado_el la que decide cuál vale.
 *   Solo son distintas si hora_adelantada es true.
 *
 * @mixin Conteo
 */
class ConteoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lote' => $this->lote->only('id', 'nombre'),
            'fecha' => $this->fecha->toDateString(),
            'contado_el' => $this->contado_el->toIso8601String(),
            'ordenado_el' => $this->ordenado_el->toIso8601String(),
            'hora_adelantada' => $this->tieneHoraAdelantada(),
            'adultos' => $this->adultos,
            'adultos_esperados' => $this->adultos_esperados,
            'corderos' => $this->corderos,
            'lotes_previstos' => $this->lotes_previstos,
            'vigente' => $this->vigente,
            'sustituidos' => $this->sustituidos,
            'creado_por' => $this->creador?->only('id', 'nombre'),
        ];
    }
}
