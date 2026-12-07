<?php

namespace App\Http\Requests;

use App\Models\Lote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Reglas comunes al alta (GuardarLoteRequest) y a la edición
 * (ActualizarLoteRequest) de un lote.
 *
 * Igual que en los animales: prepareForValidation() normaliza, rules()
 * valida cada campo y after() hace las comprobaciones que necesitan la base
 * de datos (aquí, que el nombre no se repita).
 *
 * El estado no está en las reglas: no se puede fijar ni cambiar aquí, solo
 * con las acciones de archivar y reactivar.
 */
abstract class DatosLoteRequest extends FormRequest
{
    /**
     * Identificador del lote que se edita (null en el alta), para no
     * considerar repetido su propio nombre.
     */
    abstract protected function idDelLoteEditado(): ?string;

    /**
     * Paso 1: normalizar antes de validar.
     */
    protected function prepareForValidation(): void
    {
        $cambios = [];

        // "  Lote   A " → "Lote A". \s cubre espacios, tabuladores y saltos de
        // línea, y \x{00A0} el "espacio duro" que a veces llega al pegar.
        // (Un nombre solo con espacios ya llega como null: Laravel recorta
        // los textos y convierte los vacíos en null antes de llegar aquí.)
        if (is_string($this->input('nombre'))) {
            $cambios['nombre'] = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $this->input('nombre')));
        }

        if (is_string($this->input('id'))) {
            $cambios['id'] = strtolower($this->input('id'));
        }

        // Si no se indica, en el lote no se cuentan corderos.
        if (! $this->has('cuenta_corderos')) {
            $cambios['cuenta_corderos'] = false;
        }

        $this->merge($cambios);
    }

    /**
     * Paso 2: reglas de cada campo. GuardarLoteRequest añade "id".
     *
     * @return array<string, mixed>
     */
    protected function reglasComunes(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:40'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'cuenta_corderos' => ['boolean'],
        ];
    }

    /**
     * Paso 3: que el nombre no esté ya en otro lote, activo o archivado.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->comprobarNombreRepetido($validator),
        ];
    }

    /**
     * Se busca con dos condiciones porque cada base de datos compara a su
     * manera:
     * - nombre = ?: en MariaDB usa la colación de la columna, que no
     *   distingue mayúsculas ni tildes ("Paridas" = "parídas"), igual que el
     *   índice único. Así, lo que aquí se acepta, el índice también lo acepta.
     * - LOWER(nombre) = LOWER(?): para SQLite (pruebas), que sí distingue
     *   mayúsculas en la comparación normal.
     */
    private function comprobarNombreRepetido(Validator $validator): void
    {
        $nombre = $this->input('nombre');

        if (! is_string($nombre) || $validator->errors()->has('nombre')) {
            return;
        }

        $repetido = Lote::query()
            ->where(fn ($consulta) => $consulta
                ->where('nombre', $nombre)
                ->orWhereRaw('LOWER(nombre) = LOWER(?)', [$nombre]))
            ->when($this->idDelLoteEditado(), fn ($consulta, $id) => $consulta->whereKeyNot($id))
            ->exists();

        if ($repetido) {
            $validator->errors()->add('nombre', 'Ya existe un lote con ese nombre.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Escribe el nombre del lote.',
            'nombre.max' => 'El nombre no puede tener más de :max caracteres.',
            'notas.max' => 'Las notas no pueden tener más de :max caracteres.',

            // Mensajes generales
            'string' => ':Attribute tiene que ser un texto.',
            'boolean' => ':Attribute tiene que ser sí o no.',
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
            'id' => 'el identificador',
            'nombre' => 'el nombre',
            'notas' => 'las notas',
            'cuenta_corderos' => 'si se cuentan corderos',
        ];
    }
}
