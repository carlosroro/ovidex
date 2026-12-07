<?php

namespace Tests\Soporte;

use Illuminate\Support\Str;

/**
 * Datos válidos para dar de baja un animal por la API (venta de ayer, fecha
 * exacta), con un UUID nuevo cada vez. Cada prueba cambia solo lo que quiere
 * comprobar.
 */
trait DatosDeBaja
{
    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosBaja(?string $animalId, array $cambios = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'animal_id' => $animalId,
            'motivo' => 'venta',
            'fecha' => now()->subDay()->toDateString(),
            'precision_fecha' => 'exacta',
            'causa' => null,
            'detalle' => null,
        ], $cambios);
    }
}
