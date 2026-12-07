<?php

namespace Tests\Soporte;

use Illuminate\Support\Str;

/**
 * Datos válidos para crear un lote por la API, con un UUID nuevo cada vez.
 * Cada prueba cambia solo lo que quiere comprobar.
 */
trait DatosDeLote
{
    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosLote(array $cambios = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'nombre' => 'Lote de prueba A',
            'notas' => null,
            'cuenta_corderos' => false,
        ], $cambios);
    }
}
