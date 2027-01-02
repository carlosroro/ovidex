<?php

namespace App\Servicios\ConsultaActividad;

use App\Enums\MarcaActividad;
use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Conteo;
use App\Servicios\Conteos;
use Illuminate\Support\Collection;

/**
 * Conteos: las cifras de cada lote y si siguen valiendo.
 */
class DetalleConteos implements Detalle
{
    public function __construct(private readonly Conteos $conteos) {}

    public function tipos(): array
    {
        return [TipoActividad::Conteo];
    }

    public function completar(Collection $entradas): void
    {
        $ids = $entradas->flatMap(fn (Actividad $entrada) => $entrada->datos['conteos']);
        $conteos = $this->conteos->conVigencia($ids->all())->keyBy('id');

        foreach ($entradas as $entrada) {
            // Si un lote se contó y se corrigió en el mismo envío, cuenta el
            // que valía de los dos: lo demás no lo ha corregido nadie después.
            // En el orden en que se guardaron.
            $porLote = collect($entrada->datos['conteos'])
                ->map(fn (string $id) => $conteos->get($id))
                ->filter()
                ->groupBy('lote_id')
                ->map(Conteos::elegirVigente(...))
                ->values();

            $entrada->detalle = [
                ...$entrada->datos,
                'conteos' => $porLote->map(fn (Conteo $conteo) => [
                    ...$conteo->only('id', 'lote_id', 'adultos', 'corderos', 'adultos_esperados'),
                    'vigente' => $conteo->vigente,
                ])->all(),
            ];
            $entrada->marca = MarcaActividad::segun(
                $porLote->reject(fn (Conteo $conteo) => $conteo->vigente)->count(),
                $porLote->count(),
                todos: MarcaActividad::Corregida,
                algunos: MarcaActividad::CorregidaEnParte,
            );
        }
    }
}
