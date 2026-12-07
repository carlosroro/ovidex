<?php

namespace App\Http\Requests;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Dar de baja un animal (POST /api/bajas).
 *
 * El identificador de la baja lo genera el cliente (pensando en la fase sin
 * conexión: si la misma baja llega dos veces, la segunda da 422 y no se
 * duplica).
 */
class GuardarBajaRequest extends DatosBajaRequest
{
    private ?Animal $animal = null;

    protected function animal(): ?Animal
    {
        $id = $this->input('animal_id');
        if (! is_string($id)) {
            return null;
        }

        // Se busca una sola vez aunque se pida varias.
        if ($this->animal?->id !== $id) {
            $this->animal = Animal::find($id);
        }

        return $this->animal;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'uuid', Rule::unique('bajas', 'id')],
            'animal_id' => ['required', 'uuid', 'exists:animales,id'],
            ...parent::rules(),
        ];
    }

    /**
     * Además de las comunes: el animal tiene que estar activo. El servicio
     * lo vuelve a comprobar con la fila bloqueada (por si otra persona lo da
     * de baja justo a la vez).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->has('animal_id')) {
                    return;
                }

                if ($this->animal()?->estado === EstadoAnimal::Baja) {
                    $validator->errors()->add('animal_id', 'Este animal ya está de baja.');
                }
            },
            ...parent::after(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'Falta el identificador de la baja.',
            'id.uuid' => 'El identificador de la baja no es un UUID válido.',
            'id.unique' => 'Ya existe una baja con ese identificador.',
            'animal_id.required' => 'Elige el animal.',
            'animal_id.uuid' => 'El animal elegido no es válido.',
            'animal_id.exists' => 'El animal elegido no existe en el censo.',
            ...parent::messages(),
        ];
    }
}
