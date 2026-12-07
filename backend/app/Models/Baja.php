<?php

namespace App\Models;

use App\Enums\CausaMuerte;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use Database\Factories\BajaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baja de un animal: venta, muerte (con causa) o sacrificio, con su fecha.
 *
 * - Solo las crea, corrige y anula el servicio Bajas, que cambia a la vez el
 *   estado del animal. Las bajas no se borran: se anulan.
 * - HasUuids: la clave es un UUID. Normalmente lo envía el cliente; si no
 *   viene (seeder, factoría), Laravel genera uno.
 * - animal_id, la anulación y la auditoría NO son asignables en bloque: el
 *   animal de una baja no cambia y el resto lo fija el servicio.
 * - animal_vigente_id es una columna que calcula la base de datos (ver la
 *   migración): nunca se escribe desde aquí.
 */
#[Table('bajas')]
#[Fillable([
    'id',
    'motivo',
    'fecha',
    'precision_fecha',
    'causa',
    'detalle',
])]
class Baja extends Model
{
    /** @use HasFactory<BajaFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'motivo' => MotivoBaja::class,
            'fecha' => 'date',
            'precision_fecha' => PrecisionFecha::class,
            'causa' => CausaMuerte::class,
            'anulada_el' => 'datetime',
        ];
    }

    /**
     * ¿Sigue en vigor (no se ha anulado)?
     */
    public function estaVigente(): bool
    {
        return $this->anulada_el === null;
    }

    /**
     * Animal dado de baja.
     *
     * @return BelongsTo<Animal, $this>
     */
    public function animal(): BelongsTo
    {
        return $this->belongsTo(Animal::class, 'animal_id');
    }

    /**
     * Usuario que registró la baja.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Último usuario que la corrigió.
     *
     * @return BelongsTo<User, $this>
     */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificado_por');
    }

    /**
     * Usuario que la anuló (null si está vigente).
     *
     * @return BelongsTo<User, $this>
     */
    public function anulador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'anulada_por');
    }
}
