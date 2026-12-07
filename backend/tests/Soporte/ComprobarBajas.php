<?php

namespace Tests\Soporte;

use App\Enums\EstadoAnimal;
use App\Models\Animal;

/**
 * Comprueba que el estado de los animales y sus bajas nunca se contradicen.
 *
 * El "estar de baja" se guarda en dos sitios: animales.estado y una baja
 * vigente (no anulada) en la tabla bajas. Solo el servicio Bajas los cambia,
 * y siempre a la vez, en una transacción. Esta comprobación recorre TODA la
 * base de datos de la prueba en los dos sentidos:
 *   - ningún animal de baja sin baja vigente;
 *   - ningún animal activo con baja vigente.
 * (Que no haya dos bajas vigentes del mismo animal lo impide ya un índice
 * único de la base de datos; ver BajaTablaTest.)
 *
 * Se usa después de cada operación que pueda tocar el estado, también cuando
 * la operación falla, para comprobar que no queda nada a medias.
 */
trait ComprobarBajas
{
    protected function assertEstadoYBajasCoinciden(): void
    {
        $deBajaSinBaja = Animal::where('estado', EstadoAnimal::Baja)
            ->whereDoesntHave('bajaVigente')
            ->pluck('codigo_oficial')
            ->all();

        $activosConBaja = Animal::where('estado', EstadoAnimal::Activa)
            ->whereHas('bajaVigente')
            ->pluck('codigo_oficial')
            ->all();

        $this->assertSame([], $deBajaSinBaja, 'Animales de baja sin baja vigente: '.implode(', ', $deBajaSinBaja));
        $this->assertSame([], $activosConBaja, 'Animales activos con baja vigente: '.implode(', ', $activosConBaja));
    }
}
