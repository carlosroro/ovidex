<?php

namespace App\Servicios;

use App\Enums\EstadoAnimal;
use App\Enums\PrecisionFecha;
use App\Enums\TipoActividad;
use App\Exceptions\BajaNoPermitida;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\User;
use App\Utilidades\Cambios;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Único sitio donde se dan de baja animales y donde cambia su estado.
 *
 * "Estar de baja" se guarda en dos sitios: animales.estado y una baja
 * vigente en la tabla bajas. Para que nunca se contradigan, este servicio
 * cambia SIEMPRE los dos a la vez, dentro de una transacción: si algo falla
 * a mitad, la base de datos deshace los dos cambios.
 *
 * Bloqueos (lockForUpdate): igual que en CambiosLote, para que dos personas
 * actuando a la vez no dejen datos incoherentes. Cuando hay que bloquear un
 * lote y un animal, siempre en este orden: primero el lote y después el
 * animal, el mismo que usa CambiosLote. Si dos operaciones bloquearan las
 * mismas filas en orden contrario, cada una podría quedarse esperando a la
 * otra (un "deadlock") y la base de datos cancelaría una de ellas.
 * (SQLite, que se usa en las pruebas, ignora los bloqueos; MariaDB sí los
 * aplica.)
 */
class Bajas
{
    public function __construct(
        private readonly CambiosLote $cambiosLote,
        private readonly RegistroActividad $registro,
    ) {}

    /**
     * Da de baja un animal activo. El animal conserva su lote (como dato
     * histórico: ya no cuenta en los recuentos ni impide archivar el lote).
     *
     * @param  array<string, mixed>  $datos  id (opcional), motivo, fecha,
     *                                       precision_fecha, causa y detalle,
     *                                       ya validados
     *
     * @throws BajaNoPermitida si el animal no existe o ya está de baja
     */
    public function darDeBaja(Animal $animal, array $datos, ?User $usuario): Baja
    {
        return DB::transaction(function () use ($animal, $datos, $usuario) {
            // Se lee de nuevo bloqueando su fila: si otra persona lo está
            // dando de baja a la vez, esta operación espera a que termine y
            // después ve el estado ya cambiado.
            $bloqueado = $this->bloquearAnimal($animal->id);

            if ($bloqueado === null) {
                throw BajaNoPermitida::animalInexistente();
            }

            if ($bloqueado->estado !== EstadoAnimal::Activa) {
                throw BajaNoPermitida::animalYaDeBaja();
            }

            $baja = $this->crearBaja($bloqueado, $datos, $usuario);

            $bloqueado->estado = EstadoAnimal::Baja;
            $bloqueado->modificado_por = $usuario?->id;
            $bloqueado->save();

            // Se copian los datos: si después se corrige la baja, esta entrada
            // tiene que seguir contando lo que se hizo ahora.
            $this->registro->registrar(
                TipoActividad::Baja,
                $usuario,
                $bloqueado,
                [
                    'motivo' => $baja->motivo->value,
                    'fecha' => $baja->fecha->toDateString(),
                    'precision_fecha' => $baja->precision_fecha->value,
                    'causa' => $baja->causa?->value,
                ],
                $baja->id,
            );

            return $baja;
        });
    }

    /**
     * Alta histórica: guarda un animal que ya no está en el rebaño junto con
     * su baja. El animal llega sin guardar (con sus datos y su auditoría ya
     * puestos) y aquí se guarda ya de baja, en la misma transacción que la
     * baja: o se guardan los dos o ninguno.
     *
     * No deja entrada en la actividad: la deja quien la usa (el alta a mano o
     * la carga desde una hoja de cálculo), porque es parte de su operación.
     *
     * @param  array<string, mixed>  $datosBaja  como en darDeBaja()
     */
    public function registrarHistorica(Animal $animal, array $datosBaja, ?User $usuario): Baja
    {
        if ($animal->exists) {
            throw new LogicException('El alta histórica es solo para animales nuevos.');
        }

        return DB::transaction(function () use ($animal, $datosBaja, $usuario) {
            $animal->estado = EstadoAnimal::Baja;
            $animal->save();

            return $this->crearBaja($animal, $datosBaja, $usuario);
        });
    }

    /**
     * Bloquea una baja y su animal y los lee de nuevo, para corregirla. Hay
     * que llamarlo lo primero dentro de una transacción.
     *
     * El animal también, porque la fecha de la baja se comprueba con su
     * nacimiento y su compra, que otra persona podría estar editando. En el
     * mismo orden que anular(): primero el animal y después la baja.
     *
     * @throws BajaNoPermitida si la baja está anulada
     */
    public function bloquearParaCorregir(Baja $baja): Baja
    {
        // La baja no cambia nunca de animal: vale el que ya se ha leído.
        $animal = $this->bloquearAnimal($baja->animal_id);
        $bloqueada = Baja::whereKey($baja->id)->lockForUpdate()->firstOrFail();

        if (! $bloqueada->estaVigente()) {
            throw BajaNoPermitida::bajaAnulada();
        }

        return $bloqueada->setRelation('animal', $animal);
    }

    /**
     * Corrige los datos de una baja vigente (motivo, fecha, precisión, causa
     * y detalle). El animal y el estado no cambian.
     *
     * @param  array<string, mixed>  $datos  ya validados
     *
     * @throws BajaNoPermitida si la baja está anulada
     */
    public function corregir(Baja $baja, array $datos, ?User $usuario): Baja
    {
        return DB::transaction(function () use ($baja, $datos, $usuario) {
            // Bloqueada: si otra persona la está anulando a la vez, se espera
            // y después se ve que ya está anulada.
            $bloqueada = $this->bloquearParaCorregir($baja);
            $antes = clone $bloqueada;

            // El id de la baja no cambia nunca.
            $bloqueada->fill($this->normalizar(collect($datos)->except('id')->all()));

            if ($bloqueada->isDirty()) {
                $bloqueada->modificado_por = $usuario?->id;
                $bloqueada->save();

                $this->registro->registrar(
                    TipoActividad::BajaCorregida,
                    $usuario,
                    $bloqueada->animal,
                    ['baja_id' => $bloqueada->id, 'cambios' => Cambios::entre($antes, $bloqueada)],
                );
            }

            return $bloqueada;
        });
    }

    /**
     * Anula una baja: la baja se conserva marcada como anulada y el animal
     * vuelve a estar activo.
     *
     * - Si el animal está en un lote activo (o no tiene lote), lo conserva.
     * - Si su lote está archivado, sale del lote (con su movimiento en el
     *   historial): un lote archivado no puede tener animales activos.
     *
     * Anular una baja ya anulada no hace nada (en la fase sin conexión, una
     * petición repetida no debe dar error).
     *
     * @return Baja la baja con su estado actual
     */
    public function anular(Baja $baja, ?User $usuario): Baja
    {
        // Hay que bloquear el lote antes que el animal (ver el orden de los
        // bloqueos arriba), así que primero hay que saber cuál es su lote.
        //
        // Se lee ANTES de abrir la transacción, sin bloquear. Si se leyera
        // dentro, esta lectura "congelaría" la vista de los datos de la
        // transacción (en MariaDB, la primera lectura normal fija lo que la
        // transacción ve), y si otra persona archivara el lote justo antes
        // de que consiguiéramos bloquearlo, MariaDB respondería con el error
        // 1020 ("el registro ha cambiado desde que se leyó") en lugar de
        // dejarnos seguir con el lote ya archivado. Así, lo primero que se
        // hace dentro de la transacción es bloquear.
        //
        // Un animal de baja no puede cambiar de lote, así que no cambia
        // entre esta lectura y el bloqueo; aun así, se comprueba después.
        $loteLeido = Animal::whereKey($baja->animal_id)->value('lote_id');

        return DB::transaction(function () use ($baja, $usuario, $loteLeido) {
            // 1. El lote. Mientras esta fila esté bloqueada, nadie puede
            //    archivar el lote: si alguien lo intenta a la vez, espera y
            //    después cuenta al animal ya activo. Y si alguien lo estaba
            //    archivando, aquí se espera y después se ve archivado.
            $lote = $this->bloquearLote($loteLeido);

            // 2. El animal y la baja, bloqueados y leídos de nuevo.
            $animal = $this->bloquearAnimal($baja->animal_id);
            $bloqueada = Baja::whereKey($baja->id)->lockForUpdate()->firstOrFail();

            if (! $bloqueada->estaVigente()) {
                return $bloqueada;
            }

            // No debería pasar (un animal de baja no cambia de lote), pero si
            // el lote ha cambiado desde la lectura de arriba, se bloquea el
            // que tiene ahora, para decidir con su estado real.
            if ($animal->lote_id !== $lote?->id) {
                $lote = $this->bloquearLote($animal->lote_id);
            }

            // 3. La baja queda guardada como anulada.
            $bloqueada->anulada_el = now();
            $bloqueada->anulada_por = $usuario?->id;
            $bloqueada->save();

            // 4. El animal vuelve a estar activo.
            $animal->estado = EstadoAnimal::Activa;
            $animal->modificado_por = $usuario?->id;
            $animal->save();

            // 5. Si su lote está archivado, sale de él. Se hace después de
            //    reactivarlo porque CambiosLote solo mueve animales activos.
            $saleDelLote = $lote !== null && ! $lote->estaActivo();

            if ($saleDelLote) {
                $this->cambiosLote->aplicarMovimiento([$animal->id], null, $usuario, (string) Str::uuid());
            }

            // 6. Una sola entrada: la salida del lote es parte de la anulación.
            $this->registro->registrar(
                TipoActividad::BajaAnulada,
                $usuario,
                $animal,
                $saleDelLote ? ['lote_id' => $lote->id] : [],
                $bloqueada->id,
            );

            return $bloqueada;
        });
    }

    /**
     * Crea la baja de un animal con su auditoría.
     *
     * @param  array<string, mixed>  $datos
     */
    private function crearBaja(Animal $animal, array $datos, ?User $usuario): Baja
    {
        $baja = new Baja($this->normalizar($datos));
        $baja->animal_id = $animal->id;
        $baja->creado_por = $usuario?->id;
        $baja->modificado_por = $usuario?->id;
        $baja->save();

        return $baja;
    }

    /**
     * La fecha se guarda según su precisión (día 1 del mes o 1 de enero),
     * como el nacimiento. La validación ya lo hace; se repite aquí para que
     * también se cumpla cuando el servicio se usa sin pasar por la API (el
     * seeder).
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizar(array $datos): array
    {
        $precision = $datos['precision_fecha'] ?? null;
        $precision = is_string($precision) ? PrecisionFecha::tryFrom($precision) : $precision;

        if ($precision instanceof PrecisionFecha && array_key_exists('fecha', $datos)) {
            $datos['fecha'] = $precision->normalizar($datos['fecha']);
        }

        return $datos;
    }

    private function bloquearAnimal(string $id): ?Animal
    {
        return Animal::whereKey($id)->lockForUpdate()->first();
    }

    private function bloquearLote(?string $id): ?Lote
    {
        return $id === null ? null : Lote::whereKey($id)->lockForUpdate()->firstOrFail();
    }
}
