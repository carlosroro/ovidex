<?php

namespace App\Http\Requests;

/**
 * Edición de un lote (PATCH o PUT /api/lotes/{lote}), también si está
 * archivado: solo los campos recibidos (ver EditaPorCampos).
 *
 * El identificador es el de la dirección; si llega otro en el cuerpo, se
 * ignora (no está en las reglas, así que no forma parte de validated()).
 */
class ActualizarLoteRequest extends DatosLoteRequest
{
    use EditaPorCampos;

    protected function idDelLoteEditado(): ?string
    {
        return $this->bloqueada->id;
    }

    protected function prepareForValidation(): void
    {
        $this->completarConLoGuardado(['nombre', 'notas', 'cuenta_corderos']);

        parent::prepareForValidation();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reglasComunes();
    }
}
