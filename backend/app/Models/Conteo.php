<?php

namespace App\Models;

use Database\Factories\ConteoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Conteo de los animales de un lote en un día.
 *
 * - Una fila guardada no se modifica ni se borra: corregir es guardar otra
 *   del mismo lote y fecha. Vale la que se contó más tarde.
 * - HasUuids: la clave es un UUID. Normalmente lo envía el cliente; si no
 *   viene (seeder, factoría), Laravel genera uno.
 * - ordenado_el y creado_por NO son asignables en bloque: los decide el
 *   servidor, no la petición.
 */
#[Table('conteos')]
#[Fillable([
    'id',
    'lote_id',
    'fecha',
    'contado_el',
    'adultos',
    'corderos',
    'adultos_esperados',
    'lotes_previstos',
])]
class Conteo extends Model
{
    /** @use HasFactory<ConteoFactory> */
    use HasFactory, HasUuids;

    /**
     * ¿Es el que vale en su lote y día? No es una columna: depende de los
     * demás conteos y lo rellena el servicio Conteos al consultarlos.
     */
    public bool $vigente = false;

    /**
     * Cuántos conteos sustituye (solo en el que vale). Tampoco es una columna.
     */
    public int $sustituidos = 0;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'contado_el' => 'datetime',
            'ordenado_el' => 'datetime',
            'adultos' => 'integer',
            'corderos' => 'integer',
            'adultos_esperados' => 'integer',
            'lotes_previstos' => 'integer',
        ];
    }

    /**
     * ¿Llegó con la hora del móvil adelantada (más del margen que admite el
     * servicio Conteos) respecto a la del servidor? En ese caso ordenado_el
     * no es la hora del móvil, sino la del servidor.
     */
    public function tieneHoraAdelantada(): bool
    {
        return $this->contado_el->greaterThan($this->ordenado_el);
    }

    /**
     * Lote contado.
     *
     * @return BelongsTo<Lote, $this>
     */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class, 'lote_id');
    }

    /**
     * Usuario que lo contó.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }
}
