<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Guardar conteos (POST /api/conteos).
 *
 * Cuerpo: { conteos: [ { id, lote_id, fecha, contado_el, adultos, corderos,
 * adultos_esperados, lotes_previstos }, … ] }.
 *
 * Aquí se comprueba la forma de cada dato. Las reglas que dependen de lo ya
 * guardado (días pasados, reenvíos) están en el servicio Conteos.
 *
 * Lo que NO se rechaza, a propósito, para no perder un conteo que llega tarde:
 * una hora adelantada, un lote archivado después de contarlo o corderos en un
 * lote que ya no los cuenta.
 */
class GuardarConteosRequest extends FormRequest
{
    /** Máximo de conteos por petición (de sobra para los lotes de un día). */
    private const MAXIMO_CONTEOS = 100;

    /** Hora local con su diferencia horaria: 2026-01-11T00:30:00+01:00. */
    private const FORMATO_MOMENTO = 'Y-m-d\TH:i:sP';

    /**
     * Los UUID se comparan en minúsculas.
     */
    protected function prepareForValidation(): void
    {
        $conteos = $this->input('conteos');

        if (! is_array($conteos)) {
            return;
        }

        $this->merge(['conteos' => array_map(function ($conteo) {
            if (! is_array($conteo)) {
                return $conteo;
            }

            foreach (['id', 'lote_id'] as $campo) {
                if (is_string($conteo[$campo] ?? null)) {
                    $conteo[$campo] = strtolower($conteo[$campo]);
                }
            }

            return $conteo;
        }, $conteos)]);
    }

    /**
     * "conteos.*" aplica la regla a cada conteo de la lista, y el error lleva
     * su posición: conteos.1.adultos es el segundo.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'conteos' => ['required', 'array', 'list', 'max:'.self::MAXIMO_CONTEOS],
            'conteos.*' => ['array'],
            'conteos.*.id' => ['required', 'uuid'],
            'conteos.*.lote_id' => ['required', 'uuid', 'exists:lotes,id'],
            'conteos.*.fecha' => ['required', 'date_format:Y-m-d'],
            // La diferencia horaria es obligatoria: sin ella no se sabría qué
            // día era en el móvil.
            'conteos.*.contado_el' => ['required', 'date_format:'.self::FORMATO_MOMENTO],
            'conteos.*.adultos' => ['required', 'integer', 'between:0,9999'],
            // Vacío o sin enviar: no se contaron (distinto de 0).
            'conteos.*.corderos' => ['nullable', 'integer', 'between:0,9999'],
            'conteos.*.adultos_esperados' => ['required', 'integer', 'between:0,99999'],
            'conteos.*.lotes_previstos' => ['required', 'integer', 'between:1,9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'conteos.required' => 'No hay ningún conteo que guardar.',
            'conteos.max' => 'No se pueden guardar más de :max conteos a la vez.',

            'conteos.*.lote_id.exists' => 'Ese lote no existe.',
            'conteos.*.contado_el.date_format' => 'La hora del conteo no es válida o le falta la diferencia horaria.',
            'conteos.*.adultos.required' => 'Escribe el número de adultos.',

            // Mensajes generales
            'array' => ':Attribute no tiene el formato correcto.',
            'list' => ':Attribute no tiene el formato correcto.',
            'required' => 'Falta :attribute.',
            'uuid' => ':Attribute no es un UUID válido.',
            'date_format' => ':Attribute no es válida.',
            'integer' => ':Attribute tiene que ser un número entero.',
            'between' => ':Attribute tiene que estar entre :min y :max.',
        ];
    }

    /**
     * Nombres de los campos en los mensajes generales.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'conteos' => 'la lista de conteos',
            'conteos.*' => 'el conteo',
            'conteos.*.id' => 'el identificador del conteo',
            'conteos.*.lote_id' => 'el lote',
            'conteos.*.fecha' => 'la fecha',
            'conteos.*.contado_el' => 'la hora del conteo',
            'conteos.*.adultos' => 'el número de adultos',
            'conteos.*.corderos' => 'el número de corderos',
            'conteos.*.adultos_esperados' => 'el número de adultos esperados',
            'conteos.*.lotes_previstos' => 'el número de lotes previstos',
        ];
    }
}
