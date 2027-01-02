<?php

namespace Tests\Soporte;

use App\Enums\TipoActividad;
use App\Models\Actividad;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Comprobaciones sobre la actividad. Cuentan TODAS las entradas de la base de
 * datos, no solo las del tipo que se espera: así se nota si una operación deja
 * alguna de más.
 */
trait ComprobarActividad
{
    /**
     * Hay exactamente una entrada, y es esta.
     *
     * @param  array<string, mixed>|null  $datos
     */
    protected function assertUnicaActividad(
        TipoActividad $tipo,
        User $usuario,
        ?Model $ficha,
        ?array $datos,
        ?string $operacionId = null,
    ): void {
        $tipos = Actividad::all()->map(fn (Actividad $entrada) => $entrada->tipo->value)->all();
        $this->assertSame([$tipo->value], $tipos, 'Tiene que haber una sola entrada, de ese tipo.');

        $entrada = Actividad::sole();
        $this->assertSame($usuario->id, $entrada->creado_por);
        $this->assertSame($ficha?->getMorphClass(), $entrada->ficha_type);
        $this->assertSame($ficha?->getKey(), $entrada->ficha_id);
        // assertEquals: el orden de las claves da igual
        $this->assertEquals($datos, $entrada->datos);

        if ($operacionId !== null) {
            $this->assertSame($operacionId, $entrada->operacion_id);
        }
    }

    protected function assertSinActividad(): void
    {
        $this->assertSame(0, Actividad::count(), 'No tendría que haber ninguna entrada.');
    }

    /**
     * Los cambios de la única entrada que hay, por campo.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function cambiosRegistrados(): array
    {
        return collect(Actividad::sole()->datos['cambios'])->keyBy('campo')->all();
    }
}
