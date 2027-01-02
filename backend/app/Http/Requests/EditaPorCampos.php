<?php

namespace App\Http\Requests;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Edición que aplica SOLO los campos recibidos. Lo usan las peticiones de
 * editar un animal, editar un lote y corregir una baja.
 *
 * Por qué: si el formulario enviara la ficha entera, uno abierto desde antes
 * desharía lo que otra persona haya guardado mientras tanto.
 *
 * Las reglas se comprueban sobre la ficha RESULTANTE (lo guardado más lo
 * recibido), porque unos campos dependen de otros: por ejemplo, la fecha de
 * compra solo se admite si el origen es "comprada".
 *
 * Para que "lo guardado" sea lo de este momento, la validación espera a que
 * la fila esté bloqueada. Normalmente Laravel valida un Form Request antes de
 * llamar al controlador; aquí, validateResolved() no hace nada y es el
 * controlador quien llama a validarCon(), ya dentro de la transacción. Si algo
 * no es válido, el 422 de siempre deshace también la transacción.
 */
trait EditaPorCampos
{
    /** La fila que se edita, ya bloqueada. */
    private ?Model $bloqueada = null;

    /** Lo llama Laravel antes del controlador: todavía no toca validar. */
    public function validateResolved(): void {}

    /**
     * Valida lo recibido sobre la fila bloqueada.
     *
     * @return array<string, mixed> la ficha resultante, lista para fill()
     */
    public function validarCon(Model $bloqueada): array
    {
        $this->bloqueada = $bloqueada;

        // La validación normal de Laravel: preparar, reglas y after().
        parent::validateResolved();

        return $this->validated();
    }

    /**
     * Completa la petición con lo guardado en los campos que no han llegado.
     *
     * @param  list<string>  $campos  los que se pueden editar
     * @param  list<list<string>>  $juntos  los que forman uno solo (una fecha
     *                                      y su precisión): si llega uno, el otro no se toma
     *                                      de lo guardado, para no mezclar dos fechas distintas
     * @param  list<string>  $vaciar  los que dejan de tener sentido con lo
     *                                recibido: si no llegan, quedan vacíos
     */
    private function completarConLoGuardado(array $campos, array $juntos = [], array $vaciar = []): void
    {
        $recibidos = $this->only(array_filter($campos, fn (string $campo) => $this->has($campo)));

        foreach ($juntos as $grupo) {
            if (array_intersect($grupo, array_keys($recibidos)) !== []) {
                $recibidos += array_fill_keys($grupo, null);
            }
        }

        $recibidos += array_fill_keys($vaciar, null);

        foreach ($campos as $campo) {
            if (! array_key_exists($campo, $recibidos)) {
                $recibidos[$campo] = self::comoLlegaria($this->bloqueada->{$campo});
            }
        }

        $this->merge($recibidos);
    }

    /**
     * Un valor guardado, con el formato en que lo enviaría el formulario.
     */
    private static function comoLlegaria(mixed $valor): mixed
    {
        return match (true) {
            $valor instanceof BackedEnum => $valor->value,
            $valor instanceof DateTimeInterface => $valor->format('Y-m-d'),
            default => $valor,
        };
    }
}
