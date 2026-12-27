<?php

namespace Tests\Soporte;

use App\Models\Lote;
use Illuminate\Support\Str;

/**
 * Datos válidos de un conteo para enviarlo por la API, con un UUID nuevo cada
 * vez. Cada prueba cambia solo lo que quiere comprobar.
 */
trait DatosDeConteo
{
    /**
     * La fecha, si no se indica, es el día que se lee en la hora local, como
     * hace el móvil.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosConteo(Lote $lote, string $contadoEl, array $cambios = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'lote_id' => $lote->id,
            'fecha' => substr($contadoEl, 0, 10),
            'contado_el' => $contadoEl,
            'adultos' => 10,
            'corderos' => null,
            'adultos_esperados' => 10,
            'lotes_previstos' => 1,
        ], $cambios);
    }
}
