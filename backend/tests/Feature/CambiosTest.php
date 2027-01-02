<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Utilidades\Cambios;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Qué campos constan en la entrada de una edición.
 */
class CambiosTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Cambia la ficha, la guarda y devuelve los cambios por campo. Se lee de
     * nuevo antes de empezar, como hacen los servicios al bloquearla.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, array<string, mixed>>
     */
    private function cambiar(Model $ficha, array $datos): array
    {
        $ficha = $ficha->fresh();
        $antes = clone $ficha;
        $ficha->fill($datos)->save();

        return collect(Cambios::entre($antes, $ficha))->keyBy('campo')->all();
    }

    public function test_solo_el_campo_que_cambia_con_sus_dos_valores(): void
    {
        $animal = Animal::factory()->create(['raza' => 'Raza de prueba A']);

        $this->assertSame(
            ['raza' => ['campo' => 'raza', 'antes' => 'Raza de prueba A', 'despues' => 'Raza de prueba B']],
            $this->cambiar($animal, ['raza' => 'Raza de prueba B', 'sexo' => 'hembra']),
        );
    }

    public function test_sin_cambios_la_lista_esta_vacia(): void
    {
        $animal = Animal::factory()->comprada()->create();

        $this->assertSame([], $this->cambiar($animal, $animal->fresh()->only($animal->getFillable())));
    }

    public function test_una_fecha_y_su_precision_son_un_solo_campo(): void
    {
        $animal = Animal::factory()->create(['fecha_nacimiento' => '2021-01-01']);

        $this->assertSame(['fecha_nacimiento' => [
            'campo' => 'fecha_nacimiento',
            'antes' => ['fecha' => '2021-01-01', 'precision' => 'exacta'],
            'despues' => ['fecha' => '2021-01-01', 'precision' => 'anio'],
        ]], $this->cambiar($animal, ['precision_nacimiento' => 'anio']));
    }

    public function test_una_fecha_que_deja_de_saberse_queda_en_null(): void
    {
        $animal = Animal::factory()->create(['fecha_nacimiento' => '2021-03-14']);

        $cambios = $this->cambiar($animal, ['fecha_nacimiento' => null, 'precision_nacimiento' => 'desconocida']);

        $this->assertSame(['fecha' => '2021-03-14', 'precision' => 'exacta'], $cambios['fecha_nacimiento']['antes']);
        $this->assertNull($cambios['fecha_nacimiento']['despues']);
    }

    public function test_de_las_notas_y_del_detalle_solo_consta_que_cambiaron(): void
    {
        $animal = Animal::factory()->create(['notas' => 'Notas de prueba']);
        $lote = Lote::factory()->create(['notas' => null]);
        $baja = Baja::factory()->create(['detalle' => 'Detalle de prueba']);

        $this->assertSame(['notas' => ['campo' => 'notas']], $this->cambiar($animal, ['notas' => 'Otras']));
        $this->assertSame(['notas' => ['campo' => 'notas']], $this->cambiar($lote, ['notas' => 'Otras']));
        $this->assertSame(['detalle' => ['campo' => 'detalle']], $this->cambiar($baja, ['detalle' => null]));
    }

    public function test_consta_el_lote_de_un_animal(): void
    {
        [$a, $b] = Lote::factory()->count(2)->create();
        $animal = Animal::factory()->enLote($a)->create()->fresh();
        $antes = clone $animal;
        $animal->forceFill(['lote_id' => $b->id])->save();

        $this->assertSame(
            [['campo' => 'lote_id', 'antes' => $a->id, 'despues' => $b->id]],
            Cambios::entre($antes, $animal),
        );
    }

    public function test_consta_si_se_cuentan_corderos(): void
    {
        $lote = Lote::factory()->conCorderos()->create();

        $this->assertSame(
            ['cuenta_corderos' => ['campo' => 'cuenta_corderos', 'antes' => true, 'despues' => false]],
            $this->cambiar($lote, ['cuenta_corderos' => false]),
        );
    }

    /**
     * La compra la vacía el propio modelo al guardar, sin que nadie la envíe.
     */
    public function test_los_datos_de_compra_que_se_vacian_solos_constan_con_su_valor_anterior(): void
    {
        $animal = Animal::factory()->comprada()->create([
            'fecha_nacimiento' => '2021-03-14',
            'fecha_compra' => '2022-01-10',
        ]);

        $cambios = $this->cambiar($animal, ['origen' => 'nacida']);

        $this->assertEqualsCanonicalizing(['origen', 'fecha_compra', 'procedencia'], array_keys($cambios));
        $this->assertSame(['fecha' => '2022-01-10', 'precision' => 'exacta'], $cambios['fecha_compra']['antes']);
        $this->assertNull($cambios['fecha_compra']['despues']);
        $this->assertSame('Procedencia de prueba', $cambios['procedencia']['antes']);
        $this->assertNull($cambios['procedencia']['despues']);
    }

    public function test_reproductor_y_causa_constan_con_su_valor_anterior(): void
    {
        $carnero = Animal::factory()->reproductor()->create();
        $muerte = Baja::factory()->muerte(CausaMuerte::Accidente)->create();

        $this->assertSame([
            'sexo' => ['campo' => 'sexo', 'antes' => 'macho', 'despues' => 'hembra'],
            'reproductor' => ['campo' => 'reproductor', 'antes' => true, 'despues' => false],
        ], $this->cambiar($carnero, ['sexo' => 'hembra', 'reproductor' => false]));

        $this->assertSame([
            'motivo' => ['campo' => 'motivo', 'antes' => 'muerte', 'despues' => 'venta'],
            'causa' => ['campo' => 'causa', 'antes' => 'accidente', 'despues' => null],
        ], $this->cambiar($muerte, ['motivo' => 'venta', 'causa' => null]));
    }
}
