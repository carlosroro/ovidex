<?php

namespace App\Http\Requests;

use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Enums\TipoElectronico;
use App\Models\Animal;
use App\Utilidades\FechaAproximada;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Validator;

/**
 * Reglas de los datos propios de un animal, en un solo sitio para los dos
 * lugares donde llegan:
 *
 * - Alta y edición a mano (DatosAnimalRequest y sus hijas).
 * - Carga desde una hoja de cálculo (servicio CargaCenso), fila a fila.
 *
 * Así las dos aplican exactamente las mismas reglas y mensajes.
 *
 * Aquí está solo lo que NO necesita consultar la base de datos. Lo que sí la
 * necesita se queda en cada sitio, porque se resuelve distinto:
 * - Madre, padre y lote: a mano llegan como identificador y se buscan en el
 *   censo; en la carga llegan como crotal o nombre, y la madre puede estar en
 *   el mismo archivo (todavía sin guardar).
 * - Crotal repetido: a mano es un error; en la carga, la fila se omite.
 * - Fechas frente a la baja ya guardada y cambio de sexo: solo en la edición.
 */
final class ReglasAnimal
{
    /**
     * @param  bool  $seraActivo  ¿El animal estará activo al guardarlo? En
     *                            los de baja (altas históricas, ovejas antiguas rellenadas de
     *                            memoria) el identificador electrónico, el origen y la fecha
     *                            de compra pueden no saberse.
     */
    public function __construct(private readonly bool $seraActivo) {}

    /**
     * Normaliza los datos antes de validarlos y devuelve los datos completos
     * ya normalizados:
     * - Código oficial en mayúsculas y sin espacios: "es 0000 0000 0001" y
     *   "ES000000000001" son el mismo crotal.
     * - UUID en minúsculas: "ABC…" y "abc…" son el mismo.
     * - Sin "reproductor", no es reproductor. Así, al pasar un carnero a
     *   hembra sin enviar este campo, no queda una "hembra reproductora".
     * - Fechas de nacimiento y de compra según su precisión: con precisión de
     *   mes, el día 1; con precisión de año, el 1 de enero.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos): array
    {
        if (is_string($datos['codigo_oficial'] ?? null)) {
            $datos['codigo_oficial'] = Animal::normalizarCodigo($datos['codigo_oficial']);
        }

        foreach (['id', 'madre_id', 'padre_id', 'lote_id'] as $campo) {
            if (is_string($datos[$campo] ?? null)) {
                $datos[$campo] = strtolower($datos[$campo]);
            }
        }

        if (! array_key_exists('reproductor', $datos)) {
            $datos['reproductor'] = false;
        }

        foreach (['fecha_nacimiento' => 'precision_nacimiento', 'fecha_compra' => 'precision_compra'] as $fecha => $campoPrecision) {
            $precision = PrecisionFecha::tryFrom((string) ($datos[$campoPrecision] ?? ''));
            if ($precision !== null && array_key_exists($fecha, $datos)) {
                $datos[$fecha] = $precision->normalizar($datos[$fecha]);
            }
        }

        return $datos;
    }

    /**
     * Reglas de cada campo propio del animal. No incluyen el identificador,
     * que el crotal no esté repetido, ni la madre, el padre o el lote (ver la
     * explicación de la clase).
     *
     * @return array<string, mixed>
     */
    public function reglas(): array
    {
        // En los animales activos son obligatorios; en los de baja pueden
        // quedar vacíos ("no se sabe").
        $obligatorioSiActivo = $this->seraActivo ? 'required' : 'nullable';

        return [
            // Formato: ES + 12 dígitos, para todos los animales.
            'codigo_oficial' => ['required', 'string', 'regex:/^ES\d{12}$/'],
            'tipo_electronico' => [$obligatorioSiActivo, self::unoDe(array_column(TipoElectronico::cases(), 'value'))],
            'nombre_o_numero' => ['nullable', 'string', 'max:40'],
            'sexo' => ['required', self::unoDe(array_column(Sexo::cases(), 'value'))],
            'reproductor' => ['boolean'],
            'raza' => ['nullable', 'string', 'max:50'],
            'precision_nacimiento' => ['required', self::unoDe(array_column(PrecisionFecha::cases(), 'value'))],
            // Obligatoria salvo con precisión desconocida, y prohibida en ese caso.
            'fecha_nacimiento' => [
                'nullable',
                'required_unless:precision_nacimiento,desconocida',
                'prohibited_if:precision_nacimiento,desconocida',
                'date_format:Y-m-d',
                'before_or_equal:today',
            ],
            'origen' => [$obligatorioSiActivo, self::unoDe(array_column(Origen::cases(), 'value'))],
            // Datos de compra: solo con origen "comprada". La fecha es
            // obligatoria si además el animal está activo. Que no sea
            // anterior al nacimiento, en comprobarOrden().
            'fecha_compra' => array_values(array_filter([
                'nullable',
                $this->seraActivo ? 'required_if:origen,'.Origen::Comprada->value : null,
                // Fecha y precisión van juntas: las dos o ninguna.
                'required_with:precision_compra',
                'prohibited_unless:origen,'.Origen::Comprada->value,
                'date_format:Y-m-d',
                'before_or_equal:today',
            ])),
            // Como en el nacimiento, pero sin "desconocida": si no se sabe
            // ni el año de la compra, la fecha se deja vacía.
            'precision_compra' => [
                'nullable',
                'required_with:fecha_compra',
                'prohibited_unless:origen,'.Origen::Comprada->value,
                self::unoDe([PrecisionFecha::Exacta->value, PrecisionFecha::Mes->value, PrecisionFecha::Anio->value]),
            ],
            'procedencia' => ['nullable', 'string', 'max:100', 'prohibited_unless:origen,'.Origen::Comprada->value],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Solo los machos pueden ser reproductores.
     */
    public function comprobarReproductor(Validator $validator): void
    {
        if ($validator->errors()->hasAny(['reproductor', 'sexo'])) {
            return;
        }

        $datos = $validator->getData();
        $reproductor = filter_var($datos['reproductor'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($reproductor && ($datos['sexo'] ?? null) !== Sexo::Macho->value) {
            $validator->errors()->add('reproductor', 'Solo los machos pueden marcarse como reproductores.');
        }
    }

    /**
     * La compra no puede ser anterior al nacimiento. Con fechas aproximadas
     * solo se rechaza lo que es seguro que está mal (ver FechaAproximada).
     */
    public function comprobarOrden(Validator $validator): void
    {
        $nacimiento = self::fechaNacimiento($validator);
        $compra = self::fechaCompra($validator);

        if ($compra !== null && $nacimiento !== null && $compra->esSeguroAnteriorA($nacimiento)) {
            $validator->errors()->add('fecha_compra', 'La fecha de compra no puede ser anterior al nacimiento.');
        }
    }

    /**
     * Fecha de nacimiento recibida, como periodo. Null si no se conoce o si
     * ya tiene un error (así no se añaden errores sobre una fecha que ya está
     * mal).
     */
    public static function fechaNacimiento(Validator $validator): ?FechaAproximada
    {
        $datos = $validator->getData();

        return $validator->errors()->hasAny(['fecha_nacimiento', 'precision_nacimiento'])
            ? null
            : FechaAproximada::desde($datos['fecha_nacimiento'] ?? null, $datos['precision_nacimiento'] ?? null);
    }

    /**
     * Fecha de compra recibida, como periodo según su precisión. Null si no
     * se indica o si ya tiene un error (por ejemplo, si es anterior al
     * nacimiento).
     */
    public static function fechaCompra(Validator $validator): ?FechaAproximada
    {
        $datos = $validator->getData();

        return $validator->errors()->hasAny(['fecha_compra', 'precision_compra'])
            ? null
            : FechaAproximada::desde($datos['fecha_compra'] ?? null, $datos['precision_compra'] ?? null);
    }

    /**
     * Mensajes en castellano. Las claves "campo.regla" son para un campo
     * concreto; las que solo llevan la regla valen para cualquier campo y
     * usan el nombre de atributos().
     *
     * @return array<string, string>
     */
    public function mensajes(): array
    {
        return [
            'codigo_oficial.required' => 'Escribe el código oficial.',
            'codigo_oficial.regex' => 'El código oficial debe ser ES seguido de 12 dígitos.',
            'tipo_electronico.required' => 'Elige el identificador electrónico.',
            'sexo.required' => 'Elige el sexo.',
            'precision_nacimiento.required' => 'Elige qué se sabe de la fecha de nacimiento.',
            'fecha_nacimiento.required_unless' => 'Indica la fecha de nacimiento.',
            'fecha_nacimiento.prohibited_if' => 'Si la fecha es desconocida, no se indica ninguna fecha.',
            'fecha_nacimiento.date_format' => 'La fecha de nacimiento no es válida.',
            'fecha_nacimiento.before_or_equal' => 'La fecha de nacimiento no puede ser posterior a hoy.',
            'origen.required' => 'Elige el origen.',
            'fecha_compra.required_if' => 'Indica la fecha de compra.',
            'fecha_compra.required_with' => 'Indica la fecha de compra.',
            'fecha_compra.prohibited_unless' => 'La fecha de compra solo se indica en los animales comprados.',
            'fecha_compra.date_format' => 'La fecha de compra no es válida.',
            'fecha_compra.before_or_equal' => 'La fecha de compra no puede ser posterior a hoy.',
            'precision_compra.required_with' => 'Elige la precisión de la fecha de compra.',
            'precision_compra.in' => 'La precisión de la fecha de compra no es válida.',
            'precision_compra.prohibited_unless' => 'La fecha de compra solo se indica en los animales comprados.',
            'procedencia.prohibited_unless' => 'La procedencia solo se indica en los animales comprados.',

            // Mensajes generales
            'required' => 'Falta :attribute.',
            'string' => ':Attribute tiene que ser un texto.',
            'max' => ':Attribute no puede tener más de :max caracteres.',
            'boolean' => ':Attribute tiene que ser sí o no.',
            'uuid' => ':Attribute no es un identificador válido.',
            'in' => 'El valor elegido en :attribute no es válido.',
        ];
    }

    /**
     * Nombres de los campos en los mensajes generales.
     *
     * @return array<string, string>
     */
    public function atributos(): array
    {
        return [
            'id' => 'el identificador',
            'codigo_oficial' => 'el código oficial',
            'tipo_electronico' => 'identificador electrónico',
            'nombre_o_numero' => 'el nombre o número',
            'sexo' => 'sexo',
            'reproductor' => 'reproductor',
            'raza' => 'la raza',
            'precision_nacimiento' => 'fecha de nacimiento',
            'fecha_nacimiento' => 'la fecha de nacimiento',
            'origen' => 'origen',
            'fecha_compra' => 'la fecha de compra',
            'precision_compra' => 'la precisión de la fecha de compra',
            'procedencia' => 'la procedencia',
            'madre_id' => 'la madre',
            'padre_id' => 'el padre',
            'lote_id' => 'el lote',
            'notas' => 'las notas',
        ];
    }

    /**
     * Regla "el valor tiene que ser uno de estos".
     *
     * Se usa Rule::in en lugar de Rule::enum porque Rule::enum no usa los
     * mensajes propios y respondería en inglés.
     *
     * @param  array<int, string>  $valores
     */
    private static function unoDe(array $valores): In
    {
        return Rule::in($valores);
    }
}
