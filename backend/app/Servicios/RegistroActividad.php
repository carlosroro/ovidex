<?php

namespace App\Servicios;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\Foto;
use App\Models\User;
use App\Utilidades\HoraDelMovil;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Único sitio donde se guardan entradas de la actividad.
 *
 * Se llama desde cada servicio, DENTRO de su transacción: o se guardan la
 * operación y su entrada, o ninguna de las dos.
 */
class RegistroActividad
{
    /**
     * Registra una operación que ha cambiado algo. Los reenvíos y lo que no
     * cambia nada no se registran: eso lo sabe cada servicio.
     *
     * @param  Model|null  $ficha  animal, lote o material; null si no es de
     *                             una sola ficha
     * @param  array<string, mixed>  $datos  lo mínimo para contarla: valores y
     *                                       referencias, nunca frases
     * @param  string|null  $operacionId  UUID de la operación; null si no tiene
     *                                    uno propio (entonces se genera)
     * @param  DateTimeInterface|null  $hechaEl  hora del móvil, si la operación
     *                                           la envía; null es ahora
     * @param  DateTimeInterface|null  $ordenadaEl  hora con la que se ordena, si
     *                                              la operación ya la ha decidido
     *                                              (conteos y material): así las
     *                                              dos dicen lo mismo. Si no, se
     *                                              calcula con $hechaEl
     * @param  string|null  $tandaId  solo al borrar una foto: la tanda que tenía
     */
    public function registrar(
        TipoActividad $tipo,
        ?User $usuario,
        ?Model $ficha = null,
        array $datos = [],
        ?string $operacionId = null,
        ?DateTimeInterface $hechaEl = null,
        ?DateTimeInterface $ordenadaEl = null,
        ?string $tandaId = null,
    ): Actividad {
        $this->exigirTransaccion();

        $actividad = new Actividad([
            'tipo' => $tipo,
            'operacion_id' => $operacionId ?? (string) Str::uuid(),
            'datos' => $datos === [] ? null : $datos,
            ...$this->horas($hechaEl, $ordenadaEl),
        ]);
        $actividad->ficha()->associate($ficha);
        $actividad->creado_por = $usuario?->id;
        $actividad->tanda_id = $tandaId;
        $actividad->save();

        return $actividad;
    }

    /**
     * Registra que se añaden fotos de una tanda. Se llama con cada foto: la
     * primera crea la entrada, y las demás la dejan como está.
     *
     * Tiene que ser lo PRIMERO de la transacción, antes de bloquear la ficha y
     * de cualquier lectura. Dos fotos de la misma tanda pueden llegar a la vez:
     * upsert() (insertar o, si ya existe, actualizar) hace que la segunda
     * espere a la primera y encuentre su entrada, en lugar de fallar.
     */
    public function registrarTanda(string $tandaId, ?User $usuario, Model $ficha): void
    {
        $this->exigirTransaccion();

        // upsert() no pasa por el modelo: los valores van como se guardan.
        // El id y las fechas de creación los pone Laravel.
        Actividad::upsert(
            [[
                'tipo' => TipoActividad::FotosAnadidas->value,
                'operacion_id' => strtolower($tandaId),
                'ficha_type' => $ficha->getMorphClass(),
                'ficha_id' => $ficha->getKey(),
                'creado_por' => $usuario?->id,
                ...$this->horas(null),
            ]],
            uniqueBy: ['tipo', 'operacion_id'],
            // Si ya existe, lo único que cambia. Con la lista vacía, Laravel
            // haría un insert normal, que fallaría por repetido.
            update: ['updated_at'],
        );
    }

    /**
     * Registra que se borra una foto, de un animal o de un material. Guarda su
     * tanda porque la fila de la foto desaparece: sin ella ya no se sabría que
     * esa tanda tenía una foto más.
     */
    public function registrarFotoBorrada(
        Foto $foto,
        Model $ficha,
        ?User $usuario,
        ?DateTimeInterface $hechaEl = null,
    ): void {
        $this->registrar(
            TipoActividad::FotoBorrada,
            $usuario,
            $ficha,
            operacionId: $foto->id,
            hechaEl: $hechaEl,
            // Null en las fotos anteriores a la actividad.
            tandaId: $foto->tanda_id,
        );
    }

    /**
     * Cuándo se hizo y con qué hora se ordena: la misma, salvo si el móvil iba
     * adelantado (ver HoraDelMovil). En UTC y sin fracciones de segundo.
     *
     * @return array{hecha_el: CarbonImmutable, ordenada_el: CarbonImmutable}
     */
    private function horas(?DateTimeInterface $hechaEl, ?DateTimeInterface $ordenadaEl = null): array
    {
        $ahora = CarbonImmutable::now()->startOfSecond();
        $hora = $hechaEl === null ? $ahora : CarbonImmutable::instance($hechaEl)->startOfSecond();

        return [
            'hecha_el' => $hora->utc(),
            'ordenada_el' => $ordenadaEl === null
                ? (new HoraDelMovil($hora, $ahora))->momentoDeOrden([])
                : CarbonImmutable::instance($ordenadaEl)->utc(),
        ];
    }

    /**
     * Sin transacción, un fallo a medias dejaría la operación sin su entrada.
     * Es un error de programación, no del usuario.
     */
    private function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La actividad se registra dentro de la transacción de su operación.');
        }
    }
}
