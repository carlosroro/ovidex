<?php

namespace App\Servicios\ConsultaActividad;

use App\Enums\MarcaActividad;
use App\Enums\TipoActividad;
use App\Models\CambioMaterial;
use Illuminate\Support\Collection;

/**
 * Cambios de material: los valores y si se aplicaron, leídos de su historial.
 * Los campos van con los mismos nombres que en la ficha.
 */
class DetalleMaterial implements Detalle
{
    public function tipos(): array
    {
        return [TipoActividad::MaterialEdicion];
    }

    public function completar(Collection $entradas): void
    {
        $cambios = CambioMaterial::whereIn('operacion_id', $entradas->pluck('operacion_id'))
            ->get()
            // Los que se enviaron sin cambiar de valor no cuentan, tampoco para
            // la marca: el historial de la ficha no los enseña.
            ->filter(fn (CambioMaterial $cambio) => $cambio->valor_anterior !== $cambio->valor_nuevo)
            ->groupBy('operacion_id');

        foreach ($entradas as $entrada) {
            $suyos = $cambios->get($entrada->operacion_id, collect());

            $entrada->detalle = [
                // De las notas solo se dice que cambiaron, como en lo demás
                'cambios' => $suyos->map(fn (CambioMaterial $cambio) => $cambio->campo === 'notas'
                    ? $cambio->only('campo', 'aplicado')
                    : $cambio->only('campo', 'valor_anterior', 'valor_nuevo', 'aplicado'))->values()->all(),
            ];
            $entrada->marca = MarcaActividad::segun(
                $suyos->reject(fn (CambioMaterial $cambio) => $cambio->aplicado)->count(),
                $suyos->count(),
                todos: MarcaActividad::NoAplicada,
                algunos: MarcaActividad::NoAplicadaEnParte,
            );
        }
    }
}
