<?php

namespace App\Servicios\ConsultaActividad;

use App\Enums\MarcaActividad;
use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Baja;
use Illuminate\Support\Collection;

/**
 * Bajas y sus correcciones: si esa baja se ha anulado o se ha corregido. Sus
 * datos no cambian: son los de cuando se hizo.
 */
class DetalleBajas implements Detalle
{
    public function tipos(): array
    {
        return [TipoActividad::Baja, TipoActividad::BajaCorregida];
    }

    public function completar(Collection $entradas): void
    {
        $anuladas = Baja::whereKey($entradas->map(self::bajaId(...))->unique())
            ->whereNotNull('anulada_el')
            ->pluck('id')
            ->flip();

        // Las correcciones se buscan por su animal, que tiene índice, estén en
        // la página que estén.
        $corregidas = Actividad::where('ficha_type', 'animal')
            ->whereIn('ficha_id', $entradas->pluck('ficha_id')->unique())
            ->where('tipo', TipoActividad::BajaCorregida)
            ->get(['id', 'tipo', 'datos'])
            ->map(self::bajaId(...))
            ->flip();

        foreach ($entradas as $entrada) {
            $bajaId = self::bajaId($entrada);

            $entrada->marca = match (true) {
                $anuladas->has($bajaId) => MarcaActividad::Anulada,
                $entrada->tipo === TipoActividad::Baja && $corregidas->has($bajaId) => MarcaActividad::Corregida,
                default => null,
            };
        }
    }

    private static function bajaId(Actividad $entrada): string
    {
        return $entrada->tipo === TipoActividad::Baja ? $entrada->operacion_id : $entrada->datos['baja_id'];
    }
}
