<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Models\Animal;
use App\Models\Baja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\AssertionFailedError;
use Tests\Soporte\ComprobarBajas;
use Tests\TestCase;

/**
 * La comprobación assertEstadoYBajasCoinciden() detecta de verdad los dos
 * tipos de contradicción (si estuviera mal escrita, las pruebas que la usan
 * pasarían siempre sin comprobar nada).
 */
class ComprobarBajasTest extends TestCase
{
    use ComprobarBajas, RefreshDatabase;

    public function test_pasa_con_datos_coherentes(): void
    {
        Animal::factory()->create();
        Animal::factory()->deBaja()->create();
        Baja::factory()->anulada()->create();

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_detecta_un_animal_de_baja_sin_baja_vigente(): void
    {
        // Sin deBaja(): solo el estado, sin baja.
        Animal::factory()->create(['estado' => EstadoAnimal::Baja, 'codigo_oficial' => 'ES000090000001']);

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('ES000090000001');
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_detecta_un_animal_activo_con_baja_vigente(): void
    {
        $animal = Animal::factory()->deBaja()->create(['codigo_oficial' => 'ES000090000002']);
        $animal->forceFill(['estado' => EstadoAnimal::Activa])->save();

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('ES000090000002');
        $this->assertEstadoYBajasCoinciden();
    }
}
