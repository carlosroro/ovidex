<?php

namespace App\Http\Requests;

use App\Models\Lote;

/**
 * Edición de un lote (PUT /api/lotes/{lote}), también si está archivado.
 *
 * El identificador es el de la dirección; si llega otro en el cuerpo, se
 * ignora (no está en las reglas, así que no forma parte de validated()).
 */
class ActualizarLoteRequest extends DatosLoteRequest
{
    protected function idDelLoteEditado(): ?string
    {
        /** @var Lote $lote */
        $lote = $this->route('lote');

        return $lote->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reglasComunes();
    }
}
