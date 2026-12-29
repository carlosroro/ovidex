<?php

namespace App\Http\Requests;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Enums\PrecisionFecha;
use App\Utilidades\Texto;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Lo común al alta (GuardarMaterialRequest) y a los cambios
 * (CambiarMaterialRequest) de un material. Las dos peticiones tienen la misma
 * forma:
 *
 *   { id, cambiado_el, campos: { nombre, cantidad, … } }
 *
 * Aquí se comprueba la forma de cada dato. Lo que depende de lo ya guardado
 * (reenvíos, qué cambio vale, de quién es una foto) está en el servicio
 * Materiales.
 */
abstract class DatosMaterialRequest extends FormRequest
{
    /** Hora local con su diferencia horaria: 2026-01-10T19:50:00+01:00. */
    private const FORMATO_MOMENTO = 'Y-m-d\TH:i:sP';

    /** De 0 a 9999999.999999, con punto y sin signo. */
    private const FORMATO_PRECIO = '/\A[0-9]{1,7}(\.[0-9]{1,6})?\z/';

    /**
     * Paso 1: normalizar antes de validar. Laravel ya ha recortado los textos
     * y convertido los vacíos en null: un precio "" llega como null ("no se
     * sabe"), que no es lo mismo que "0".
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('id'))) {
            $this->merge(['id' => strtolower($this->input('id'))]);
        }

        $campos = $this->input('campos');
        if (! is_array($campos)) {
            return;
        }

        foreach (['nombre', 'ubicacion'] as $campo) {
            if (is_string($campos[$campo] ?? null)) {
                $campos[$campo] = Texto::sinEspaciosSobrantes($campos[$campo]);
            }
        }

        if (is_string($campos['foto_principal_id'] ?? null)) {
            $campos['foto_principal_id'] = strtolower($campos['foto_principal_id']);
        }

        if (is_array($campos['fecha_compra'] ?? null)) {
            $campos['fecha_compra'] = self::normalizarCompra($campos['fecha_compra']);
        }

        $this->merge(['campos' => $campos]);
    }

    /**
     * Sin fecha ni precisión es "no se sabe". Con precisión de mes o de año,
     * la fecha pasa al día 1 ANTES de validarla: así "el año actual" no se
     * rechaza por llevar un día que aún no ha llegado.
     *
     * @param  array<mixed>  $compra
     * @return array<mixed>|null
     */
    private static function normalizarCompra(array $compra): ?array
    {
        if (array_filter($compra, fn (mixed $valor) => $valor !== null) === []) {
            return null;
        }

        $precision = $compra['precision'] ?? null;
        $precision = is_string($precision) ? PrecisionFecha::tryFrom($precision) : null;
        if ($precision !== null && isset($compra['fecha'])) {
            $compra['fecha'] = $precision->normalizar($compra['fecha']);
        }

        return $compra;
    }

    /**
     * Paso 2: las reglas. Cada hija añade las de sus campos con
     * reglasDeCampos().
     *
     * @param  array<string, list<mixed>>  $campos  nombre del campo => reglas
     * @return array<string, mixed>
     */
    protected function reglasDePeticion(array $campos): array
    {
        $reglas = [
            'id' => ['required', 'uuid'],
            // La diferencia horaria es obligatoria: sin ella no se sabría en
            // qué momento se hizo.
            'cambiado_el' => ['required', 'date_format:'.self::FORMATO_MOMENTO],
            'campos' => ['bail', 'required', 'array', self::sinCamposDesconocidos(array_keys($campos))],
        ];

        foreach ($campos as $campo => $reglasDelCampo) {
            $reglas["campos.$campo"] = $reglasDelCampo;
        }

        // Fecha y precisión, las dos o ninguna.
        return $reglas + [
            'campos.fecha_compra.fecha' => [
                'required_with:campos.fecha_compra', 'date_format:Y-m-d', 'before_or_equal:today',
            ],
            // Sin "desconocida": si no se sabe ni el año, no se indica fecha.
            'campos.fecha_compra.precision' => [
                'required_with:campos.fecha_compra',
                Rule::in([PrecisionFecha::Exacta->value, PrecisionFecha::Mes->value, PrecisionFecha::Anio->value]),
            ],
        ];
    }

    /**
     * Reglas de los datos que se pueden indicar tanto en el alta como en un
     * cambio. Las categorías y los estados salen de sus enumeraciones.
     *
     * @return array<string, list<mixed>>
     */
    protected static function reglasDeCampos(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:80'],
            'categoria' => ['required', Rule::in(array_column(CategoriaMaterial::cases(), 'value'))],
            // El máximo forma parte de la exactitud del precio: con más
            // unidades, 6 decimales podrían no bastar para recuperar el total.
            'cantidad' => ['required', 'integer', 'between:1,9999'],
            'ubicacion' => ['nullable', 'string', 'max:80'],
            'estado' => ['required', Rule::in(array_column(EstadoMaterial::cases(), 'value'))],
            'fecha_compra' => ['nullable', 'array:fecha,precision'],
            // "string" rechaza un número de JSON: al leerlo ya sería coma
            // flotante y podría haber perdido exactitud.
            'precio_unitario' => ['bail', 'nullable', 'string', 'regex:'.self::FORMATO_PRECIO],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Laravel descarta en silencio lo que no está en las reglas. Aquí eso
     * perdería un dato sin avisar, así que se rechaza.
     *
     * @param  list<string>  $conocidos
     */
    private static function sinCamposDesconocidos(array $conocidos): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($conocidos) {
            $desconocidos = array_diff(array_keys($valor), $conocidos);

            if ($desconocidos !== []) {
                $fallar('Hay datos que no se pueden indicar: '.implode(', ', $desconocidos).'.');
            }
        };
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cambiado_el.date_format' => 'La hora no es válida o le falta la diferencia horaria.',
            'campos.required' => 'No hay ningún dato que guardar.',
            'campos.nombre.required' => 'Escribe el nombre del material.',
            'campos.categoria.required' => 'Elige la categoría.',
            'campos.cantidad.required' => 'Escribe la cantidad.',
            'campos.estado.required' => 'Elige el estado.',
            'campos.fecha_compra.fecha.required_with' => 'Indica la fecha de compra.',
            'campos.fecha_compra.fecha.date_format' => 'La fecha de compra no es válida.',
            'campos.fecha_compra.fecha.before_or_equal' => 'La fecha de compra no puede ser posterior a hoy.',
            'campos.fecha_compra.precision.required_with' => 'Elige la precisión de la fecha de compra.',
            'campos.precio_unitario.string' => 'El precio tiene que enviarse como texto.',
            'campos.precio_unitario.regex' => 'El precio no es válido: de 0 a 9999999.999999, con 6 decimales como máximo.',

            // Mensajes generales
            'array' => ':Attribute no tiene el formato correcto.',
            'required' => 'Falta :attribute.',
            'string' => ':Attribute tiene que ser un texto.',
            'uuid' => ':Attribute no es un UUID válido.',
            'integer' => ':Attribute tiene que ser un número entero.',
            'between' => ':Attribute tiene que estar entre :min y :max.',
            'max' => ':Attribute no puede tener más de :max caracteres.',
            'boolean' => ':Attribute tiene que ser sí o no.',
            'in' => 'El valor elegido en :attribute no es válido.',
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
            'cambiado_el' => 'la hora',
            'campos' => 'la lista de datos',
            'campos.nombre' => 'el nombre',
            'campos.categoria' => 'la categoría',
            'campos.cantidad' => 'la cantidad',
            'campos.ubicacion' => 'la ubicación',
            'campos.estado' => 'el estado',
            'campos.fecha_compra' => 'la fecha de compra',
            'campos.fecha_compra.precision' => 'la precisión de la fecha de compra',
            'campos.notas' => 'las notas',
            'campos.archivado' => 'si está archivado',
            'campos.foto_principal_id' => 'la foto principal',
        ];
    }
}
