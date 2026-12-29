<?php

namespace App\Http\Requests;

/**
 * Cambio de un material (POST /api/materiales/{material}/cambios). El id es
 * el del cambio, y en "campos" van solo los que se modifican.
 */
class CambiarMaterialRequest extends DatosMaterialRequest
{
    /**
     * "sometimes": las reglas se aplican solo si el campo viene. Así, no
     * enviar el nombre está bien, pero enviarlo vacío es un error.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $campos = [
            ...self::reglasDeCampos(),
            'archivado' => ['required', 'boolean'],
            // Null: ninguna elegida, se muestra la más reciente.
            'foto_principal_id' => ['nullable', 'uuid'],
        ];

        return $this->reglasDePeticion(
            array_map(fn (array $reglas) => ['sometimes', ...$reglas], $campos),
        );
    }
}
