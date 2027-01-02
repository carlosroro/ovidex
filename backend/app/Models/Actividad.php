<?php

namespace App\Models;

use App\Enums\MarcaActividad;
use App\Enums\TipoActividad;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Entrada de la actividad: quién hizo qué, a qué ficha y cuándo.
 *
 * - Solo las crea el servicio RegistroActividad, en la misma transacción que
 *   la operación. No se editan ni se borran.
 * - "datos" depende del tipo. Con el cast "array" se lee y se escribe como un
 *   array de PHP, y en la base de datos se guarda como JSON.
 * - Tiene tres horas: hecha_el (cuándo se hizo), ordenada_el (con la que se
 *   ordena la lista) y created_at (cuándo llegó al servidor).
 * - tanda_id solo la llevan las fotos borradas (ver DetalleFotos).
 */
#[Table('actividades')]
#[Fillable([
    'tipo',
    'operacion_id',
    'datos',
    'hecha_el',
    'ordenada_el',
])]
class Actividad extends Model
{
    use HasUuids;

    /**
     * Lo que rellena ConsultaActividad al leerla; no son columnas. "detalle" son
     * sus datos, completados con lo que se lee de cada módulo.
     *
     * @var array<string, mixed>
     */
    public array $detalle = [];

    public ?MarcaActividad $marca = null;

    /** Nombre o crotal actuales de su ficha. */
    public ?string $nombreFicha = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoActividad::class,
            'datos' => 'array',
            'hecha_el' => 'datetime',
            'ordenada_el' => 'datetime',
        ];
    }

    /**
     * Ficha a la que se refiere (un Animal, un Lote o un Material), o null si
     * no es de una sola.
     *
     * @return MorphTo<Model, $this>
     */
    public function ficha(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Usuario que hizo la operación.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
