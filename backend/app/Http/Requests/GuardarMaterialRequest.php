<?php

namespace App\Http\Requests;

/**
 * Alta de un material (POST /api/materiales). El id es el del material.
 *
 * No admite "archivado" ni "foto_principal_id": un material nuevo no está
 * archivado y todavía no tiene fotos.
 */
class GuardarMaterialRequest extends DatosMaterialRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reglasDePeticion(self::reglasDeCampos());
    }
}
