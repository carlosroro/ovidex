<?php

namespace App\Servicios\ConsultaActividad;

use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\Material;
use Illuminate\Support\Collection;

/**
 * Pone nombre a las fichas que nombran las entradas: la suya y las que van en
 * sus datos (el lote de destino, la madre…).
 *
 * En la actividad solo se guarda el id, así que siempre sale el nombre o el
 * crotal de ahora. Primero se reúnen todos los ids de la página y después se
 * hace una consulta por tabla.
 */
class Nombres
{
    /** Campos de los datos que apuntan a otra ficha. */
    private const REFERENCIAS = [
        'lote_id' => 'lote',
        'lote_origen_id' => 'lote',
        'lote_destino_id' => 'lote',
        'madre_id' => 'animal',
        'padre_id' => 'animal',
    ];

    /** Listas que van dentro de los datos y pueden tener referencias. */
    private const LISTAS = ['cambios', 'conteos'];

    /** De dónde sale el nombre de cada tipo de ficha. */
    private const COLUMNAS = [
        'animal' => [Animal::class, 'codigo_oficial'],
        'lote' => [Lote::class, 'nombre'],
        'material' => [Material::class, 'nombre'],
    ];

    /**
     * @param  Collection<int, Actividad>  $entradas
     */
    public function completar(Collection $entradas): void
    {
        $ids = array_fill_keys(array_keys(self::COLUMNAS), []);
        $apuntar = function (string $tipo, ?string $id) use (&$ids) {
            if ($id !== null) {
                $ids[$tipo][$id] = $id;
            }
        };

        foreach ($entradas as $entrada) {
            if ($entrada->ficha_type !== null) {
                $apuntar($entrada->ficha_type, $entrada->ficha_id);
            }
            self::recorrer($entrada->detalle, $apuntar);
        }

        $nombres = [];
        foreach (self::COLUMNAS as $tipo => [$modelo, $columna]) {
            $nombres[$tipo] = $ids[$tipo] === [] ? collect() : $modelo::whereKey($ids[$tipo])->pluck($columna, 'id');
        }

        $conNombre = fn (string $tipo, ?string $id) => $id === null
            ? null
            : ['id' => $id, 'nombre' => $nombres[$tipo]->get($id)];

        foreach ($entradas as $entrada) {
            $entrada->nombreFicha = $entrada->ficha_type === null
                ? null
                : $nombres[$entrada->ficha_type]->get($entrada->ficha_id);
            $entrada->detalle = self::recorrer($entrada->detalle, $conNombre);
        }
    }

    /**
     * Aplica la función a cada referencia de los datos y devuelve los datos con
     * lo que responde en su lugar:
     *   lote_id: "…"                                → lote: { id, nombre }
     *   { campo: "lote_id", antes: "…", despues: …} → antes: { id, nombre }, …
     *
     * @param  array<string, mixed>  $datos
     * @param  callable(string, ?string): mixed  $funcion
     * @return array<string, mixed>
     */
    private static function recorrer(array $datos, callable $funcion): array
    {
        $tipoDelCambio = self::REFERENCIAS[$datos['campo'] ?? ''] ?? null;
        $resultado = [];

        foreach ($datos as $clave => $valor) {
            if (isset(self::REFERENCIAS[$clave])) {
                $resultado[substr($clave, 0, -strlen('_id'))] = $funcion(self::REFERENCIAS[$clave], $valor);
            } elseif ($tipoDelCambio !== null && in_array($clave, ['antes', 'despues'], true)) {
                $resultado[$clave] = $funcion($tipoDelCambio, $valor);
            } elseif (in_array($clave, self::LISTAS, true)) {
                $resultado[$clave] = array_map(fn (array $parte) => self::recorrer($parte, $funcion), $valor);
            } else {
                $resultado[$clave] = $valor;
            }
        }

        return $resultado;
    }
}
