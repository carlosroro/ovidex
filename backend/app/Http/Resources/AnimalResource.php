<?php

namespace App\Http\Resources;

use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Datos de un animal que se envían al frontend.
 *
 * - Se responde dentro de "data": { data: {…} } para un animal y
 *   { data: [ … ] } para la lista.
 * - Los nombres de los campos son los mismos que acepta la API al crear y
 *   editar, para que el formulario pueda reutilizarlos tal cual.
 * - baja (la vigente, o null) aparece en la lista y en la ficha; en la
 *   ficha lleva además quién la registró.
 * - madre, padre, lote, creado_por, modificado_por y fotos solo aparecen si
 *   el controlador los ha cargado (whenLoaded): en la ficha sí, en la lista
 *   no. En la lista va solo lote_id; el frontend saca el nombre de su lista
 *   de lotes.
 * - tiene_foto_cara y tiene_foto_costado aparecen en la lista y en la ficha.
 *
 * @mixin Animal
 */
class AnimalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo_oficial' => $this->codigo_oficial,
            // null: no se sabe (solo en animales de baja, como las altas históricas).
            'tipo_electronico' => $this->tipo_electronico?->value,
            'nombre_o_numero' => $this->nombre_o_numero,
            'sexo' => $this->sexo->value,
            'reproductor' => $this->reproductor,
            'raza' => $this->raza,
            'fecha_nacimiento' => $this->fecha_nacimiento?->toDateString(),
            'precision_nacimiento' => $this->precision_nacimiento->value,
            'origen' => $this->origen?->value,
            'fecha_compra' => $this->fecha_compra?->toDateString(),
            // exacta | mes | anio; null si no hay fecha de compra.
            'precision_compra' => $this->precision_compra?->value,
            'procedencia' => $this->procedencia,
            'estado' => $this->estado->value,
            'notas' => $this->notas,
            'madre_id' => $this->madre_id,
            'padre_id' => $this->padre_id,
            'lote_id' => $this->lote_id,
            'madre' => $this->whenLoaded('madre', fn (?Animal $madre) => self::resumen($madre)),
            'padre' => $this->whenLoaded('padre', fn (?Animal $padre) => self::resumen($padre)),
            // Lo justo para enlazar al lote desde la ficha (null si no tiene).
            'lote' => $this->whenLoaded('lote', fn (?Lote $lote) => $lote === null ? null : [
                'id' => $lote->id,
                'nombre' => $lote->nombre,
                'estado' => $lote->estado->value,
            ]),
            // Baja vigente (null si está activo). En el listado, sus datos
            // propios; en la ficha, además quién la registró.
            'baja' => $this->whenLoaded('bajaVigente', fn (?Baja $baja) => $baja === null ? null : new BajaResource($baja)),
            'creado_por' => $this->whenLoaded('creador', fn () => $this->creador?->only('id', 'nombre')),
            'modificado_por' => $this->whenLoaded('modificador', fn () => $this->modificador?->only('id', 'nombre')),
            // Indicadores de fotos (withExists/loadExists). La base de datos
            // devuelve 0 o 1; se envían como true o false.
            'tiene_foto_cara' => $this->whenHas('tiene_foto_cara', fn ($valor) => (bool) $valor),
            'tiene_foto_costado' => $this->whenHas('tiene_foto_costado', fn ($valor) => (bool) $valor),
            // Lista de fotos: solo en la ficha, no en el listado del censo.
            'fotos' => FotoResource::collection($this->whenLoaded('fotos')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Lo justo para enlazar a la madre o al padre desde la ficha.
     *
     * @return array{id: string, codigo_oficial: string, nombre_o_numero: ?string}|null
     */
    private static function resumen(?Animal $animal): ?array
    {
        return $animal?->only('id', 'codigo_oficial', 'nombre_o_numero');
    }
}
