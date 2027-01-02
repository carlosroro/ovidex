<?php

namespace App\Servicios\ConsultaActividad;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use Illuminate\Support\Collection;

/**
 * Completa las entradas de un módulo con lo que no está en la actividad: los
 * datos que se leen de sus tablas y la marca.
 *
 * Un módulo nuevo que lo necesite añade su clase a ConsultaActividad.
 */
interface Detalle
{
    /**
     * Los tipos de entrada que completa.
     *
     * @return list<TipoActividad>
     */
    public function tipos(): array;

    /**
     * Recibe TODAS sus entradas de la página y rellena en cada una "detalle" y
     * "marca". Así hace sus consultas una vez, y no una por entrada.
     *
     * No puede buscar nada en las demás entradas de la página: la corrección
     * de algo puede estar en otra.
     *
     * @param  Collection<int, Actividad>  $entradas  al menos una
     */
    public function completar(Collection $entradas): void;
}
