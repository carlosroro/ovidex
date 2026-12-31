<?php

namespace App\Http\Requests;

use App\Enums\TipoFoto;
use Illuminate\Validation\Rule;

/**
 * Subida de una foto a un material (POST /api/materiales/{material}/fotos).
 * Igual que la de un animal, pero solo de galería: cara y costado son para
 * identificar animales.
 */
class SubirFotoMaterialRequest extends SubirFotoRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'tipo' => ['required', Rule::in([TipoFoto::Galeria->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'tipo.in' => 'Las fotos de un material tienen que ser de galería.',
        ];
    }
}
