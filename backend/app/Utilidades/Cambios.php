<?php

namespace App\Utilidades;

use App\Models\Animal;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Qué campos ha cambiado una edición, para contarla en la actividad.
 *
 * Se comparan la ficha de antes y la ya GUARDADA, no lo que envió el usuario:
 * así constan también los campos que se vacían solos (por ejemplo, los datos
 * de compra al pasar el origen a "nacida"), con el valor que tenían.
 *
 *   $antes = clone $animal;   // con la fila ya bloqueada
 *   $animal->fill($datos)->save();
 *   Cambios::entre($antes, $animal);
 */
final class Cambios
{
    /** Cada fecha y su precisión se cuentan como un solo campo. */
    private const PRECISIONES = [
        'fecha_nacimiento' => 'precision_nacimiento',
        'fecha_compra' => 'precision_compra',
        'fecha' => 'precision_fecha',
    ];

    /** Textos libres: solo se dice que han cambiado, sin su contenido. */
    private const SIN_VALORES = ['notas', 'detalle'];

    /**
     * @param  Model  $antes  copia de la ficha, hecha antes de cambiarla
     * @param  Model  $despues  la misma ficha, ya guardada
     * @return list<array{campo: string, antes?: mixed, despues?: mixed}>
     *                                                                    vacía si no ha cambiado nada
     */
    public static function entre(Model $antes, Model $despues): array
    {
        $cambios = [];

        foreach (self::campos($despues) as $campo) {
            $valorAntes = self::valor($antes, $campo);
            $valorDespues = self::valor($despues, $campo);

            if ($valorAntes === $valorDespues) {
                continue;
            }

            $cambios[] = in_array($campo, self::SIN_VALORES, true)
                ? ['campo' => $campo]
                : ['campo' => $campo, 'antes' => $valorAntes, 'despues' => $valorDespues];
        }

        return $cambios;
    }

    /**
     * Los campos que el usuario puede editar: los asignables del modelo. Así,
     * uno nuevo se tiene en cuenta sin tocar nada aquí.
     *
     * @return list<string>
     */
    private static function campos(Model $modelo): array
    {
        $campos = array_values(array_diff($modelo->getFillable(), ['id', ...self::PRECISIONES]));

        // El lote de un animal no es asignable (lo cambia CambiosLote), pero
        // se elige en el mismo formulario.
        return $modelo instanceof Animal ? [...$campos, 'lote_id'] : $campos;
    }

    /**
     * Un valor tal como va en la entrada. Una fecha, con su precisión:
     * { fecha, precision }, o null si no se sabe.
     */
    private static function valor(Model $modelo, string $campo): mixed
    {
        $valor = self::simple($modelo->getAttribute($campo));

        if ($valor === null || ! isset(self::PRECISIONES[$campo])) {
            return $valor;
        }

        return [
            'fecha' => $valor,
            'precision' => self::simple($modelo->getAttribute(self::PRECISIONES[$campo])),
        ];
    }

    private static function simple(mixed $valor): mixed
    {
        return match (true) {
            $valor instanceof BackedEnum => $valor->value,
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            default => $valor,
        };
    }
}
