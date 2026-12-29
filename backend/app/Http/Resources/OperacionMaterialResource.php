<?php

namespace App\Http\Resources;

use App\Models\CambioMaterial;
use App\Models\OperacionMaterial;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una entrada del historial de un material.
 *
 * - cambiado_el es la hora del móvil y recibido_el, cuándo llegó al servidor.
 * - ordenado_el es la que decide qué cambio vale. Solo es distinta de
 *   cambiado_el si hora_adelantada es true.
 * - cambios lleva todos los campos enviados, también los que no se aplicaron
 *   y los que no cambiaron de valor. Vacío en las fotos.
 *
 * @mixin OperacionMaterial
 */
class OperacionMaterialResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo->value,
            'foto_id' => $this->foto_id,
            'cambiado_el' => $this->cambiado_el->toIso8601String(),
            'ordenado_el' => $this->ordenado_el->toIso8601String(),
            'hora_adelantada' => $this->tieneHoraAdelantada(),
            'recibido_el' => $this->created_at->toIso8601String(),
            'autor' => $this->creador?->only('id', 'nombre'),
            'cambios' => $this->cambios->map(fn (CambioMaterial $cambio) => $cambio->only(
                'campo', 'valor_anterior', 'valor_nuevo', 'aplicado',
            )),
        ];
    }
}
