<?php

namespace App\Servicios\CargaCenso;

use App\Enums\EstadoAnimal;
use App\Enums\Sexo;
use App\Enums\TipoActividad;
use App\Exceptions\CargaConErrores;
use App\Exceptions\CensoCambiado;
use App\Http\Requests\ReglasAnimal;
use App\Http\Requests\ReglasBaja;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use App\Servicios\RegistroActividad;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator as Validador;

/**
 * Carga del censo desde una hoja de cálculo: interpreta y valida las filas
 * que envía el navegador (que es quien lee el archivo).
 *
 * Pasos de analizar():
 *   1. Interpretar cada fila: texto de las celdas → datos del animal y de su
 *      baja, en la misma forma que el alta a mano.
 *   2. Buscar en el censo, de una vez para todo el archivo, los crotales de
 *      las filas y los de sus madres y padres, y leer los lotes. Son unas
 *      pocas consultas aunque el archivo tenga 2000 filas (ver
 *      buscarEnCenso()): nunca una consulta por fila.
 *   3. Las filas cuyo crotal ya está en el censo se omiten.
 *   4. Las demás se validan con ReglasAnimal y ReglasBaja (las mismas reglas
 *      que el alta a mano) y se comprueban contra el archivo y el censo, ya
 *      en memoria: crotales repetidos, madre y padre, genealogía en círculo
 *      y lote.
 *
 * analizar() y validar() no guardan nada; importar() vuelve a analizar y
 * guarda todo en una sola transacción.
 */
final class CargaCenso
{
    public function __construct(
        private readonly Bajas $bajas,
        private readonly CambiosLote $cambiosLote,
        private readonly RegistroActividad $registro,
    ) {}

    /**
     * Crotales por consulta al buscar en el censo. Las bases de datos limitan
     * cuántos valores admite una consulta; en tandas de 1000, un archivo de
     * 2000 filas con madre y padre son como mucho 6 consultas.
     */
    private const TANDA = 1000;

    private const FORMATO_CROTAL = '/^ES\d{12}$/';

    /**
     * Resumen y resultado de cada fila, para la vista previa.
     *
     * @param  array<int, array<string, mixed>>  $filas
     * @return array{resumen: array<string, int>, filas: array<int, array<string, mixed>>}
     */
    public function validar(array $filas): array
    {
        $analizadas = $this->analizar($filas);

        return [
            'resumen' => self::resumen($analizadas),
            'filas' => array_map(fn (FilaCarga $fila) => $fila->aArray(), $analizadas),
        ];
    }

    /**
     * Guarda los animales nuevos del archivo: todo o nada.
     *
     * Vuelve a analizar todas las filas, porque entre la vista previa y la
     * confirmación el censo pudo cambiar. Si alguna tiene errores, no guarda
     * nada (CargaConErrores, 422). Las filas que ya existen se omiten.
     *
     * Orden dentro de la transacción (la regla de bloquear antes de cualquier
     * lectura normal, como en AnimalController y Bajas):
     *   1. Bloquear los lotes del archivo, ordenados por id: el mismo orden
     *      que CambiosLote (primero los lotes, después los animales). Mientras
     *      tanto, nadie puede archivarlos; si alguien los está archivando, la
     *      carga espera a que termine.
     *   2. Volver a analizar, ya con los lotes bloqueados: si uno se archivó
     *      justo antes, la fila sale con "Ese lote está archivado".
     *   3. Crear los animales (con su baja en las altas históricas) y después
     *      poner la madre y el padre que son de otra fila del archivo: así el
     *      orden de las filas no choca con las claves foráneas.
     *   4. Meter los animales activos en sus lotes con CambiosLote, que guarda
     *      los movimientos.
     *   5. Dejar UNA entrada en la actividad por toda la carga, o ninguna si no
     *      hay animales nuevos.
     *
     * @param  array<int, array<string, mixed>>  $filas  como en analizar()
     * @return array{creados: int, activos: int, bajas: int, omitidos: int}
     *
     * @throws CargaConErrores si alguna fila tiene errores
     * @throws CensoCambiado si otra carga guardó antes el mismo crotal o se
     *                       renombró un lote del archivo
     */
    public function importar(array $filas, User $usuario): array
    {
        // Fuera de la transacción: qué lotes hay que bloquear. Es una lectura
        // aparte, que no fija lo que verá la transacción.
        $idsLotes = $this->idsDeLotesDelArchivo($filas);

        try {
            return DB::transaction(function () use ($filas, $usuario, $idsLotes) {
                // 1. Lo primero de la transacción: bloquear los lotes.
                $lotes = $idsLotes === [] ? collect() : Lote::whereKey($idsLotes)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                // 2. Volver a analizar, con los lotes ya bloqueados.
                $analizadas = $this->analizar($filas);
                if (array_filter($analizadas, fn (FilaCarga $f) => $f->resultado() === FilaCarga::ERROR) !== []) {
                    throw new CargaConErrores([
                        'resumen' => self::resumen($analizadas),
                        'filas' => array_map(fn (FilaCarga $f) => $f->aArray(), $analizadas),
                    ]);
                }

                $nuevas = array_values(array_filter($analizadas, fn (FilaCarga $f) => $f->resultado() === FilaCarga::NUEVA));

                // Un lote que no se bloqueó (por ejemplo, se renombró para
                // llamarse como el del archivo entre el paso previo y el 1)
                // podría archivarse a la vez: mejor empezar de nuevo.
                foreach ($nuevas as $fila) {
                    if ($fila->loteId !== null && ! $lotes->has($fila->loteId)) {
                        throw new CensoCambiado;
                    }
                }

                // 3. Animales y bajas; después, madres y padres del archivo.
                $this->crearAnimales($nuevas, $usuario);
                $this->enlazarProgenitoresDelArchivo($nuevas);

                // 4. Lotes, agrupando los animales de cada uno en una operación.
                $porLote = [];
                foreach ($nuevas as $fila) {
                    if ($fila->loteId !== null) {
                        $porLote[$fila->loteId][] = $fila->id;
                    }
                }
                foreach ($porLote as $loteId => $ids) {
                    $this->cambiosLote->aplicarMovimiento($ids, $lotes[$loteId], $usuario, (string) Str::uuid());
                }

                $historicas = count(array_filter($nuevas, fn (FilaCarga $f) => $f->esHistorica()));

                $creados = [
                    'creados' => count($nuevas),
                    'activos' => count($nuevas) - $historicas,
                    'bajas' => $historicas,
                ];

                // 5. Una sola entrada: ni las altas, ni las bajas, ni los
                // movimientos de arriba dejan la suya.
                if ($nuevas !== []) {
                    $this->registro->registrar(TipoActividad::CensoCargado, $usuario, datos: $creados);
                }

                return [
                    ...$creados,
                    'omitidos' => count($analizadas) - count($nuevas),
                ];
            });
        } catch (UniqueConstraintViolationException $e) {
            // Otra carga (o un alta a mano) guardó el mismo crotal o el mismo
            // identificador mientras tanto: la transacción ya se ha deshecho.
            throw new CensoCambiado($e);
        }
    }

    /**
     * Identificadores de los lotes que nombra el archivo, para bloquearlos.
     *
     * @param  array<int, array<string, mixed>>  $filas
     * @return array<int, string>
     */
    private function idsDeLotesDelArchivo(array $filas): array
    {
        $claves = [];
        foreach ($filas as $fila) {
            foreach ($fila['celdas'] ?? [] as $titulo => $valor) {
                $nombre = Columnas::reconocer((string) $titulo) === Columnas::LOTE ? Interprete::texto($valor) : null;
                if ($nombre !== null) {
                    $claves[self::claveLote($nombre)] = true;
                }
            }
        }

        if ($claves === []) {
            return [];
        }

        return Lote::query()->get(['id', 'nombre'])
            ->filter(fn (Lote $lote) => isset($claves[self::claveLote($lote->nombre)]))
            ->modelKeys();
    }

    /**
     * Crea los animales nuevos con los mismos datos y la misma auditoría que
     * el alta a mano (AnimalController::store). La madre y el padre que ya
     * están en el censo se ponen ya; los del archivo, después.
     *
     * @param  array<int, FilaCarga>  $filas
     */
    private function crearAnimales(array $filas, User $usuario): void
    {
        $delArchivo = array_flip(array_map(fn (FilaCarga $f) => $f->id, $filas));

        foreach ($filas as $fila) {
            $animal = new Animal($fila->animal);
            $animal->madre_id = isset($delArchivo[$fila->madreId]) ? null : $fila->madreId;
            $animal->padre_id = isset($delArchivo[$fila->padreId]) ? null : $fila->padreId;
            $animal->creado_por = $usuario->id;
            $animal->modificado_por = $usuario->id;

            if ($fila->esHistorica()) {
                // El servicio Bajas es el único que pone un animal de baja.
                $this->bajas->registrarHistorica(
                    $animal,
                    Arr::only($fila->baja, ['id', 'motivo', 'fecha', 'precision_fecha', 'causa', 'detalle']),
                    $usuario,
                );
            } else {
                $animal->estado = EstadoAnimal::Activa;
                $animal->save();
            }
        }
    }

    /**
     * Pone la madre y el padre que son otra fila del archivo, ahora que
     * todos los animales ya existen.
     *
     * @param  array<int, FilaCarga>  $filas
     */
    private function enlazarProgenitoresDelArchivo(array $filas): void
    {
        $delArchivo = array_flip(array_map(fn (FilaCarga $f) => $f->id, $filas));

        foreach ($filas as $fila) {
            $cambios = array_filter([
                'madre_id' => isset($delArchivo[$fila->madreId]) ? $fila->madreId : null,
                'padre_id' => isset($delArchivo[$fila->padreId]) ? $fila->padreId : null,
            ]);

            if ($cambios !== []) {
                Animal::whereKey($fila->id)->update($cambios);
            }
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $filas  cada una con "fila" (número en
     *                                                   el archivo), "id" y "baja_id" (UUID) y "celdas" (título → texto)
     * @return array<int, FilaCarga>
     */
    public function analizar(array $filas): array
    {
        $analizadas = array_map(fn (array $fila) => $this->interpretar($fila), $filas);

        $censo = $this->buscarEnCenso($analizadas);
        $lotes = $this->lotesPorNombre($analizadas);

        $nuevas = [];
        foreach ($analizadas as $fila) {
            if ($fila->codigo !== null && isset($censo[$fila->codigo])) {
                $fila->omitir();
            } else {
                $nuevas[] = $fila;
            }
        }

        foreach ($nuevas as $fila) {
            $this->validarReglas($fila);
        }

        $this->comprobarRepetidos($nuevas);
        $this->resolverProgenitores($nuevas, $censo);
        $this->comprobarCirculos($nuevas);
        $this->comprobarLotes($nuevas, $lotes);

        return $analizadas;
    }

    /**
     * @param  array<int, FilaCarga>  $filas
     * @return array<string, int>
     */
    public static function resumen(array $filas): array
    {
        $contar = fn (callable $condicion) => count(array_filter($filas, $condicion));
        $nueva = fn (FilaCarga $f) => $f->resultado() === FilaCarga::NUEVA;

        return [
            'total' => count($filas),
            'nuevas' => $contar($nueva),
            'activas' => $contar(fn (FilaCarga $f) => $nueva($f) && ! $f->esHistorica()),
            'bajas' => $contar(fn (FilaCarga $f) => $nueva($f) && $f->esHistorica()),
            'ya_existen' => $contar(fn (FilaCarga $f) => $f->resultado() === FilaCarga::YA_EXISTE),
            'con_errores' => $contar(fn (FilaCarga $f) => $f->resultado() === FilaCarga::ERROR),
        ];
    }

    // --- 1. Interpretar ------------------------------------------------------

    /**
     * @param  array<string, mixed>  $datos
     */
    private function interpretar(array $datos): FilaCarga
    {
        $fila = new FilaCarga(
            (int) $datos['fila'],
            strtolower((string) $datos['id']),
            strtolower((string) $datos['baja_id']),
        );

        // Celdas por su columna (los títulos desconocidos se ignoran).
        $celdas = [];
        foreach ($datos['celdas'] ?? [] as $titulo => $valor) {
            $columna = Columnas::reconocer((string) $titulo);
            if ($columna !== null) {
                $celdas[$columna] = Interprete::texto($valor);
            }
        }

        // Traduce una celda; si no se entiende, error en su columna y null.
        $leer = function (string $columna, callable $traducir) use ($fila, $celdas) {
            try {
                return $traducir($celdas[$columna] ?? null);
            } catch (ValorNoValido $e) {
                $fila->error($columna, $e->getMessage());

                return null;
            }
        };

        $nacimiento = $leer(Columnas::NACIMIENTO, Interprete::fecha(...));
        $compra = $leer(Columnas::COMPRA, Interprete::fecha(...));

        $fila->animal = ReglasAnimal::normalizar([
            'id' => $fila->id,
            'codigo_oficial' => $celdas[Columnas::CROTAL] ?? null,
            'tipo_electronico' => $leer(Columnas::IDENTIFICADOR, Interprete::tipoElectronico(...)),
            'nombre_o_numero' => $celdas[Columnas::NOMBRE] ?? null,
            'sexo' => $leer(Columnas::SEXO, Interprete::sexo(...)),
            'reproductor' => $leer(Columnas::REPRODUCTOR, Interprete::reproductor(...)) ?? false,
            'raza' => $celdas[Columnas::RAZA] ?? null,
            // Nacimiento vacío: no se sabe. Mal escrito: ya tiene su error.
            'precision_nacimiento' => $nacimiento[1]->value
                ?? ($fila->tieneErrorEn(Columnas::NACIMIENTO) ? null : 'desconocida'),
            'fecha_nacimiento' => $nacimiento[0] ?? null,
            'origen' => $leer(Columnas::ORIGEN, Interprete::origen(...)),
            'fecha_compra' => $compra[0] ?? null,
            'precision_compra' => $compra[1]->value ?? null,
            'procedencia' => $celdas[Columnas::PROCEDENCIA] ?? null,
            'notas' => $celdas[Columnas::NOTAS] ?? null,
        ]);

        $codigo = $fila->animal['codigo_oficial'];
        $fila->codigo = is_string($codigo) && preg_match(self::FORMATO_CROTAL, $codigo) ? $codigo : null;
        $fila->crotalMadre = Animal::normalizarCodigo($celdas[Columnas::MADRE] ?? null);
        $fila->crotalPadre = Animal::normalizarCodigo($celdas[Columnas::PADRE] ?? null);
        $fila->nombreLote = $celdas[Columnas::LOTE] ?? null;

        // Con algo en cualquier columna de la baja, es un alta histórica.
        $esHistorica = array_filter(Columnas::DE_BAJA, fn (string $c) => ($celdas[$c] ?? null) !== null) !== [];
        if ($esHistorica) {
            $fechaBaja = $leer(Columnas::FECHA_BAJA, Interprete::fecha(...));
            $fila->baja = ReglasBaja::normalizar([
                'id' => $fila->bajaId,
                'motivo' => $leer(Columnas::MOTIVO_BAJA, Interprete::motivoBaja(...)),
                'fecha' => $fechaBaja[0] ?? null,
                'precision_fecha' => $fechaBaja[1]->value ?? null,
                'causa' => $leer(Columnas::CAUSA, Interprete::causaMuerte(...)),
                'detalle' => $celdas[Columnas::DETALLE_BAJA] ?? null,
            ]);
        }

        return $fila;
    }

    // --- 2. Censo y lotes, de una vez -------------------------------------------

    /**
     * Animales del censo que tienen alguno de los crotales del archivo: el de
     * cada fila (para saber si ya existe) y los de las madres y padres (para
     * resolverlos). Todos juntos y sin repetir, en tandas de TANDA crotales.
     *
     * @param  array<int, FilaCarga>  $filas
     * @return array<string, array{id: string, sexo: string}> crotal → animal
     */
    private function buscarEnCenso(array $filas): array
    {
        $crotales = [];
        foreach ($filas as $fila) {
            foreach ([$fila->codigo, $fila->crotalMadre, $fila->crotalPadre] as $crotal) {
                if ($crotal !== null && preg_match(self::FORMATO_CROTAL, $crotal)) {
                    $crotales[$crotal] = true;
                }
            }
        }

        $encontrados = [];
        foreach (array_chunk(array_keys($crotales), self::TANDA) as $tanda) {
            // toBase(): filas sencillas en lugar de modelos, que es más
            // ligero y basta para saber el identificador y el sexo.
            $animales = Animal::query()->toBase()
                ->whereIn('codigo_oficial', $tanda)
                ->get(['id', 'codigo_oficial', 'sexo']);

            foreach ($animales as $animal) {
                $encontrados[$animal->codigo_oficial] = ['id' => $animal->id, 'sexo' => $animal->sexo];
            }
        }

        return $encontrados;
    }

    /**
     * Lotes por su nombre normalizado y en minúsculas, con una sola consulta
     * (son pocos), o ninguna si ninguna fila indica lote.
     *
     * @param  array<int, FilaCarga>  $filas
     * @return array<string, Lote>
     */
    private function lotesPorNombre(array $filas): array
    {
        $conLote = array_filter($filas, fn (FilaCarga $f) => $f->nombreLote !== null);
        if ($conLote === []) {
            return [];
        }

        return Lote::query()->get(['id', 'nombre', 'estado'])
            ->keyBy(fn (Lote $lote) => self::claveLote($lote->nombre))
            ->all();
    }

    private static function claveLote(string $nombre): string
    {
        return mb_strtolower(Lote::normalizarNombre($nombre));
    }

    // --- 4. Validar y comprobar las filas nuevas ----------------------------------

    /**
     * Mismas reglas que el alta a mano: ReglasAnimal y, en las altas
     * históricas, ReglasBaja. Los errores se pasan a la columna de su campo.
     */
    private function validarReglas(FilaCarga $fila): void
    {
        $reglasAnimal = new ReglasAnimal(! $fila->esHistorica());
        $datos = $fila->animal;
        $reglas = $reglasAnimal->reglas();
        $mensajes = $reglasAnimal->mensajes();

        $reglasBaja = null;
        if ($fila->esHistorica()) {
            $reglasBaja = new ReglasBaja('baja.');
            $datos['baja'] = $fila->baja;
            $reglas = [...$reglas, ...$reglasBaja->reglas()];
            $mensajes = [...$reglasBaja->mensajes(), ...$mensajes];
        }

        $validador = Validator::make($datos, $reglas, $mensajes, $reglasAnimal->atributos());
        $validador->after(fn (Validador $v) => $reglasAnimal->comprobarReproductor($v));
        $validador->after(fn (Validador $v) => $reglasAnimal->comprobarOrden($v));
        if ($reglasBaja !== null) {
            $validador->after(fn (Validador $v) => $reglasBaja->comprobarOrden(
                $v,
                ReglasAnimal::fechaNacimiento($v),
                ReglasAnimal::fechaCompra($v),
            ));
        }
        $validador->passes();

        // Una columna con un valor que no se entendió ya tiene su error (por
        // ejemplo, "Escribe Hembra o Macho"); el de la validación ("Elige el
        // sexo") solo lo repetiría.
        $yaConError = array_keys($fila->errores());
        $dePrecision = [];

        foreach ($validador->errors()->messages() as $campo => $textos) {
            $columna = Columnas::deCampo($campo);
            if (in_array($columna, $yaConError, true)) {
                continue;
            }
            if (Columnas::esPrecision($campo)) {
                $dePrecision[] = [$columna, $textos];

                continue;
            }
            foreach ($textos as $texto) {
                $fila->error($columna, $texto);
            }
        }

        // "Elige qué se sabe de la fecha…" solo si la fecha no tiene ya otro
        // error ("Indica la fecha de baja" ya dice lo que falta).
        foreach ($dePrecision as [$columna, $textos]) {
            if (! $fila->tieneErrorEn($columna)) {
                foreach ($textos as $texto) {
                    $fila->error($columna, $texto);
                }
            }
        }
    }

    /**
     * Un mismo crotal en varias filas nuevas: error en todas, porque no se
     * sabe cuál es la buena.
     *
     * @param  array<int, FilaCarga>  $filas
     */
    private function comprobarRepetidos(array $filas): void
    {
        $porCrotal = [];
        foreach ($filas as $fila) {
            if ($fila->codigo !== null) {
                $porCrotal[$fila->codigo][] = $fila;
            }
        }

        foreach ($porCrotal as $repetidas) {
            if (count($repetidas) < 2) {
                continue;
            }
            foreach ($repetidas as $fila) {
                $otras = array_map(
                    fn (FilaCarga $f) => $f->numero,
                    array_filter($repetidas, fn (FilaCarga $f) => $f !== $fila),
                );
                $fila->error(Columnas::CROTAL, count($otras) === 1
                    ? 'Este crotal se repite en la fila '.reset($otras).'.'
                    : 'Este crotal se repite en las filas '.self::enumerar($otras).'.');
            }
        }
    }

    /**
     * Madre y padre por su crotal: en cualquier fila nueva del archivo
     * (también una posterior a la de la cría) o en el censo, en cualquier
     * estado. Se comprueba su sexo con los mismos mensajes que el alta a mano.
     *
     * @param  array<int, FilaCarga>  $filas
     * @param  array<string, array{id: string, sexo: string}>  $censo
     */
    private function resolverProgenitores(array $filas, array $censo): void
    {
        // Índice de las filas nuevas por crotal, hecho antes de mirar ninguna:
        // así el orden de las filas no importa.
        $enArchivo = [];
        foreach ($filas as $fila) {
            if ($fila->codigo !== null) {
                $enArchivo[$fila->codigo] ??= $fila;
            }
        }

        foreach ($filas as $fila) {
            $fila->madreId = $this->progenitor($fila, $fila->crotalMadre, true, $enArchivo, $censo);
            $fila->padreId = $this->progenitor($fila, $fila->crotalPadre, false, $enArchivo, $censo);
        }
    }

    /**
     * Identificador de la madre (o del padre), o null si no se indica o hay
     * un error (que se anota en su columna).
     *
     * @param  array<string, FilaCarga>  $enArchivo
     * @param  array<string, array{id: string, sexo: string}>  $censo
     */
    private function progenitor(FilaCarga $fila, ?string $crotal, bool $esMadre, array $enArchivo, array $censo): ?string
    {
        if ($crotal === null) {
            return null;
        }

        $columna = $esMadre ? Columnas::MADRE : Columnas::PADRE;
        $quien = $esMadre ? 'La madre' : 'El padre';

        if (! preg_match(self::FORMATO_CROTAL, $crotal)) {
            $fila->error($columna, 'El crotal '.($esMadre ? 'de la madre' : 'del padre').' debe ser ES seguido de 12 dígitos.');

            return null;
        }

        if ($crotal === $fila->codigo) {
            $fila->error($columna, $esMadre ? 'Un animal no puede ser su propia madre.' : 'Un animal no puede ser su propio padre.');

            return null;
        }

        if (isset($enArchivo[$crotal])) {
            $id = $enArchivo[$crotal]->id;
            // Si su sexo está mal escrito, el error ya está en su fila.
            $sexo = $enArchivo[$crotal]->animal['sexo'] ?? null;
        } elseif (isset($censo[$crotal])) {
            ['id' => $id, 'sexo' => $sexo] = $censo[$crotal];
        } else {
            $fila->error($columna, "{$quien} no está en el censo ni en el archivo.");

            return null;
        }

        $esperado = $esMadre ? Sexo::Hembra : Sexo::Macho;
        if ($sexo !== null && $sexo !== $esperado->value) {
            $fila->error($columna, $esMadre ? 'La madre tiene que ser una hembra.' : 'El padre tiene que ser un macho.');

            return null;
        }

        return $id;
    }

    /**
     * Genealogía en círculo dentro del archivo (A es madre de B y B es madre
     * de A, o un círculo más largo): error en las filas del círculo, en la
     * columna (Madre o Padre) que lo cierra.
     *
     * Se recorre el "árbol" de cada fila hacia sus madres y padres sin usar
     * recursión (una cadena de 2000 generaciones agotaría la pila). Una fila
     * que se vuelve a encontrar mientras aún se recorre su descendencia es un
     * círculo.
     *
     * @param  array<int, FilaCarga>  $filas
     */
    private function comprobarCirculos(array $filas): void
    {
        $porId = [];
        foreach ($filas as $fila) {
            $porId[$fila->id] = $fila;
        }

        // Madre y padre que son otra fila del archivo.
        $siguientes = fn (FilaCarga $f) => array_values(array_filter(
            [$f->madreId, $f->padreId],
            fn (?string $id) => $id !== null && isset($porId[$id]),
        ));

        $estado = []; // id → 1: se está recorriendo; 2: terminado
        foreach ($porId as $id => $inicio) {
            if (isset($estado[$id])) {
                continue;
            }

            $estado[$id] = 1;
            $pila = [[$inicio, 0]];
            $camino = [$id];

            while ($pila !== []) {
                $ultimo = count($pila) - 1;
                [$actual, $siguiente] = $pila[$ultimo];
                $destinos = $siguientes($actual);

                if ($siguiente >= count($destinos)) {
                    $estado[$actual->id] = 2;
                    array_pop($pila);
                    array_pop($camino);

                    continue;
                }

                $pila[$ultimo][1]++;
                $destino = $destinos[$siguiente];

                if (($estado[$destino] ?? 0) === 1) {
                    $ciclo = array_slice($camino, array_search($destino, $camino, true));
                    $this->marcarCirculo(array_map(fn (string $c) => $porId[$c], $ciclo));
                } elseif (! isset($estado[$destino])) {
                    $estado[$destino] = 1;
                    $pila[] = [$porId[$destino], 0];
                    $camino[] = $destino;
                }
            }
        }
    }

    /**
     * @param  array<int, FilaCarga>  $ciclo  filas en orden: cada una es cría de la siguiente,
     *                                        y la última, de la primera
     */
    private function marcarCirculo(array $ciclo): void
    {
        $numeros = array_map(fn (FilaCarga $f) => $f->numero, $ciclo);
        sort($numeros);
        $mensaje = 'La genealogía forma un círculo entre las filas '.self::enumerar($numeros).'.';

        foreach ($ciclo as $i => $fila) {
            $progenitor = $ciclo[($i + 1) % count($ciclo)];
            $fila->error($fila->madreId === $progenitor->id ? Columnas::MADRE : Columnas::PADRE, $mensaje);
        }
    }

    /**
     * El lote, por su nombre (sin distinguir mayúsculas ni espacios
     * sobrantes), tiene que existir y estar activo, y solo los animales que
     * siguen en el rebaño pueden llevarlo.
     *
     * @param  array<int, FilaCarga>  $filas
     * @param  array<string, Lote>  $lotes
     */
    private function comprobarLotes(array $filas, array $lotes): void
    {
        foreach ($filas as $fila) {
            if ($fila->nombreLote === null) {
                continue;
            }

            if ($fila->esHistorica()) {
                $fila->error(Columnas::LOTE, 'Un animal que ya no está en el rebaño no se puede poner en un lote.');

                continue;
            }

            $lote = $lotes[self::claveLote($fila->nombreLote)] ?? null;

            if ($lote === null) {
                $fila->error(Columnas::LOTE, 'No hay ningún lote con ese nombre.');
            } elseif (! $lote->estaActivo()) {
                $fila->error(Columnas::LOTE, 'Ese lote está archivado.');
            } else {
                $fila->loteId = $lote->id;
            }
        }
    }

    /**
     * [4, 9, 12] → "4, 9 y 12".
     *
     * @param  array<int, int>  $numeros
     */
    private static function enumerar(array $numeros): string
    {
        $numeros = array_values($numeros);
        $ultimo = array_pop($numeros);

        return $numeros === [] ? (string) $ultimo : implode(', ', $numeros).' y '.$ultimo;
    }
}
