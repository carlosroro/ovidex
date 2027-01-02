<?php

namespace App\Http\Requests;

use App\Enums\Origen;
use App\Enums\Sexo;
use App\Models\Animal;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Edición de un animal (PATCH o PUT /api/animales/{animal}): solo los campos
 * recibidos (ver EditaPorCampos).
 *
 * - El identificador es el de la dirección; si llega otro en el cuerpo, se
 *   ignora (no está en las reglas, así que no forma parte de validated()).
 * - El estado tampoco se puede cambiar aquí (las bajas son otro cambio).
 */
class ActualizarAnimalRequest extends DatosAnimalRequest
{
    use EditaPorCampos;

    /**
     * Campos que se pueden editar. El lote va aparte: si no llega, no se toca.
     */
    private const CAMPOS = [
        'codigo_oficial',
        'tipo_electronico',
        'nombre_o_numero',
        'sexo',
        'reproductor',
        'raza',
        'fecha_nacimiento',
        'precision_nacimiento',
        'origen',
        'fecha_compra',
        'precision_compra',
        'procedencia',
        'madre_id',
        'padre_id',
        'notas',
    ];

    /**
     * Animal que se edita, ya bloqueado.
     */
    private function animal(): Animal
    {
        return $this->bloqueada;
    }

    /**
     * Una hembra no es reproductora y solo lo comprado tiene datos de compra:
     * al recibir ese cambio, esos campos se vacían aunque no lleguen. Si no,
     * lo que otra persona acabara de rellenar impediría guardar.
     */
    protected function prepareForValidation(): void
    {
        $vaciar = [
            ...($this->input('sexo') === Sexo::Hembra->value ? ['reproductor'] : []),
            ...($this->has('origen') && $this->input('origen') !== Origen::Comprada->value
                ? ['fecha_compra', 'precision_compra', 'procedencia']
                : []),
        ];

        $this->completarConLoGuardado(
            self::CAMPOS,
            juntos: [['fecha_nacimiento', 'precision_nacimiento'], ['fecha_compra', 'precision_compra']],
            vaciar: $vaciar,
        );

        // Vacío no es un valor de "reproductor": es "no".
        $this->merge(['reproductor' => $this->input('reproductor') ?? false]);

        parent::prepareForValidation();
    }

    protected function idDelAnimal(): ?string
    {
        return $this->animal()->id;
    }

    protected function animalGuardado(): ?Animal
    {
        return $this->animal();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = $this->reglasComunes();

        // Repetido = lo tiene OTRO animal. Conservar su propio código es válido.
        $reglas['codigo_oficial'][] = Rule::unique('animales', 'codigo_oficial')->ignore($this->animal()->id);

        return $reglas;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => $this->comprobarCambioDeSexo($validator),
        ];
    }

    /**
     * Si el animal ya figura como madre de otros, no puede pasar a macho (y al
     * revés con el padre): la genealogía quedaría incoherente.
     */
    private function comprobarCambioDeSexo(Validator $validator): void
    {
        if ($validator->errors()->has('sexo')) {
            return;
        }

        $animal = $this->animal();
        $sexoNuevo = Sexo::tryFrom((string) $this->input('sexo'));

        if ($sexoNuevo === $animal->sexo) {
            return;
        }

        if ($sexoNuevo === Sexo::Macho && Animal::where('madre_id', $animal->id)->exists()) {
            $validator->errors()->add('sexo', 'No se puede cambiar el sexo: figura como madre de otros animales.');
        }

        if ($sexoNuevo === Sexo::Hembra && Animal::where('padre_id', $animal->id)->exists()) {
            $validator->errors()->add('sexo', 'No se puede cambiar el sexo: figura como padre de otros animales.');
        }
    }
}
