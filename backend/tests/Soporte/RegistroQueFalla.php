<?php

namespace Tests\Soporte;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\User;
use App\Servicios\RegistroActividad;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Registro de actividad que falla siempre, para comprobar que entonces
 * tampoco se guarda la operación.
 */
class RegistroQueFalla extends RegistroActividad
{
    /** Veces que se ha usado: sirve para saber que el fallo ha sido este. */
    public int $llamadas = 0;

    /**
     * @param  bool  $despuesDeGuardar  falso: falla sin guardar la entrada.
     *                                  Verdadero: la guarda y falla después,
     *                                  como si fallara el resto de la operación.
     */
    public function __construct(private readonly bool $despuesDeGuardar) {}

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
        $this->llamadas++;

        if ($this->despuesDeGuardar) {
            parent::registrar($tipo, $usuario, $ficha, $datos, $operacionId, $hechaEl, $ordenadaEl, $tandaId);
        }

        throw new RuntimeException('Fallo de prueba al registrar la actividad');
    }

    public function registrarTanda(string $tandaId, ?User $usuario, Model $ficha): void
    {
        $this->llamadas++;

        if ($this->despuesDeGuardar) {
            parent::registrarTanda($tandaId, $usuario, $ficha);
        }

        throw new RuntimeException('Fallo de prueba al registrar la actividad');
    }
}
