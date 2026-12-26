<?php

namespace Tests\Feature;

use App\Models\Conteo;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tabla y modelo de los conteos.
 */
class ConteoTablaTest extends TestCase
{
    use RefreshDatabase;

    public function test_distingue_cero_corderos_de_no_contados(): void
    {
        $sinContar = Conteo::factory()->create()->fresh();
        $cero = Conteo::factory()->conCorderos(0)->create()->fresh();

        $this->assertNull($sinContar->corderos);
        $this->assertSame(0, $cero->corderos);
    }

    public function test_admite_varios_conteos_del_mismo_lote_y_dia(): void
    {
        $lote = Lote::factory()->create();

        Conteo::factory()->for($lote)->contadoEl('2026-01-10 20:00')->create();
        Conteo::factory()->for($lote)->contadoEl('2026-01-10 20:10')->create();

        $this->assertSame(2, Conteo::where('lote_id', $lote->id)->count());
    }

    public function test_solo_se_marca_si_la_hora_del_movil_iba_adelantada(): void
    {
        $normal = Conteo::factory()->create()->fresh();
        $adelantado = Conteo::factory()->contadoEl('2026-01-10 20:00')->adelantado(60)->create()->fresh();

        $this->assertFalse($normal->tieneHoraAdelantada());
        $this->assertTrue($adelantado->tieneHoraAdelantada());
        $this->assertSame('2026-01-10 21:00:00', $adelantado->contado_el->toDateTimeString());
        $this->assertSame('2026-01-10 20:00:00', $adelantado->ordenado_el->toDateTimeString());
    }

    public function test_autor_y_momento_de_orden_no_son_asignables_en_bloque(): void
    {
        $conteo = new Conteo([
            'adultos' => 10,
            'creado_por' => User::factory()->create()->id,
            'ordenado_el' => now(),
        ]);

        $this->assertSame(['adultos' => 10], $conteo->getAttributes());
    }

    public function test_no_se_puede_borrar_un_lote_con_conteos(): void
    {
        $conteo = Conteo::factory()->create();

        $this->expectException(QueryException::class);

        $conteo->lote->delete();
    }
}
