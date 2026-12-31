<?php

namespace App\Utilidades;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * La hora a la que se hizo algo según el móvil, comparada con la del servidor.
 *
 * Cuando dos personas tocan lo mismo vale lo que se hizo más tarde, y eso lo
 * dice el móvil: lo hecho sin conexión puede llegar horas o días después. El
 * problema es un móvil con la hora adelantada, que ganaría siempre. En ese
 * caso no se rechaza nada, pero se ordena con la hora del servidor.
 *
 * La usan los servicios que deciden así qué vale (Conteos, Materiales).
 */
final class HoraDelMovil
{
    /**
     * Cuánto puede ir por delante la hora del móvil sin que se considere
     * adelantada: dos relojes nunca van exactamente iguales.
     */
    public const MARGEN_ADELANTO_SEGUNDOS = 120;

    /**
     * @param  CarbonImmutable  $hora  la que marcaba el móvil
     * @param  CarbonImmutable  $ahora  la del servidor al llegar
     */
    public function __construct(
        private readonly CarbonImmutable $hora,
        private readonly CarbonImmutable $ahora,
    ) {}

    /**
     * ¿Va por delante de la del servidor más de lo que admite el margen?
     */
    public function vaAdelantada(): bool
    {
        return $this->hora->greaterThan($this->ahora->addSeconds(self::MARGEN_ADELANTO_SEGUNDOS));
    }

    /**
     * Momento con el que se ordena (la columna ordenado_el), en UTC: la hora
     * del móvil o, si va adelantada, la del servidor.
     *
     * Excepción: algo dentro del margen puede haber quedado hasta 2 minutos
     * por delante del servidor. Si se hizo antes que esto según la hora del
     * móvil, esto no puede quedar detrás (sería, por ejemplo, su corrección):
     * se pone a su altura y desempata la hora del móvil.
     *
     * $anteriores es lo ya guardado con lo que compite: de cada cosa, la hora
     * del móvil y el momento con el que se ordenó.
     *
     * @param  iterable<array{DateTimeInterface, DateTimeInterface}>  $anteriores
     */
    public function momentoDeOrden(iterable $anteriores): CarbonImmutable
    {
        if (! $this->vaAdelantada()) {
            return $this->hora->utc();
        }

        $orden = $this->ahora;

        foreach ($anteriores as [$horaAnterior, $ordenAnterior]) {
            if ($this->hora->greaterThan($horaAnterior)) {
                $orden = $orden->max($ordenAnterior);
            }
        }

        return $orden->utc();
    }
}
