<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un campo dentro de una operación del historial de un material: el valor que
 * tenía, el que se envió y si se aplicó.
 *
 * El cast "json" guarda cada valor con su tipo: el número 8 vuelve como 8 y
 * no como "8". Solo los crea el servicio Materiales.
 */
#[Table('cambios_material')]
#[Fillable([
    'operacion_id',
    'campo',
    'valor_anterior',
    'valor_nuevo',
    'aplicado',
])]
class CambioMaterial extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valor_anterior' => 'json',
            'valor_nuevo' => 'json',
            'aplicado' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<OperacionMaterial, $this>
     */
    public function operacion(): BelongsTo
    {
        return $this->belongsTo(OperacionMaterial::class, 'operacion_id');
    }
}
