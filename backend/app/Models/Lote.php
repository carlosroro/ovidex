<?php

namespace App\Models;

use App\Enums\EstadoLote;
use Database\Factories\LoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Lote de animales.
 *
 * - HasUuids: la clave es un UUID. Normalmente lo envía el cliente al crear;
 *   si no viene (seeder, factoría), Laravel genera uno.
 * - estado, creado_por y modificado_por NO son asignables en bloque: el
 *   estado solo cambia al archivar o reactivar, y la auditoría la fija el
 *   controlador con el usuario de la sesión.
 */
#[Table('lotes')]
#[Fillable([
    'id',
    'nombre',
    'notas',
    'cuenta_corderos',
])]
class Lote extends Model
{
    /** @use HasFactory<LoteFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cuenta_corderos' => 'boolean',
            'estado' => EstadoLote::class,
        ];
    }

    /**
     * Nombre tal como se guarda: "  Lote   A " → "Lote A". \s cubre
     * espacios, tabuladores y saltos de línea, y \x{00A0} el "espacio duro"
     * que a veces llega al pegar. La unicidad no distingue mayúsculas.
     */
    public static function normalizarNombre(string $nombre): string
    {
        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $nombre));
    }

    /**
     * ¿Se le pueden asignar animales?
     */
    public function estaActivo(): bool
    {
        return $this->estado === EstadoLote::Activo;
    }

    /**
     * Animales del lote (activos y de baja).
     *
     * @return HasMany<Animal, $this>
     */
    public function animales(): HasMany
    {
        return $this->hasMany(Animal::class, 'lote_id');
    }

    /**
     * Usuario que creó el lote.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Último usuario que modificó el lote (también al archivarlo o
     * reactivarlo).
     *
     * @return BelongsTo<User, $this>
     */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificado_por');
    }
}
