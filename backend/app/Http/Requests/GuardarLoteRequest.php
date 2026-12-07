<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Alta de un lote (POST /api/lotes).
 *
 * El identificador lo genera el cliente (pensando en la fase sin conexión),
 * así que aquí se exige y se comprueba.
 */
class GuardarLoteRequest extends DatosLoteRequest
{
    protected function idDelLoteEditado(): ?string
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // UUID obligatorio, válido y que no exista ya: si la misma alta
            // llega dos veces, la segunda da 422 y no se duplica el lote.
            'id' => ['required', 'uuid', Rule::unique('lotes', 'id')],
            ...$this->reglasComunes(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'Falta el identificador del lote.',
            'id.uuid' => 'El identificador del lote no es un UUID válido.',
            'id.unique' => 'Ya existe un lote con ese identificador.',
            ...parent::messages(),
        ];
    }
}
