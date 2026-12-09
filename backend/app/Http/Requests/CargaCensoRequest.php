<?php

namespace App\Http\Requests;

use App\Servicios\CargaCenso\Columnas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Filas de una carga del censo desde una hoja de cálculo
 * (POST /api/carga-censo/validar y POST /api/carga-censo/importar).
 *
 * Cuerpo: { filas: [ { fila, id, baja_id, celdas: { "Título": "texto", … } }, … ] }.
 *
 * Aquí solo se comprueba la FORMA de la carga (que hay filas, que no son
 * demasiadas y que cada una trae lo que tiene que traer). Si algo falla, se
 * rechaza la carga entera con 422 y un mensaje general: es un fallo del
 * programa o un archivo vacío, no un dato que el usuario pueda corregir en
 * una fila. Lo que dicen las celdas lo comprueba después el servicio
 * CargaCenso, fila a fila y columna a columna.
 *
 * La forma de cada fila se comprueba con un bucle normal en vez de con reglas
 * "filas.*.celdas.*": con 2000 filas de hasta 18 celdas serían decenas de
 * miles de reglas, y el bucle es mucho más rápido y da un solo mensaje claro.
 */
class CargaCensoRequest extends FormRequest
{
    /** Máximo de celdas por fila: las columnas admitidas, con margen para otras que se ignoran. */
    private const MAXIMO_CELDAS = 50;

    /** Longitud máxima de un título de columna. */
    private const MAXIMO_TITULO = 100;

    /**
     * Longitud máxima del texto de una celda: la de las notas, el campo más
     * largo. Las longitudes de cada campo las comprueban sus reglas.
     */
    private const MAXIMO_TEXTO = 2000;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // "required" también falla con una lista vacía.
            'filas' => ['required', 'array', 'list', 'max:'.Columnas::MAX_FILAS],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->comprobarFilas($validator),
        ];
    }

    /**
     * Cada fila: número de fila, UUID del animal, UUID de la baja y celdas
     * de texto. Ni el animal ni la baja pueden repetir identificador en la
     * misma carga. Se para en la primera fila mal formada.
     */
    private function comprobarFilas(Validator $validator): void
    {
        if ($validator->errors()->has('filas')) {
            return;
        }

        $ids = [];
        $idsBaja = [];

        foreach ($this->input('filas') as $posicion => $fila) {
            $problema = $this->problemaDeFila($fila);

            if ($problema === null) {
                $id = strtolower($fila['id']);
                $idBaja = strtolower($fila['baja_id']);

                if (isset($ids[$id]) || isset($idsBaja[$idBaja])) {
                    $problema = 'repite el identificador de otra fila';
                }

                $ids[$id] = true;
                $idsBaja[$idBaja] = true;
            }

            if ($problema !== null) {
                // El número de la fila en el archivo, si se puede saber; si
                // no, su posición en la lista (empezando en 1).
                $numero = is_array($fila) && is_int($fila['fila'] ?? null) ? $fila['fila'] : $posicion + 1;
                $validator->errors()->add('filas', "Los datos de la fila $numero no son válidos ($problema). Vuelve a leer el archivo.");

                return;
            }
        }
    }

    /**
     * Qué le pasa a una fila, o null si tiene la forma correcta.
     */
    private function problemaDeFila(mixed $fila): ?string
    {
        if (! is_array($fila)) {
            return 'no es una fila';
        }

        if (! is_int($fila['fila'] ?? null) || $fila['fila'] < 1) {
            return 'falta el número de fila';
        }

        foreach (['id' => 'del animal', 'baja_id' => 'de la baja'] as $campo => $de) {
            if (! is_string($fila[$campo] ?? null) || ! Str::isUuid($fila[$campo])) {
                return "falta el identificador $de";
            }
        }

        $celdas = $fila['celdas'] ?? null;

        // Una fila sin celdas llega del navegador como objeto vacío ({}), que
        // PHP lee como lista vacía: también vale.
        if (! is_array($celdas) || count($celdas) > self::MAXIMO_CELDAS) {
            return 'las celdas no son válidas';
        }

        foreach ($celdas as $titulo => $valor) {
            // Un título que es un número ("2021") llega a PHP como clave
            // numérica: se admite (el servicio ignora los títulos que no
            // reconoce).
            if (mb_strlen((string) $titulo) > self::MAXIMO_TITULO) {
                return 'hay un título de columna demasiado largo';
            }

            if ($valor !== null && ! is_string($valor)) {
                return "la celda \"$titulo\" no es texto";
            }

            if ($valor !== null && mb_strlen($valor) > self::MAXIMO_TEXTO) {
                return "la celda \"$titulo\" es demasiado larga";
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'filas.required' => 'El archivo no tiene ninguna fila con datos.',
            'filas.array' => 'Los datos de la carga no son válidos. Vuelve a leer el archivo.',
            'filas.list' => 'Los datos de la carga no son válidos. Vuelve a leer el archivo.',
            'filas.max' => 'La carga tiene más de :max filas. Divide el archivo en varios.',
        ];
    }
}
