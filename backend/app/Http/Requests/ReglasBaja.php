<?php

namespace App\Http\Requests;

use App\Enums\CausaMuerte;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use App\Utilidades\FechaAproximada;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\Validator;

/**
 * Reglas de los datos de una baja (motivo, fecha con su precisión, causa y
 * detalle), en un solo sitio para los dos lugares donde llegan:
 *
 * - Dar de baja y corregir (DatosBajaRequest): campos sueltos, "motivo",
 *   "fecha"… → prefijo vacío.
 * - Alta histórica (GuardarAnimalRequest): dentro del objeto "baja",
 *   "baja.motivo", "baja.fecha"… → prefijo "baja.".
 *
 * Así las dos rutas aplican exactamente las mismas reglas y mensajes.
 */
final class ReglasBaja
{
    public function __construct(private readonly string $prefijo = '') {}

    /**
     * Normaliza la fecha según su precisión (día 1 del mes o 1 de enero), como
     * el nacimiento. Devuelve los cambios para hacer merge() en la petición.
     *
     * @param  array<string, mixed>  $datos  los datos de la baja (sin prefijo)
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos): array
    {
        $precision = PrecisionFecha::tryFrom((string) ($datos['precision_fecha'] ?? ''));

        if ($precision !== null && array_key_exists('fecha', $datos)) {
            $datos['fecha'] = $precision->normalizar($datos['fecha']);
        }

        return $datos;
    }

    /**
     * @return array<string, mixed>
     */
    public function reglas(): array
    {
        $p = $this->prefijo;

        return [
            "{$p}motivo" => ['required', self::unoDe(array_column(MotivoBaja::cases(), 'value'))],
            "{$p}fecha" => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            // Toda baja tiene una fecha, al menos aproximada: sin "desconocida".
            "{$p}precision_fecha" => ['required', self::unoDe([
                PrecisionFecha::Exacta->value,
                PrecisionFecha::Mes->value,
                PrecisionFecha::Anio->value,
            ])],
            // Obligatoria en las muertes y prohibida en las demás.
            "{$p}causa" => [
                'nullable',
                "required_if:{$p}motivo,".MotivoBaja::Muerte->value,
                "prohibited_unless:{$p}motivo,".MotivoBaja::Muerte->value,
                self::unoDe(array_column(CausaMuerte::cases(), 'value')),
            ],
            "{$p}detalle" => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * La fecha de baja no puede ser anterior al nacimiento ni a la compra.
     * Con fechas aproximadas solo se rechaza lo que es seguro que está mal
     * (ver FechaAproximada). No hace nada si la fecha de baja ya tiene un
     * error o si no se conoce el nacimiento o la compra.
     */
    public function comprobarOrden(Validator $validator, ?FechaAproximada $nacimiento, ?FechaAproximada $compra): void
    {
        $p = $this->prefijo;
        $errores = $validator->errors();

        if ($errores->hasAny(["{$p}fecha", "{$p}precision_fecha"])) {
            return;
        }

        $datos = $validator->getData();
        $baja = FechaAproximada::desde(data_get($datos, "{$p}fecha"), data_get($datos, "{$p}precision_fecha"));
        if ($baja === null) {
            return;
        }

        if ($nacimiento !== null && $baja->esSeguroAnteriorA($nacimiento)) {
            $errores->add("{$p}fecha", 'La fecha de baja no puede ser anterior al nacimiento.');
        } elseif ($compra !== null && $baja->esSeguroAnteriorA($compra)) {
            $errores->add("{$p}fecha", 'La fecha de baja no puede ser anterior a la compra.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function mensajes(): array
    {
        $p = $this->prefijo;

        return [
            "{$p}motivo.required" => 'Elige el motivo de la baja.',
            "{$p}motivo.in" => 'El motivo de la baja no es válido.',
            "{$p}fecha.required" => 'Indica la fecha de baja.',
            "{$p}fecha.date_format" => 'La fecha de baja no es válida.',
            "{$p}fecha.before_or_equal" => 'La fecha de baja no puede ser posterior a hoy.',
            "{$p}precision_fecha.required" => 'Elige qué se sabe de la fecha de baja.',
            "{$p}precision_fecha.in" => 'Elige si la fecha de baja es exacta, de mes o de año.',
            "{$p}causa.required_if" => 'Elige la causa de la muerte.',
            "{$p}causa.prohibited_unless" => 'La causa solo se indica en las bajas por muerte.',
            "{$p}causa.in" => 'La causa elegida no es válida.',
            "{$p}detalle.string" => 'El detalle tiene que ser un texto.',
            "{$p}detalle.max" => 'El detalle no puede tener más de 500 caracteres.',
        ];
    }

    /**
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
