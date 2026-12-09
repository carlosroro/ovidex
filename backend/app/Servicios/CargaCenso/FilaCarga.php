<?php

namespace App\Servicios\CargaCenso;

use stdClass;

/**
 * Una fila del archivo mientras se analiza: sus datos ya interpretados, sus
 * errores por columna y su resultado.
 *
 * Los datos del animal y de la baja tienen la misma forma que en el alta a
 * mano (POST /api/animales), para validarlos con ReglasAnimal y ReglasBaja y
 * guardarlos después igual. La madre, el padre y el lote llegan como crotal
 * y nombre, y se resuelven a identificadores al comprobarlos.
 */
final class FilaCarga
{
    public const NUEVA = 'nueva';

    public const YA_EXISTE = 'ya_existe';

    public const ERROR = 'error';

    /**
     * Datos del animal, como en el alta a mano y ya normalizados.
     *
     * @var array<string, mixed>
     */
    public array $animal = [];

    /**
     * Datos de la baja en un alta histórica, o null si el animal sigue en el
     * rebaño.
     *
     * @var array<string, mixed>|null
     */
    public ?array $baja = null;

    /** Crotal normalizado si tiene el formato correcto; si no, null. */
    public ?string $codigo = null;

    /** Crotales normalizados de la madre y el padre, y nombre del lote, tal como vienen. */
    public ?string $crotalMadre = null;

    public ?string $crotalPadre = null;

    public ?string $nombreLote = null;

    /** Identificadores resueltos: del censo o de otra fila del archivo. */
    public ?string $madreId = null;

    public ?string $padreId = null;

    public ?string $loteId = null;

    /** El crotal ya está en el censo: la fila se omite. */
    public bool $yaExiste = false;

    /**
     * Errores por título de columna, sin repetir mensajes.
     *
     * @var array<string, array<int, string>>
     */
    private array $errores = [];

    /**
     * @param  int  $numero  número de la fila en el archivo (el que se ve en Excel)
     * @param  string  $id  UUID del animal, generado en el navegador al leer el archivo
     * @param  string  $bajaId  UUID de su baja, por si es un alta histórica
     */
    public function __construct(
        public readonly int $numero,
        public readonly string $id,
        public readonly string $bajaId,
    ) {}

    public function esHistorica(): bool
    {
        return $this->baja !== null;
    }

    /**
     * El crotal ya está en el censo: la fila se omite y no se guarda, así
     * que sus errores no importan ni bloquean la carga.
     */
    public function omitir(): void
    {
        $this->yaExiste = true;
        $this->errores = [];
    }

    public function error(string $columna, string $mensaje): void
    {
        if (! in_array($mensaje, $this->errores[$columna] ?? [], true)) {
            $this->errores[$columna][] = $mensaje;
        }
    }

    public function tieneErrorEn(string $columna): bool
    {
        return isset($this->errores[$columna]);
    }

    public function tieneErrores(): bool
    {
        return $this->errores !== [];
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function errores(): array
    {
        return $this->errores;
    }

    public function resultado(): string
    {
        return match (true) {
            $this->yaExiste => self::YA_EXISTE,
            $this->tieneErrores() => self::ERROR,
            default => self::NUEVA,
        };
    }

    public function tipo(): string
    {
        return $this->esHistorica() ? 'baja' : 'activa';
    }

    /**
     * Resultado de la fila para la vista previa. Los errores van como objeto
     * también cuando no hay ninguno ({} y no [] en JSON).
     *
     * @return array<string, mixed>
     */
    public function aArray(): array
    {
        return [
            'fila' => $this->numero,
            'codigo_oficial' => $this->codigo ?? $this->animal['codigo_oficial'] ?? null,
            'resultado' => $this->resultado(),
            'tipo' => $this->tipo(),
            'errores' => $this->errores === [] ? new stdClass : $this->errores,
        ];
    }
}
