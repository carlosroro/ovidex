<?php

namespace App\Servicios\ConsultaActividad;

use App\Models\Actividad;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Pagination\Cursor;

/**
 * Lee la actividad por páginas, de lo más reciente a lo más antiguo.
 *
 * El número de consultas es fijo: una para las entradas, una para sus autores,
 * las de cada módulo y una por tipo de ficha. Nunca una por entrada.
 */
class ConsultaActividad
{
    /** @var list<Detalle> */
    private readonly array $detalles;

    public function __construct(
        private readonly Nombres $nombres,
        DetalleBajas $bajas,
        DetalleConteos $conteos,
        DetalleFotos $fotos,
        DetalleMaterial $material,
    ) {
        $this->detalles = [$bajas, $conteos, $fotos, $material];
    }

    /**
     * La página que empieza después del cursor (null: la primera).
     *
     * El cursor es la posición de la última entrada leída: su momento y su id.
     * El id desempata las que tienen la misma hora, y como ninguno de los dos
     * cambia nunca, no se repite ni se salta ninguna aunque entren otras.
     *
     * @return CursorPaginator<int, Actividad>
     */
    public function pagina(int $cantidad, ?Cursor $cursor): CursorPaginator
    {
        $pagina = Actividad::with('creador:id,nombre')
            ->orderByDesc('ordenada_el')
            ->orderByDesc('id')
            ->cursorPaginate($cantidad, cursor: $cursor);

        $entradas = collect($pagina->items());

        foreach ($entradas as $entrada) {
            $entrada->detalle = $entrada->datos ?? [];
        }

        foreach ($this->detalles as $detalle) {
            $suyas = $entradas->whereIn('tipo', $detalle->tipos())->values();

            if ($suyas->isNotEmpty()) {
                $detalle->completar($suyas);
            }
        }

        // Al final: los detalles también pueden nombrar fichas.
        $this->nombres->completar($entradas);

        return $pagina;
    }
}
