<?php

namespace App\Servicios;

use App\Models\Conteo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as ColeccionEloquent;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Único sitio donde se guardan conteos y se decide cuál vale.
 *
 * Los conteos solo se añaden, nunca se modifican. De los que haya de un mismo
 * lote y día, vale el que se contó más tarde según la hora del móvil, llegue
 * cuando llegue al servidor.
 */
class Conteos
{
    /**
     * Cuánto puede ir por delante la hora del móvil sin que se considere
     * adelantada: dos relojes nunca van exactamente iguales.
     */
    public const MARGEN_ADELANTO_SEGUNDOS = 120;

    /** Código de MariaDB: la fila ha cambiado desde que se leyó. */
    private const ERROR_REGISTRO_CAMBIADO = 1020;

    /** Lo que la API muestra de cada conteo: el nombre del lote y del autor. */
    private const RELACIONES = ['lote:id,nombre', 'creador:id,nombre'];

    /**
     * Guarda varios conteos: todos o ninguno.
     *
     * Reenviar la misma petición es seguro: los conteos que ya estaban
     * guardados se dan por buenos sin duplicarlos.
     *
     * @param  array<int, array<string, mixed>>  $datos  conteos ya validados;
     *                                                   contado_el es la hora local del móvil con su
     *                                                   desfase ("2026-01-11T00:30:00+01:00")
     * @return array{vigentes: Collection<int, Conteo>, nuevos: int} el conteo
     *                                                               que vale en cada lote y día enviados, y
     *                                                               cuántos se han guardado
     *
     * @throws ValidationException con la posición del conteo que no se admite
     */
    public function guardar(array $datos, User $usuario): array
    {
        try {
            $guardados = $this->guardarTodos($datos, $usuario);
        } catch (QueryException $e) {
            if (! $this->otraPeticionSeAdelanto($e)) {
                throw $e;
            }

            // La misma petición ha llegado dos veces a la vez y la otra ha
            // guardado antes el mismo UUID. Se repite una sola vez (dos
            // intentos en total): ahora ya encuentra esas filas y las trata
            // como un reenvío. Si también falla, el error sigue adelante: la
            // API responde 500, no queda nada guardado y el móvil puede
            // reenviar los mismos conteos sin peligro.
            $guardados = $this->guardarTodos($datos, $usuario);
        }

        // Se consulta después de guardar, por si a la vez ha llegado un conteo
        // de otra persona.
        $vigentes = $guardados
            ->unique(self::claveLoteYDia(...))
            ->map(fn (Conteo $conteo) => $this->vigente($conteo->lote_id, $conteo->fecha->toDateString()))
            ->values();

        return [
            'vigentes' => ColeccionEloquent::make($vigentes)->load(self::RELACIONES),
            'nuevos' => $guardados->filter(fn (Conteo $conteo) => $conteo->wasRecentlyCreated)->count(),
        ];
    }

    /**
     * ¿Ha fallado porque otra petición ha guardado el mismo UUID a la vez?
     *
     * Según el momento, la base de datos responde con la clave repetida o,
     * en MariaDB, con el error 1020 ("Record has changed since last read"):
     * esta transacción ya había mirado la tabla y no veía esa fila.
     */
    private function otraPeticionSeAdelanto(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || ($e->errorInfo[1] ?? null) === self::ERROR_REGISTRO_CAMBIADO;
    }

    /**
     * El conteo que vale en un lote y un día, o null si no se contó.
     */
    public function vigente(string $loteId, string $fecha): ?Conteo
    {
        return self::marcarVigentes($this->delLoteYDia($loteId, $fecha))
            ->first(fn (Conteo $conteo) => $conteo->vigente);
    }

    /**
     * Los conteos que valen entre dos días (incluidos), del día más reciente
     * al más antiguo y por nombre de lote.
     *
     * @return Collection<int, Conteo>
     */
    public function delPeriodo(string $desde, string $hasta): Collection
    {
        $conteos = $this->consulta()
            ->whereDate('conteos.fecha', '>=', $desde)
            ->whereDate('conteos.fecha', '<=', $hasta)
            ->get();

        return self::marcarVigentes($conteos)
            ->filter(fn (Conteo $conteo) => $conteo->vigente)
            ->values();
    }

    /**
     * Todos los conteos de un día, también los sustituidos: por nombre de
     * lote y, en cada lote, del último contado al primero.
     *
     * @return Collection<int, Conteo>
     */
    public function delDia(string $fecha): Collection
    {
        return self::marcarVigentes($this->consulta()->whereDate('conteos.fecha', $fecha)->get());
    }

    /**
     * Consulta con el lote y el autor de cada conteo, ya ordenada. El join es
     * solo para ordenar por el nombre del lote.
     *
     * @return Builder<Conteo>
     */
    private function consulta(): Builder
    {
        return Conteo::query()
            ->select('conteos.*')
            ->join('lotes', 'lotes.id', '=', 'conteos.lote_id')
            ->with(self::RELACIONES)
            ->orderByDesc('conteos.fecha')
            ->orderBy('lotes.nombre')
            ->orderByDesc('conteos.ordenado_el')
            ->orderByDesc('conteos.contado_el');
    }

    /**
     * Marca en cada lote y día cuál vale y a cuántos sustituye.
     *
     * @param  Collection<int, Conteo>  $conteos  de cualquier lote y día, pero
     *                                            con todos los de cada uno
     * @return Collection<int, Conteo> los mismos conteos
     */
    private static function marcarVigentes(Collection $conteos): Collection
    {
        foreach ($conteos->groupBy(self::claveLoteYDia(...)) as $delMismo) {
            $vigente = self::elegirVigente($delMismo);
            $vigente->vigente = true;
            $vigente->sustituidos = $delMismo->count() - 1;
        }

        return $conteos;
    }

    private static function claveLoteYDia(Conteo $conteo): string
    {
        return $conteo->lote_id.'|'.$conteo->fecha->toDateString();
    }

    /**
     * De varios conteos de un MISMO lote y día, el que vale: el de
     * ordenado_el más tarde; si empatan, el de contado_el más tarde y, si
     * también empatan, el de UUID mayor (arbitrario, pero siempre el mismo).
     *
     * Se compara en PHP y no con ORDER BY porque MariaDB ordena los UUID a su
     * manera. Así se elige igual aquí que en el móvil (fase sin conexión).
     *
     * @param  Collection<int, Conteo>  $conteos
     */
    public static function elegirVigente(Collection $conteos): ?Conteo
    {
        return $conteos->reduce(
            fn (?Conteo $mejor, Conteo $conteo) => $mejor === null || self::comparar($conteo, $mejor) > 0
                ? $conteo
                : $mejor,
        );
    }

    /**
     * Positivo si $a vale por encima de $b. "<=>" compara el primer elemento
     * de las listas y solo mira el siguiente si empatan.
     */
    private static function comparar(Conteo $a, Conteo $b): int
    {
        return [$a->ordenado_el->getTimestamp(), $a->contado_el->getTimestamp()]
            <=> [$b->ordenado_el->getTimestamp(), $b->contado_el->getTimestamp()]
            ?: strcmp($a->id, $b->id);
    }

    /**
     * @param  array<int, array<string, mixed>>  $datos
     * @return Collection<int, Conteo>
     */
    private function guardarTodos(array $datos, User $usuario): Collection
    {
        return DB::transaction(
            // Por orden de hora: un conteo y su corrección pueden venir juntos
            // y la corrección necesita que el primero ya esté guardado.
            // sortBy() conserva la posición original, que va en los errores.
            fn () => collect($datos)
                ->map(fn (array $conteo) => [
                    ...$conteo,
                    // Conserva el desfase horario del móvil. Sin fracciones de
                    // segundo, como se guarda en la base de datos.
                    'contado_el' => CarbonImmutable::parse($conteo['contado_el'])->startOfSecond(),
                ])
                ->sortBy(fn (array $conteo) => $conteo['contado_el']->getTimestamp())
                ->map(fn (array $conteo, int $posicion) => $this->guardarUno($conteo, $posicion, $usuario)),
        );
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function guardarUno(array $datos, int $posicion, User $usuario): Conteo
    {
        $existente = Conteo::find($datos['id']);

        if ($existente !== null) {
            return $this->mismoConteo($existente, $datos)
                ? $existente
                : throw $this->error($posicion, 'id', 'Ya existe otro conteo con ese identificador.');
        }

        /** @var CarbonImmutable $contadoEl */
        $contadoEl = $datos['contado_el'];
        $fecha = $datos['fecha'];

        // El día se lee en la hora LOCAL del móvil, antes de pasarla a UTC:
        // "2026-01-11T00:30:00+01:00" es del día 11, aunque en UTC sean las
        // 23:30 del día 10.
        $diaDelMovil = $contadoEl->toDateString();

        // Las fechas "AAAA-MM-DD" se pueden comparar como textos.
        if ($fecha > $diaDelMovil) {
            throw $this->error($posicion, 'fecha', 'La fecha del conteo no coincide con su hora.');
        }

        $ahora = CarbonImmutable::now()->startOfSecond();
        $adelantado = $contadoEl->greaterThan($ahora->addSeconds(self::MARGEN_ADELANTO_SEGUNDOS));

        if ($adelantado) {
            // Un conteo nunca se rechaza por la hora del móvil. Si su día aún
            // no ha llegado, va al de hoy: en un día futuro no se vería.
            $fecha = min($fecha, $ahora->setTimezone($contadoEl->getTimezone())->toDateString());
        }

        $anteriores = $this->delLoteYDia($datos['lote_id'], $fecha);

        // Fecha anterior al día en que se cuenta: es una corrección de un día
        // pasado.
        if ($datos['fecha'] < $diaDelMovil) {
            $corregido = self::elegirVigente($anteriores);

            if ($corregido !== null) {
                // Se compara con el censo de aquel día, no con el de ahora.
                $datos['adultos_esperados'] = $corregido->adultos_esperados;
                $datos['lotes_previstos'] = $corregido->lotes_previstos;
            } elseif (! $adelantado) {
                throw $this->error($posicion, 'fecha', 'Ese día no se contó este lote y ya no se puede añadir.');
            }
        }

        // En UTC: al guardar, Laravel escribe la hora tal cual, sin convertirla.
        $conteo = new Conteo([...$datos, 'fecha' => $fecha, 'contado_el' => $contadoEl->utc()]);
        $conteo->ordenado_el = $adelantado
            ? $this->ordenDeAdelantado($contadoEl, $ahora, $anteriores)
            : $contadoEl->utc();
        $conteo->creado_por = $usuario->id;
        $conteo->save();

        return $conteo;
    }

    /**
     * Momento con el que se ordena un conteo adelantado: la hora del servidor.
     *
     * Excepción: un conteo dentro del margen puede haber quedado hasta 2
     * minutos por delante del servidor. Si se hizo antes que este según la
     * hora del móvil, este no puede quedar detrás (sería, por ejemplo, su
     * corrección): se pone a su altura y desempata contado_el.
     *
     * @param  Collection<int, Conteo>  $anteriores  los del mismo lote y día
     */
    private function ordenDeAdelantado(CarbonImmutable $contadoEl, CarbonImmutable $ahora, Collection $anteriores): CarbonImmutable
    {
        return $anteriores
            ->filter(fn (Conteo $otro) => $otro->contado_el->lessThan($contadoEl))
            ->reduce(
                fn (CarbonImmutable $orden, Conteo $otro) => $orden->max($otro->ordenado_el),
                $ahora,
            )
            ->utc();
    }

    /**
     * ¿Es un reenvío del mismo conteo? No se comparan los esperados ni los
     * lotes previstos (en las correcciones de días pasados los pone el
     * servidor), ni la fecha si se pudo ajustar por la hora adelantada.
     *
     * @param  array<string, mixed>  $datos
     */
    private function mismoConteo(Conteo $guardado, array $datos): bool
    {
        return $guardado->lote_id === $datos['lote_id']
            && $guardado->contado_el->equalTo($datos['contado_el'])
            && $guardado->adultos === (int) $datos['adultos']
            && $guardado->corderos === (isset($datos['corderos']) ? (int) $datos['corderos'] : null)
            && ($guardado->fecha->toDateString() === $datos['fecha'] || $guardado->tieneHoraAdelantada());
    }

    /**
     * Todos los conteos de un lote en un día (suele haber uno). whereDate()
     * compara solo el día: SQLite, en las pruebas, guarda la fecha con hora.
     *
     * @return Collection<int, Conteo>
     */
    private function delLoteYDia(string $loteId, string $fecha): Collection
    {
        return Conteo::where('lote_id', $loteId)->whereDate('fecha', $fecha)->get();
    }

    private function error(int $posicion, string $campo, string $mensaje): ValidationException
    {
        return ValidationException::withMessages(["conteos.{$posicion}.{$campo}" => $mensaje]);
    }
}
