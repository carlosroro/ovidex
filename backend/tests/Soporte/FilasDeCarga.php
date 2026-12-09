<?php

namespace Tests\Soporte;

use Illuminate\Support\Str;

/**
 * Filas inventadas para probar la carga del censo, en la forma en que las
 * envía el navegador: número de fila, UUID del animal y de su baja, y celdas
 * por título de columna. Cada prueba cambia solo lo que quiere comprobar.
 *
 * Todos los datos son de prueba (crotales ES 0000 0000 000N).
 */
trait FilasDeCarga
{
    /**
     * Crotal de prueba escrito como en una hoja de cálculo: 7 → "ES 0000 0000 0007".
     */
    protected function crotal(int $numero): string
    {
        return sprintf('ES 0000 0000 %04d', $numero);
    }

    /**
     * Crotal de prueba normalizado: 7 → "ES000000000007".
     */
    protected function crotalNormalizado(int $numero): string
    {
        return sprintf('ES00000000%04d', $numero);
    }

    /**
     * Fila de una hembra activa nacida en la explotación, correcta. Su
     * crotal es el número de la fila menos uno (la fila 1 son los títulos):
     * la fila 2 lleva ES 0000 0000 0001.
     *
     * @param  array<string, mixed>  $celdas  celdas que se cambian (null para vaciar)
     * @return array<string, mixed>
     */
    protected function fila(int $numero, array $celdas = []): array
    {
        return [
            'fila' => $numero,
            'id' => (string) Str::uuid(),
            'baja_id' => (string) Str::uuid(),
            'celdas' => array_merge([
                'Crotal' => $this->crotal($numero - 1),
                'Identificador electrónico' => 'Bolo',
                'Sexo' => 'Hembra',
                'Fecha de nacimiento' => '14/03/2021',
                'Origen' => 'Nacida',
            ], $celdas),
        ];
    }

    /**
     * Fila de una oveja muerta (alta histórica) con los datos mínimos.
     *
     * @param  array<string, mixed>  $celdas
     * @return array<string, mixed>
     */
    protected function filaHistorica(int $numero, array $celdas = []): array
    {
        return $this->fila($numero, array_merge([
            'Identificador electrónico' => null,
            'Fecha de nacimiento' => null,
            'Origen' => null,
            'Motivo de baja' => 'Muerte',
            'Fecha de baja' => '2019',
            'Causa de la muerte' => 'Desconocida',
        ], $celdas));
    }
}
