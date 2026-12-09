<?php

namespace App\Servicios\CargaCenso;

use Illuminate\Support\Str;

/**
 * Columnas de la hoja de cálculo de la carga del censo.
 *
 * Cada columna tiene una clave interna (para el código) y un título (el que
 * se ve en la plantilla y en los mensajes de error). Los títulos del archivo
 * se reconocen sin distinguir mayúsculas, tildes ni espacios sobrantes, y en
 * cualquier orden: "CROTAL", "crotal" y " Crotal " son la misma columna.
 *
 * El frontend tiene la misma lista (src/carga/columnas.js): si se cambia
 * aquí, hay que cambiarla allí.
 */
final class Columnas
{
    /** Máximo de filas con datos en una carga. */
    public const MAX_FILAS = 2000;

    public const CROTAL = 'Crotal';

    public const IDENTIFICADOR = 'Identificador electrónico';

    public const NOMBRE = 'Nombre o número';

    public const SEXO = 'Sexo';

    public const REPRODUCTOR = 'Reproductor';

    public const RAZA = 'Raza';

    public const NACIMIENTO = 'Fecha de nacimiento';

    public const ORIGEN = 'Origen';

    public const COMPRA = 'Fecha de compra';

    public const PROCEDENCIA = 'Procedencia';

    public const MADRE = 'Madre';

    public const PADRE = 'Padre';

    public const LOTE = 'Lote';

    public const NOTAS = 'Notas';

    public const MOTIVO_BAJA = 'Motivo de baja';

    public const FECHA_BAJA = 'Fecha de baja';

    public const CAUSA = 'Causa de la muerte';

    public const DETALLE_BAJA = 'Detalle de la baja';

    /**
     * Todas las columnas, en el orden de la plantilla.
     */
    public const TODAS = [
        self::CROTAL,
        self::IDENTIFICADOR,
        self::NOMBRE,
        self::SEXO,
        self::REPRODUCTOR,
        self::RAZA,
        self::NACIMIENTO,
        self::ORIGEN,
        self::COMPRA,
        self::PROCEDENCIA,
        self::MADRE,
        self::PADRE,
        self::LOTE,
        self::NOTAS,
        self::MOTIVO_BAJA,
        self::FECHA_BAJA,
        self::CAUSA,
        self::DETALLE_BAJA,
    ];

    /**
     * Columnas que, con cualquier valor, convierten la fila en un alta
     * histórica (el animal ya no está en el rebaño).
     */
    public const DE_BAJA = [self::MOTIVO_BAJA, self::FECHA_BAJA, self::CAUSA, self::DETALLE_BAJA];

    /**
     * Columna de cada campo de la validación, para mostrar los errores donde
     * el usuario tiene que corregirlos. La fecha y su precisión van a la
     * misma columna.
     */
    private const COLUMNA_DE_CAMPO = [
        'codigo_oficial' => self::CROTAL,
        'tipo_electronico' => self::IDENTIFICADOR,
        'nombre_o_numero' => self::NOMBRE,
        'sexo' => self::SEXO,
        'reproductor' => self::REPRODUCTOR,
        'raza' => self::RAZA,
        'fecha_nacimiento' => self::NACIMIENTO,
        'precision_nacimiento' => self::NACIMIENTO,
        'origen' => self::ORIGEN,
        'fecha_compra' => self::COMPRA,
        'precision_compra' => self::COMPRA,
        'procedencia' => self::PROCEDENCIA,
        'notas' => self::NOTAS,
        'baja.motivo' => self::MOTIVO_BAJA,
        'baja.fecha' => self::FECHA_BAJA,
        'baja.precision_fecha' => self::FECHA_BAJA,
        'baja.causa' => self::CAUSA,
        'baja.detalle' => self::DETALLE_BAJA,
    ];

    /**
     * Título normalizado, para comparar: en minúsculas, sin tildes y con los
     * espacios seguidos reducidos a uno. "Identificador Electronico " →
     * "identificador electronico".
     */
    public static function normalizarTitulo(string $titulo): string
    {
        return Str::of($titulo)->ascii()->lower()->replace('_', ' ')->squish()->toString();
    }

    /**
     * Título de la columna que corresponde a un título escrito de cualquier
     * forma, o null si no es ninguna columna conocida.
     */
    public static function reconocer(string $titulo): ?string
    {
        static $porNormalizado = null;
        $porNormalizado ??= array_combine(array_map(self::normalizarTitulo(...), self::TODAS), self::TODAS);

        return $porNormalizado[self::normalizarTitulo($titulo)] ?? null;
    }

    /**
     * Columna en la que se muestra el error de un campo de la validación.
     * Si un campo no tiene columna (no debería pasar), el error va al crotal,
     * que identifica la fila.
     */
    public static function deCampo(string $campo): string
    {
        return self::COLUMNA_DE_CAMPO[$campo] ?? self::CROTAL;
    }

    /**
     * ¿Es el campo de la precisión de una fecha? Su error solo se muestra si
     * la columna de la fecha no tiene ya otro (por ejemplo, "Indica la fecha
     * de baja" ya dice lo que falta).
     */
    public static function esPrecision(string $campo): bool
    {
        return str_contains($campo, 'precision');
    }
}
