<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;

/**
 * Página de la actividad (GET /api/actividad?cantidad=&cursor=).
 */
class ConsultarActividadRequest extends FormRequest
{
    private const CANTIDAD = 20;

    private const MAXIMO = 100;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cantidad' => ['nullable', 'integer', 'between:1,'.self::MAXIMO],
            'cursor' => [
                'bail',
                'nullable',
                'string',
                // Laravel ignoraría un cursor mal formado y devolvería otra vez
                // la primera página, que se añadiría repetida a la lista.
                function (string $atributo, mixed $valor, Closure $error) {
                    if (self::leerCursor($valor) === null) {
                        $error('La posición desde la que seguir no es válida.');
                    }
                },
            ],
        ];
    }

    public function cantidad(): int
    {
        return (int) ($this->validated('cantidad') ?? self::CANTIDAD);
    }

    public function cursor(): ?Cursor
    {
        $cursor = $this->validated('cursor');

        return $cursor === null ? null : self::leerCursor($cursor);
    }

    /**
     * El cursor es un JSON en base64 con la posición de la última entrada. Lo
     * escribe Cursor::encode(), que usa "-" y "_" para que quepa en la URL.
     */
    private static function leerCursor(string $texto): ?Cursor
    {
        $posicion = json_decode(base64_decode(strtr($texto, '-_', '+/')), true);

        $valida = is_array($posicion) && Validator::make($posicion, [
            'ordenada_el' => ['required', 'string', 'date_format:Y-m-d H:i:s'],
            'id' => ['required', 'string', 'uuid'],
        ])->passes();

        return $valida
            ? new Cursor(['ordenada_el' => $posicion['ordenada_el'], 'id' => $posicion['id']])
            : null;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cantidad.*' => 'La cantidad tiene que ser un número entre 1 y '.self::MAXIMO.'.',
            'cursor.string' => 'La posición desde la que seguir no es válida.',
        ];
    }
}
