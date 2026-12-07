<?php

namespace App\Http\Requests;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use App\Models\Lote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Mover varios animales a un lote, o sacarlos de su lote
 * (POST /api/movimientos-lote).
 *
 * Cuerpo: { operacion_id, animales: [uuid, …], lote_id: uuid | null }.
 *
 * - lote_id tiene que venir siempre ("present"), aunque sea null: así un
 *   cliente que se olvide de enviarlo no saca a los animales de su lote
 *   sin querer.
 * - Las reglas de los animales (que existan y estén activos) y del lote (que
 *   esté activo) se comprueban aquí para responder con un mensaje claro. El
 *   servicio CambiosLote las vuelve a comprobar con las filas bloqueadas, por
 *   si algo cambia justo entre medias.
 */
class MoverAnimalesRequest extends FormRequest
{
    /** Máximo de animales por operación (de sobra para el tamaño del rebaño). */
    public const MAXIMO_ANIMALES = 500;

    /**
     * Paso 1: los UUID se comparan en minúsculas.
     */
    protected function prepareForValidation(): void
    {
        $cambios = [];

        foreach (['operacion_id', 'lote_id'] as $campo) {
            if (is_string($this->input($campo))) {
                $cambios[$campo] = strtolower($this->input($campo));
            }
        }

        $animales = $this->input('animales');
        if (is_array($animales)) {
            $cambios['animales'] = array_map(
                fn ($id) => is_string($id) ? strtolower($id) : $id,
                $animales,
            );
        }

        $this->merge($cambios);
    }

    /**
     * Paso 2: reglas de cada campo.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Si la misma operación llega dos veces, la segunda da 422.
            'operacion_id' => ['required', 'uuid', Rule::unique('movimientos_lote', 'operacion_id')],
            'animales' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAXIMO_ANIMALES],
            'animales.*' => ['required', 'uuid', 'distinct'],
            'lote_id' => ['present', 'nullable', 'uuid', 'exists:lotes,id'],
        ];
    }

    /**
     * Paso 3: comprobaciones contra la base de datos.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->comprobarAnimales($validator),
            fn (Validator $validator) => $this->comprobarLote($validator),
        ];
    }

    /**
     * Todos los animales tienen que existir y estar activos. Se hace con una
     * sola consulta para toda la lista, no una por animal.
     */
    private function comprobarAnimales(Validator $validator): void
    {
        // Si la lista ya tiene algún error (no es una lista, un id no es
        // UUID, hay repetidos…), no se sigue.
        if ($this->hayErrorEn($validator, 'animales')) {
            return;
        }

        $ids = $this->input('animales');
        $estados = Animal::whereKey($ids)->pluck('estado', 'id');

        if ($estados->count() !== count($ids)) {
            $validator->errors()->add('animales', 'Algún animal elegido no existe en el censo.');

            return;
        }

        if ($estados->contains(fn (EstadoAnimal $estado) => $estado !== EstadoAnimal::Activa)) {
            $validator->errors()->add('animales', 'Un animal de baja no se puede cambiar de lote.');
        }
    }

    /**
     * El lote de destino, si se indica, tiene que estar activo.
     */
    private function comprobarLote(Validator $validator): void
    {
        $id = $this->input('lote_id');

        if ($id === null || $validator->errors()->has('lote_id')) {
            return;
        }

        if (! Lote::findOrFail($id)->estaActivo()) {
            $validator->errors()->add('lote_id', 'No se puede asignar un animal a un lote archivado.');
        }
    }

    /**
     * ¿Hay algún error en el campo o en alguno de sus elementos
     * ("animales", "animales.0", "animales.1"…)?
     */
    private function hayErrorEn(Validator $validator, string $campo): bool
    {
        return $validator->errors()->has($campo) || $validator->errors()->has($campo.'.*');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'operacion_id.required' => 'Falta el identificador de la operación.',
            'operacion_id.uuid' => 'El identificador de la operación no es un UUID válido.',
            'operacion_id.unique' => 'Esta operación ya se ha aplicado.',
            'animales.required' => 'Elige al menos un animal.',
            'animales.array' => 'La lista de animales no es válida.',
            'animales.list' => 'La lista de animales no es válida.',
            'animales.min' => 'Elige al menos un animal.',
            'animales.max' => 'No se pueden mover más de :max animales a la vez.',
            'animales.*.required' => 'La lista de animales no es válida.',
            'animales.*.uuid' => 'La lista de animales no es válida.',
            'animales.*.distinct' => 'Hay animales repetidos en la lista.',
            'lote_id.present' => 'Indica el lote de destino.',
            'lote_id.uuid' => 'El lote elegido no es válido.',
            'lote_id.exists' => 'El lote elegido no existe.',
        ];
    }
}
