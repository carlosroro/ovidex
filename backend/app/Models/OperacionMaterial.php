<?php

namespace App\Models;

use App\Enums\TipoOperacionMaterial;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una entrada del historial de un material: quién hizo algo y cuándo. Lo que
 * cambió está en sus cambios (CambioMaterial).
 *
 * - Solo las crea el servicio Materiales, y no se modifican ni se borran.
 * - ordenado_el y creado_por NO son asignables en bloque: los decide el
 *   servidor, no la petición.
 */
#[Table('operaciones_material')]
#[Fillable([
    'id',
    'material_id',
    'tipo',
    'foto_id',
    'cambiado_el',
])]
class OperacionMaterial extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoOperacionMaterial::class,
            'cambiado_el' => 'datetime',
            'ordenado_el' => 'datetime',
        ];
    }

    /**
     * ¿Llegó con la hora del móvil adelantada? Entonces ordenado_el no es la
     * hora del móvil, sino la del servidor.
     */
    public function tieneHoraAdelantada(): bool
    {
        return $this->cambiado_el->greaterThan($this->ordenado_el);
    }

    /**
     * Positivo si $a se hizo después que $b. Si el momento empata, decide la
     * hora del móvil y, si también empata, el UUID: es arbitrario, pero
     * siempre igual. Se compara en PHP, como en los conteos, para que el
     * móvil pueda elegir lo mismo (fase sin conexión).
     */
    public static function comparar(self $a, self $b): int
    {
        return [$a->ordenado_el->getTimestamp(), $a->cambiado_el->getTimestamp()]
            <=> [$b->ordenado_el->getTimestamp(), $b->cambiado_el->getTimestamp()]
            ?: strcmp($a->id, $b->id);
    }

    /**
     * @return BelongsTo<Material, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }

    /**
     * Los campos que se enviaron en esta operación (ninguno en las fotos).
     *
     * @return HasMany<CambioMaterial, $this>
     */
    public function cambios(): HasMany
    {
        return $this->hasMany(CambioMaterial::class, 'operacion_id');
    }

    /**
     * Usuario que la hizo.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
