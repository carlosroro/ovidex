<?php

namespace App\Http\Resources;

use App\Models\Foto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos de una foto que se envían al frontend.
 *
 * - No se envía la ruta del archivo en el disco: el frontend solo necesita
 *   las direcciones de la API para pedir la foto y la miniatura.
 * - Las direcciones son relativas ("/api/fotos/…"): el navegador las pide al
 *   mismo origen de la app, con su cookie de sesión.
 * - tomada_el va en UTC con formato ISO 8601; el frontend la muestra en la
 *   hora del móvil.
 * - autor solo aparece si el controlador ha cargado la relación "creador".
 *
 * @mixin Foto
 */
class FotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo->value,
            'tomada_el' => $this->tomada_el->toIso8601String(),
            'ancho' => $this->ancho,
            'alto' => $this->alto,
            'autor' => $this->whenLoaded('creador', fn () => $this->creador?->only('id', 'nombre')),
            'url' => route('fotos.show', $this->id, absolute: false),
            'url_miniatura' => route('fotos.miniatura', $this->id, absolute: false),
        ];
    }
}
