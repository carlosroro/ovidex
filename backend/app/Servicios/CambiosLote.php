<?php

namespace App\Servicios;

use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Enums\TipoActividad;
use App\Exceptions\CambioLoteNoPermitido;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Único sitio donde cambia el lote de un animal o el estado de un lote.
 *
 * Lo usan el movimiento en bloque, el alta y la edición de un animal y el
 * seeder. Así, cada cambio de lote guarda siempre su movimiento en el
 * historial y se comprueban siempre las mismas reglas.
 *
 * Por qué se bloquean filas ("SELECT … FOR UPDATE", lockForUpdate()):
 * dos personas pueden actuar a la vez, por ejemplo una archiva el lote A
 * mientras la otra mueve animales a él. Mover y archivar bloquean primero la
 * fila del lote, así que la segunda operación espera a que termine la primera
 * y después ve el estado ya cambiado. Nunca queda un lote archivado con
 * animales activos.
 * (SQLite, que se usa en las pruebas, ignora los bloqueos; MariaDB sí los
 * aplica.)
 *
 * Actividad: mover(), archivar() y reactivar() dejan su entrada. Cuando mover
 * es solo una parte de otra operación (un alta, una edición, una carga…) se usa
 * aplicarMovimiento(), que no la deja: la registra quien hace la operación.
 */
class CambiosLote
{
    public function __construct(private readonly RegistroActividad $registro) {}

    /**
     * Mueve unos animales a un lote, o los saca de su lote si $destino es
     * null, como operación propia: deja una entrada en la actividad, sean
     * cuantos sean los animales, o ninguna si no cambia ninguno.
     *
     * Parámetros y excepciones, como en aplicarMovimiento().
     *
     * @param  array<int, string>  $idsAnimales
     * @return int número de animales que han cambiado de lote
     */
    public function mover(array $idsAnimales, ?Lote $destino, ?User $usuario, string $operacionId): int
    {
        return DB::transaction(function () use ($idsAnimales, $destino, $usuario, $operacionId) {
            $movidos = $this->aplicarMovimiento($idsAnimales, $destino, $usuario, $operacionId);

            if ($movidos->isNotEmpty()) {
                $this->registrarMovimiento($movidos, $destino, $usuario, $operacionId);
            }

            return $movidos->count();
        });
    }

    /**
     * Lo mismo que mover(), pero SIN dejar entrada en la actividad: para
     * usarlo dentro de otra operación, que ya deja la suya.
     *
     * Todo o nada: se hace dentro de una transacción. Si algo falla (una
     * regla o una escritura), se deshace todo y no queda ningún animal movido
     * ni ningún movimiento guardado.
     *
     * Los animales que ya están en el destino no cambian ni generan
     * movimiento.
     *
     * @param  array<int, string>  $idsAnimales  UUID de los animales
     * @param  User|null  $usuario  quién lo hace; null solo cuando no hay un
     *                              usuario (el seeder sin usuarios de prueba)
     * @param  string  $operacionId  UUID que agrupa los movimientos de esta
     *                               operación
     * @return Collection<int, Animal> los que han cambiado, con el lote en el
     *                                 que estaban ANTES
     *
     * @throws CambioLoteNoPermitido si el destino está archivado o algún
     *                               animal no existe o está de baja
     */
    public function aplicarMovimiento(array $idsAnimales, ?Lote $destino, ?User $usuario, string $operacionId): Collection
    {
        return DB::transaction(function () use ($idsAnimales, $destino, $usuario, $operacionId) {
            // 1. Primero el lote, siempre en el mismo orden que archivar(): así
            //    dos operaciones a la vez no se bloquean la una a la otra.
            $idDestino = $destino === null ? null : $this->bloquearDestino($destino)->id;

            // 2. Los animales, leídos de nuevo y bloqueados: su lote y su
            //    estado son los de este momento, no los de la validación.
            //    Ordenados por id para bloquearlos siempre en el mismo orden.
            $ids = array_values(array_unique($idsAnimales));
            $animales = Animal::whereKey($ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'lote_id', 'estado']);

            if ($animales->count() !== count($ids)) {
                throw CambioLoteNoPermitido::animalInexistente();
            }

            if ($animales->contains(fn (Animal $animal) => $animal->estado !== EstadoAnimal::Activa)) {
                throw CambioLoteNoPermitido::animalDeBaja();
            }

            // 3. Solo los que cambian de verdad.
            $cambian = $animales->filter(fn (Animal $animal) => $animal->lote_id !== $idDestino);

            if ($cambian->isEmpty()) {
                return $cambian;
            }

            // 4. Historial: todas las filas en una sola consulta. insert() no
            //    pasa por el modelo, así que el id y las fechas se ponen aquí.
            $ahora = now();

            MovimientoLote::insert($cambian->map(fn (Animal $animal) => [
                'id' => (string) Str::uuid7(),
                'operacion_id' => $operacionId,
                'animal_id' => $animal->id,
                'lote_origen_id' => $animal->lote_id,
                'lote_destino_id' => $idDestino,
                'movido_el' => $ahora,
                'creado_por' => $usuario?->id,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ])->values()->all());

            // 5. Los animales, también en una sola consulta. El update() de
            //    Eloquent actualiza además updated_at.
            Animal::whereKey($cambian->modelKeys())->update([
                'lote_id' => $idDestino,
                'modificado_por' => $usuario?->id,
            ]);

            return $cambian;
        });
    }

    /**
     * La entrada de un movimiento: de un solo animal, enlaza con su ficha; de
     * varios, con el lote de destino. El lote de origen solo consta si todos
     * salen del mismo.
     *
     * @param  Collection<int, Animal>  $movidos  con el lote de antes
     */
    private function registrarMovimiento(Collection $movidos, ?Lote $destino, ?User $usuario, string $operacionId): void
    {
        $origenes = $movidos->pluck('lote_id')->unique();
        $origen = $origenes->count() === 1 ? $origenes->first() : null;

        $this->registro->registrar(
            TipoActividad::AnimalesMovidos,
            $usuario,
            $movidos->count() === 1 ? $movidos->first() : $destino,
            [
                'cantidad' => $movidos->count(),
                'lote_destino_id' => $destino?->id,
                ...($origen === null ? [] : ['lote_origen_id' => $origen]),
            ],
            $operacionId,
        );
    }

    /**
     * Archiva un lote si no tiene animales activos. Si ya estaba archivado,
     * no hace nada.
     *
     * @return Lote el lote con su estado actual
     *
     * @throws CambioLoteNoPermitido si tiene animales activos
     */
    public function archivar(Lote $lote, User $usuario): Lote
    {
        return DB::transaction(function () use ($lote, $usuario) {
            $bloqueado = $this->bloquear($lote);

            if ($bloqueado->estado === EstadoLote::Archivado) {
                return $bloqueado;
            }

            // Mientras la fila del lote está bloqueada, nadie puede mover
            // animales a este lote (mover() espera), así que este recuento
            // no cambia hasta que termine la transacción.
            $tieneActivos = $bloqueado->animales()
                ->where('estado', EstadoAnimal::Activa)
                ->exists();

            if ($tieneActivos) {
                throw CambioLoteNoPermitido::loteConAnimales();
            }

            return $this->cambiarEstado($bloqueado, EstadoLote::Archivado, $usuario);
        });
    }

    /**
     * Vuelve a dejar activo un lote archivado. Si ya estaba activo, no hace
     * nada.
     *
     * @return Lote el lote con su estado actual
     */
    public function reactivar(Lote $lote, User $usuario): Lote
    {
        return DB::transaction(function () use ($lote, $usuario) {
            $bloqueado = $this->bloquear($lote);

            if ($bloqueado->estado === EstadoLote::Activo) {
                return $bloqueado;
            }

            return $this->cambiarEstado($bloqueado, EstadoLote::Activo, $usuario);
        });
    }

    /**
     * Lee de nuevo el lote de destino bloqueando su fila, y comprueba que
     * sigue activo.
     */
    private function bloquearDestino(Lote $destino): Lote
    {
        $bloqueado = $this->bloquear($destino);

        if (! $bloqueado->estaActivo()) {
            throw CambioLoteNoPermitido::loteArchivado();
        }

        return $bloqueado;
    }

    /**
     * Lee de nuevo un lote bloqueando su fila hasta el final de la
     * transacción. Los lotes no se borran, así que siempre existe.
     */
    private function bloquear(Lote $lote): Lote
    {
        return Lote::whereKey($lote->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Cambia el estado y lo registra. Solo se llama si de verdad cambia.
     */
    private function cambiarEstado(Lote $lote, EstadoLote $estado, User $usuario): Lote
    {
        $lote->estado = $estado;
        $lote->modificado_por = $usuario->id;
        $lote->save();

        $this->registro->registrar(
            $estado === EstadoLote::Archivado ? TipoActividad::LoteArchivado : TipoActividad::LoteReactivado,
            $usuario,
            $lote,
        );

        return $lote;
    }
}
