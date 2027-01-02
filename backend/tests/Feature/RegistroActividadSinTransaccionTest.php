<?php

namespace Tests\Feature;

use App\Enums\TipoActividad;
use App\Models\Lote;
use App\Servicios\RegistroActividad;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * Registrar fuera de una transacción es un error de programación.
 *
 * Va aparte y SIN RefreshDatabase: ese trait mete cada prueba en una
 * transacción, así que nunca se vería el error.
 */
class RegistroActividadSinTransaccionTest extends TestCase
{
    public function test_registrar_sin_transaccion_falla(): void
    {
        $this->expectException(LogicException::class);

        app(RegistroActividad::class)->registrar(TipoActividad::CensoCargado, null);
    }

    public function test_registrar_una_tanda_sin_transaccion_falla(): void
    {
        $this->expectException(LogicException::class);

        app(RegistroActividad::class)->registrarTanda((string) Str::uuid(), null, new Lote);
    }
}
