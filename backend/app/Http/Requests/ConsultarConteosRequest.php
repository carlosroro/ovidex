<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Periodo del historial de conteos (GET /api/conteos?desde=&hasta=).
 */
class ConsultarConteosRequest extends FormRequest
{
    /** Un año, también si es bisiesto. Cuentan los dos días de los extremos. */
    private const MAXIMO_DIAS = 366;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $dias = 1 + (int) CarbonImmutable::parse($this->input('desde'))
                    ->diffInDays(CarbonImmutable::parse($this->input('hasta')));

                if ($dias > self::MAXIMO_DIAS) {
                    $validator->errors()->add('hasta', 'El periodo no puede tener más de '.self::MAXIMO_DIAS.' días.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'Falta :attribute.',
            'date_format' => ':Attribute no es válida.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'desde' => 'la fecha inicial',
            'hasta' => 'la fecha final',
        ];
    }
}
