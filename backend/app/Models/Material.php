<?php

namespace App\Models;

use App\Enums\CategoriaMaterial;
use App\Enums\EstadoMaterial;
use App\Enums\PrecisionFecha;
use App\Utilidades\Texto;
use Database\Factories\MaterialFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Str;

/**
 * Material del almacén.
 *
 * - No se borra: se archiva.
 * - HasUuids: la clave es un UUID. Normalmente lo envía el cliente; si no
 *   viene (factoría), Laravel genera uno.
 * - precio_unitario es el precio de UNA unidad y se lee como TEXTO con 6
 *   decimales ("33.333333"). No hay que convertirlo a float: perdería la
 *   exactitud.
 * - foto_principal_id, archivado, ultimo_cambio_el y la auditoría NO son
 *   asignables en bloque: los fija el servicio Materiales, que guarda a la
 *   vez el historial.
 */
#[Table('materiales')]
#[Fillable([
    'id',
    'nombre',
    'categoria',
    'cantidad',
    'ubicacion',
    'estado',
    'fecha_compra',
    'precision_compra',
    'precio_unitario',
    'notas',
])]
class Material extends Model implements TieneFotos
{
    /** @use HasFactory<MaterialFactory> */
    use HasFactory, HasUuids;

    /** Relaciones de las que sale la foto principal (ver MaterialResource). */
    public const FOTO_PRINCIPAL = ['fotoElegida', 'fotoMasReciente'];

    /** Máximo de caracteres del nombre dentro del nombre de la carpeta. */
    private const LARGO_NOMBRE_CARPETA = 60;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'categoria' => CategoriaMaterial::class,
            'cantidad' => 'integer',
            'estado' => EstadoMaterial::class,
            'fecha_compra' => 'date',
            'precision_compra' => PrecisionFecha::class,
            'precio_unitario' => 'decimal:6',
            'archivado' => 'boolean',
            'ultimo_cambio_el' => 'datetime',
        ];
    }

    /**
     * El nombre se guarda siempre sin espacios sobrantes.
     */
    protected function nombre(): Attribute
    {
        return Attribute::make(
            set: fn (string $valor) => Texto::sinEspaciosSobrantes($valor),
        );
    }

    /**
     * La ubicación, igual que el nombre. Si queda vacía, es que no tiene.
     */
    protected function ubicacion(): Attribute
    {
        return Attribute::make(
            set: fn (?string $valor) => Texto::sinEspaciosSobrantes($valor ?? '') ?: null,
        );
    }

    /**
     * Historial: altas, ediciones y fotos añadidas o borradas.
     *
     * @return HasMany<OperacionMaterial, $this>
     */
    public function operaciones(): HasMany
    {
        return $this->hasMany(OperacionMaterial::class, 'material_id');
    }

    /**
     * @return MorphMany<Foto, $this>
     */
    public function fotos(): MorphMany
    {
        return $this->morphMany(Foto::class, 'ficha');
    }

    /**
     * Foto elegida a mano como principal, si hay alguna.
     *
     * @return BelongsTo<Foto, $this>
     */
    public function fotoElegida(): BelongsTo
    {
        return $this->belongsTo(Foto::class, 'foto_principal_id');
    }

    /**
     * La foto hecha más tarde: es la principal mientras no se elija otra.
     * ofMany() se queda con una sola de las fotos del material (si dos son
     * del mismo segundo, la de id mayor).
     *
     * @return MorphOne<Foto, $this>
     */
    public function fotoMasReciente(): MorphOne
    {
        return $this->morphOne(Foto::class, 'ficha')->ofMany(['tomada_el' => 'max', 'id' => 'max']);
    }

    /**
     * Usuario que lo dio de alta.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Usuario que hizo el alta o la edición más reciente.
     *
     * @return BelongsTo<User, $this>
     */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificado_por');
    }

    /**
     * Carga lo que muestra la ficha: usuarios, fotos (de la más reciente a la
     * más antigua) e historial.
     */
    public function cargarParaFicha(): static
    {
        return $this->load([
            ...self::FOTO_PRINCIPAL,
            'creador',
            'modificador',
            'fotos' => fn ($consulta) => $consulta->with('creador')
                ->orderByDesc('tomada_el')
                ->orderByDesc('id'),
            'operaciones.creador',
            // Los UUID que genera Laravel llevan la hora delante: ordenar por
            // id deja los campos en el orden en que se guardaron.
            'operaciones.cambios' => fn ($consulta) => $consulta->orderBy('id'),
        ]);
    }

    /**
     * Las operaciones, de la más reciente a la más antigua, con el mismo
     * criterio que decide qué cambio vale.
     *
     * @return Collection<int, OperacionMaterial>
     */
    public function historial(): Collection
    {
        return $this->operaciones
            ->sort(fn (OperacionMaterial $a, OperacionMaterial $b) => OperacionMaterial::comparar($b, $a))
            ->values();
    }

    /**
     * Carpeta de sus fotos: "material/comedero-de-prueba_ab12cd34".
     *
     * El nombre la hace legible, y los 8 primeros caracteres del UUID hacen
     * que dos materiales con el mismo nombre no la compartan. Str::slug() pasa
     * a minúsculas, quita las tildes y deja solo letras, cifras y guiones, así
     * que el resultado es seguro como nombre de carpeta.
     */
    public function carpetaFotos(): string
    {
        $nombre = rtrim(substr(Str::slug($this->nombre), 0, self::LARGO_NOMBRE_CARPETA), '-');

        // Un nombre solo con símbolos no deja ninguna letra.
        return 'material/'.($nombre === '' ? 'material' : $nombre).'_'.substr($this->id, 0, 8);
    }
}
