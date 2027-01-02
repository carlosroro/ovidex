<?php

namespace App\Servicios\ConsultaActividad;

use App\Enums\MarcaActividad;
use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Foto;
use Illuminate\Support\Collection;

/**
 * Tandas de fotos: cuántas se añadieron, a cuántas fichas y cuántas se han
 * borrado después.
 *
 * Las que siguen están en "fotos", y las borradas, en sus entradas
 * "foto_borrada". Las añadidas son la suma.
 */
class DetalleFotos implements Detalle
{
    public function tipos(): array
    {
        return [TipoActividad::FotosAnadidas];
    }

    public function completar(Collection $entradas): void
    {
        $tandas = $entradas->pluck('operacion_id');

        $quedan = Foto::whereIn('tanda_id', $tandas)
            ->get(['id', 'tanda_id', 'ficha_id'])
            ->groupBy('tanda_id');

        $borradas = Actividad::where('tipo', TipoActividad::FotoBorrada)
            ->whereIn('tanda_id', $tandas)
            ->get(['id', 'tanda_id', 'ficha_id'])
            ->groupBy('tanda_id');

        foreach ($entradas as $entrada) {
            $suyas = $quedan->get($entrada->operacion_id, collect());
            $suyasBorradas = $borradas->get($entrada->operacion_id, collect());
            $total = $suyas->count() + $suyasBorradas->count();

            $entrada->detalle = [
                'fotos' => $total,
                'borradas' => $suyasBorradas->count(),
                'fichas' => $suyas->pluck('ficha_id')->merge($suyasBorradas->pluck('ficha_id'))->unique()->count(),
            ];
            $entrada->marca = MarcaActividad::segun(
                $suyasBorradas->count(),
                $total,
                todos: MarcaActividad::Borradas,
                algunos: MarcaActividad::BorradasEnParte,
            );
        }
    }
}
