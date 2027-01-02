<?php

namespace App\Models;

use App\Enums\TipoFoto;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Foto de una ficha (de un animal o de un material).
 *
 * - Relación polimórfica: la foto guarda el tipo de su dueño (ficha_type,
 *   por ejemplo "animal") y su UUID (ficha_id). Así la misma tabla sirve
 *   para animales, material y partos.
 * - "archivo" es la ruta relativa a la carpeta de la ficha; la ruta completa
 *   la calcula el servicio AlmacenFotos.
 * - tanda_id agrupa las que se subieron juntas: la actividad las cuenta como
 *   una sola operación.
 * - creado_por y modificado_por NO son asignables en bloque: los fija el
 *   servicio con el usuario de la sesión.
 */
#[Table('fotos')]
#[Fillable([
    'id',
    'tipo',
    'archivo',
    'tomada_el',
    'ancho',
    'alto',
    'tamano',
    'tanda_id',
])]
class Foto extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoFoto::class,
            'tomada_el' => 'datetime',
            'ancho' => 'integer',
            'alto' => 'integer',
            'tamano' => 'integer',
        ];
    }

    /**
     * Ficha a la que pertenece la foto (un Animal o un Material, y en el
     * futuro un parto). Usa las columnas ficha_type y ficha_id.
     *
     * @return MorphTo<Model, $this>
     */
    public function ficha(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Autor de la foto.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Último usuario que modificó la foto (por ejemplo, al pasarla a la
     * galería).
     *
     * @return BelongsTo<User, $this>
     */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificado_por');
    }
}
