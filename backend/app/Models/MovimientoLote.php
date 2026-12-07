<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio de lote de un animal: de qué lote salió (o ninguno), a cuál
 * entró (o ninguno), cuándo y quién lo hizo.
 *
 * Solo los crea el servicio CambiosLote; la API no permite crearlos,
 * editarlos ni borrarlos directamente. El id lo genera el servidor (HasUuids).
 */
#[Table('movimientos_lote')]
#[Fillable([
    'operacion_id',
    'animal_id',
    'lote_origen_id',
    'lote_destino_id',
    'movido_el',
    'creado_por',
])]
class MovimientoLote extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'movido_el' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Animal, $this>
     */
    public function animal(): BelongsTo
    {
        return $this->belongsTo(Animal::class, 'animal_id');
    }

    /**
     * Lote del que salió el animal (null: no tenía lote).
     *
     * @return BelongsTo<Lote, $this>
     */
    public function loteOrigen(): BelongsTo
    {
        return $this->belongsTo(Lote::class, 'lote_origen_id');
    }

    /**
     * Lote al que entró el animal (null: se sacó de su lote).
     *
     * @return BelongsTo<Lote, $this>
     */
    public function loteDestino(): BelongsTo
    {
        return $this->belongsTo(Lote::class, 'lote_destino_id');
    }

    /**
     * Usuario que hizo el movimiento.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
