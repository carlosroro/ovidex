<?php

namespace App\Http\Requests;

use App\Enums\PrecisionFecha;
use App\Models\Animal;
use App\Utilidades\FechaAproximada;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Reglas comunes a dar de baja (GuardarBajaRequest) y corregir una baja
 * (ActualizarBajaRequest). Las reglas de los campos de la baja están en
 * ReglasBaja, que comparte con el alta histórica.
 *
 * Las clases hijas indican de qué animal es la baja con animal(): con él se
 * comprueba que la fecha no sea anterior a su nacimiento ni a su compra.
 */
abstract class DatosBajaRequest extends FormRequest
{
    /**
     * Animal de la baja, o null si no existe (de eso ya se queja la regla
     * del campo animal_id).
     */
    abstract protected function animal(): ?Animal;

    protected function reglasBaja(): ReglasBaja
    {
        return new ReglasBaja;
    }

    /**
     * Paso 1: normalizar. Los UUID se comparan en minúsculas y la fecha se
     * guarda según su precisión.
     */
    protected function prepareForValidation(): void
    {
        $cambios = ReglasBaja::normalizar($this->only(['fecha', 'precision_fecha']));

        foreach (['id', 'animal_id'] as $campo) {
            if (is_string($this->input($campo))) {
                $cambios[$campo] = strtolower($this->input($campo));
            }
        }

        $this->merge($cambios);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reglasBaja()->reglas();
    }

    /**
     * Paso 3: la fecha de baja frente al nacimiento y la compra del animal
     * guardado.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $animal = $this->animal();
                if ($animal === null) {
                    return;
                }

                $this->reglasBaja()->comprobarOrden(
                    $validator,
                    FechaAproximada::desde($animal->fecha_nacimiento, $animal->precision_nacimiento),
                    // Una compra sin precisión guardada es de antes de que
                    // existiera la precisión: era siempre exacta.
                    FechaAproximada::desde($animal->fecha_compra, $animal->precision_compra ?? PrecisionFecha::Exacta),
                );
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->reglasBaja()->mensajes();
    }
}
