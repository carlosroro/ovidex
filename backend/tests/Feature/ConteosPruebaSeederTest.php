<?php

namespace Tests\Feature;

use App\Models\Conteo;
use App\Models\Lote;
use App\Servicios\Conteos;
use Database\Seeders\ConteosPruebaSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LotesPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ConteosPruebaSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-31 10:00:00');
    }

    /** Conteos que valen de hace unos días, por nombre de lote. */
    private function haceDias(int $dias): Collection
    {
        $fecha = today()->subDays($dias)->toDateString();

        return app(Conteos::class)->delPeriodo($fecha, $fecha)->keyBy(fn (Conteo $conteo) => $conteo->lote->nombre);
    }

    /** @return array<string, int> diferencia de cada lote */
    private function diferencias(int $dias): array
    {
        return $this->haceDias($dias)
            ->map(fn (Conteo $conteo) => $conteo->adultos - $conteo->adultos_esperados)
            ->all();
    }

    public function test_crea_un_caso_de_cada_tipo(): void
    {
        $this->seed([LotesPruebaSeeder::class, ConteosPruebaSeeder::class]);

        // Cuadra, con los corderos contados solo donde se cuentan.
        $this->assertSame(['Lote de prueba A' => 0, 'Lote de prueba B' => 0, 'Paridas de prueba' => 0], $this->diferencias(1));
        $this->assertNotNull($this->haceDias(1)['Paridas de prueba']->corderos);
        $this->assertNull($this->haceDias(1)['Lote de prueba A']->corderos);

        // Con diferencias.
        $this->assertSame(-2, $this->diferencias(2)['Lote de prueba A']);
        $this->assertSame([-1, 1, 0], array_values($this->diferencias(5)));

        // Corregido: vale el segundo.
        $corregido = $this->haceDias(3)['Lote de prueba A'];
        $this->assertSame([16, 1], [$corregido->adultos, $corregido->sustituidos]);

        // Incompleto, con la hora adelantada, sin contar y corderos sin contar.
        $this->assertCount(2, $this->haceDias(4));
        $this->assertSame(3, $this->haceDias(4)->first()->lotes_previstos);
        $this->assertTrue($this->haceDias(6)['Lote de prueba B']->tieneHoraAdelantada());
        $this->assertCount(0, $this->haceDias(7));
        $this->assertNull($this->haceDias(8)['Paridas de prueba']->corderos);

        // Hoy queda sin contar, y hay días más allá del periodo de 30.
        $this->assertCount(0, $this->haceDias(0));
        $this->assertCount(3, $this->haceDias(35));
    }

    public function test_ejecutarlo_otra_vez_no_crea_nada_ni_otro_dia(): void
    {
        $this->seed([LotesPruebaSeeder::class, ConteosPruebaSeeder::class]);
        $antes = Conteo::count();

        $this->travel(3)->days();
        $this->seed(ConteosPruebaSeeder::class);

        $this->assertSame($antes, Conteo::count());
    }

    public function test_si_hay_un_conteo_hecho_a_mano_no_crea_ninguno(): void
    {
        $this->seed(LotesPruebaSeeder::class);
        $aMano = Conteo::factory()->create();

        $this->seed(ConteosPruebaSeeder::class);

        $this->assertSame([$aMano->id], Conteo::pluck('id')->all());
    }

    public function test_sin_los_lotes_de_prueba_no_crea_nada_ni_toca_otros_lotes(): void
    {
        Lote::factory()->create();

        $this->seed(ConteosPruebaSeeder::class);

        $this->assertSame(0, Conteo::count());
    }

    public function test_database_seeder_los_crea_en_desarrollo_a_nombre_de_los_dos_usuarios(): void
    {
        config(['ovidex.seeder_password' => 'clave-de-prueba']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Conteo::whereNull('creado_por')->count());
        $this->assertSame(2, Conteo::distinct()->count('creado_por'));
    }

    public function test_database_seeder_no_los_crea_en_el_entorno_de_uso(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Conteo::count());
    }
}
