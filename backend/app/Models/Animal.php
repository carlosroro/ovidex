<?php

namespace App\Models;

use App\Enums\EstadoAnimal;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Enums\TipoElectronico;
use App\Enums\TipoFoto;
use Database\Factories\AnimalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Animal del censo (oveja o carnero).
 *
 * - La tabla se llama "animales": sin el atributo #[Table], Laravel buscaría
 *   "animals", porque forma los plurales en inglés.
 * - HasUuids: la clave es un UUID. Normalmente lo envía el cliente al crear;
 *   si no viene (seeder, factoría), Laravel genera uno.
 * - estado, creado_por y modificado_por NO son asignables en bloque: no se
 *   pueden fijar con los datos de una petición. El controlador los asigna
 *   a mano.
 * - lote_id tampoco es asignable en bloque: solo lo cambia el servicio
 *   CambiosLote, que a la vez guarda el movimiento en el historial.
 * - El estado solo lo cambia el servicio Bajas, a la vez que la baja.
 * - tipo_electronico y origen pueden ser null ("no se sabe") en los
 *   animales de baja (altas históricas).
 */
#[Table('animales')]
#[Fillable([
    'id',
    'codigo_oficial',
    'tipo_electronico',
    'nombre_o_numero',
    'sexo',
    'reproductor',
    'raza',
    'fecha_nacimiento',
    'precision_nacimiento',
    'origen',
    'fecha_compra',
    'precision_compra',
    'procedencia',
    'madre_id',
    'padre_id',
    'notas',
])]
class Animal extends Model implements TieneFotos
{
    /** @use HasFactory<AnimalFactory> */
    use HasFactory, HasUuids;

    /**
     * Conversión automática de columnas: al leer, "sexo" llega como
     * Sexo::Hembra en lugar de como el texto "hembra", la fecha como objeto
     * de fecha (Carbon) y "reproductor" como true/false.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo_electronico' => TipoElectronico::class,
            'sexo' => Sexo::class,
            'reproductor' => 'boolean',
            'fecha_nacimiento' => 'date',
            'precision_nacimiento' => PrecisionFecha::class,
            'origen' => Origen::class,
            'fecha_compra' => 'date',
            'precision_compra' => PrecisionFecha::class,
            'estado' => EstadoAnimal::class,
        ];
    }

    /**
     * Antes de guardar: si el origen no es "comprada", el animal no tiene
     * fecha de compra ni procedencia. La validación ya rechaza enviarlas con
     * otro origen; esto cubre el caso de cambiar el origen al editar sin
     * enviar esos campos, para que no queden datos de compra antiguos.
     */
    protected static function booted(): void
    {
        static::saving(function (Animal $animal) {
            if ($animal->origen !== Origen::Comprada) {
                $animal->fecha_compra = null;
                $animal->precision_compra = null;
                $animal->procedencia = null;
            }
        });
    }

    /**
     * El código oficial se guarda siempre en mayúsculas y sin espacios:
     * "es 0000 0000 0001" → "ES000000000001". Así da igual cómo se escriba
     * y la comprobación de que no se repite funciona siempre.
     */
    protected function codigoOficial(): Attribute
    {
        return Attribute::make(
            set: fn (?string $valor) => self::normalizarCodigo($valor),
        );
    }

    /**
     * Normaliza un código oficial. Es estática para poder usarla también
     * antes de validar (en los Form Requests), sin tener un animal.
     */
    public static function normalizarCodigo(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        // \s quita espacios, tabuladores y saltos de línea, y \x{00A0} el
        // "espacio duro" que a veces aparece al copiar y pegar. La "u" final
        // hace que la expresión trabaje con texto UTF-8.
        return mb_strtoupper(preg_replace('/[\s\x{00A0}]+/u', '', $valor));
    }

    /**
     * Madre del animal (otra fila de esta misma tabla).
     *
     * @return BelongsTo<Animal, $this>
     */
    public function madre(): BelongsTo
    {
        return $this->belongsTo(Animal::class, 'madre_id');
    }

    /**
     * Padre del animal (otra fila de esta misma tabla).
     *
     * @return BelongsTo<Animal, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(Animal::class, 'padre_id');
    }

    /**
     * Lote en el que está el animal (null si no está en ninguno).
     *
     * @return BelongsTo<Lote, $this>
     */
    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class, 'lote_id');
    }

    /**
     * Historial de sus cambios de lote.
     *
     * @return HasMany<MovimientoLote, $this>
     */
    public function movimientosLote(): HasMany
    {
        return $this->hasMany(MovimientoLote::class, 'animal_id');
    }

    /**
     * Todas sus bajas, también las anuladas.
     *
     * @return HasMany<Baja, $this>
     */
    public function bajas(): HasMany
    {
        return $this->hasMany(Baja::class, 'animal_id');
    }

    /**
     * Su baja vigente (null si está activo). Como mucho hay una: lo
     * garantizan el servicio Bajas y un índice único de la base de datos.
     *
     * @return HasOne<Baja, $this>
     */
    public function bajaVigente(): HasOne
    {
        return $this->hasOne(Baja::class, 'animal_id')->whereNull('anulada_el');
    }

    /**
     * Usuario que dio de alta la ficha.
     *
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    /**
     * Último usuario que modificó la ficha.
     *
     * @return BelongsTo<User, $this>
     */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modificado_por');
    }

    /**
     * Fotos del animal (cara, costado y galería). Relación polimórfica:
     * busca en "fotos" las filas con ficha_type "animal" y ficha_id igual a
     * este animal.
     *
     * @return MorphMany<Foto, $this>
     */
    public function fotos(): MorphMany
    {
        return $this->morphMany(Foto::class, 'ficha');
    }

    /**
     * Indicadores de las fotos de identificación, para withExists() y
     * loadExists(): añaden a cada animal "tiene_foto_cara" y
     * "tiene_foto_costado" (verdadero si existe al menos una foto de ese
     * tipo). La base de datos lo calcula con una subconsulta EXISTS, así que
     * para todo el censo es una sola consulta.
     *
     * @return array<string, \Closure>
     */
    public static function indicadoresFotos(): array
    {
        return [
            'fotos as tiene_foto_cara' => fn ($consulta) => $consulta->where('tipo', TipoFoto::Cara),
            'fotos as tiene_foto_costado' => fn ($consulta) => $consulta->where('tipo', TipoFoto::Costado),
        ];
    }

    /**
     * Consulta con todo lo que lleva cada animal en el formato de listado:
     * los indicadores de fotos y su baja vigente. La usan el listado del
     * censo y las respuestas que devuelven animales en ese mismo formato
     * (por ejemplo, el movimiento en bloque), para que el frontend reciba
     * siempre los mismos campos.
     *
     * @return Builder<Animal>
     */
    public static function consultaDeListado(): Builder
    {
        return static::withExists(self::indicadoresFotos())->with('bajaVigente');
    }

    /**
     * Carga lo que muestra la ficha: madre, padre, lote, baja vigente (con
     * quién la registró), usuarios de auditoría, indicadores de fotos y todas
     * sus fotos (con su autor), de la más reciente a la más antigua según
     * cuándo se hicieron. La usan las respuestas que devuelven un animal en
     * formato de ficha (censo y bajas).
     */
    public function cargarParaFicha(): static
    {
        return $this
            ->load([
                'madre',
                'padre',
                'lote',
                'bajaVigente.creador',
                'creador',
                'modificador',
                'fotos' => fn ($consulta) => $consulta->with('creador')
                    ->orderByDesc('tomada_el')
                    ->orderByDesc('created_at'),
            ])
            ->loadExists(self::indicadoresFotos());
    }

    /**
     * Carpeta de sus fotos: "ovejas/<código oficial>", también para los
     * carneros. El código normalizado solo tiene letras y dígitos, así que
     * es un nombre de carpeta seguro.
     */
    public function carpetaFotos(): string
    {
        return 'ovejas/'.$this->codigo_oficial;
    }
}
