<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Models\Animal;
use App\Models\User;
use App\Utilidades\FechaAproximada;
use Database\Seeders\BajasPruebaSeeder;
use Database\Seeders\CensoPruebaSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UsuariosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CensoPruebaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_crea_el_rebano_de_prueba_con_crotales_consecutivos(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::count());
        $this->assertSame(
            ['ES000000000001', 'ES000000000002', 'ES000000000030'],
            Animal::whereIn('codigo_oficial', ['ES000000000001', 'ES000000000002', 'ES000000000030'])
                ->orderBy('codigo_oficial')->pluck('codigo_oficial')->all(),
        );
        // Todos activos: las bajas son otro cambio.
        $this->assertSame(0, Animal::where('estado', '!=', EstadoAnimal::Activa)->count());
    }

    public function test_incluye_carneros_reproductores_y_solo_machos_lo_son(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $reproductores = Animal::where('reproductor', true)->get();

        $this->assertGreaterThanOrEqual(1, $reproductores->count());
        $reproductores->each(fn (Animal $animal) => $this->assertSame(Sexo::Macho, $animal->sexo));
    }

    public function test_las_madres_son_hembras_y_los_padres_machos(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $conMadreYPadre = Animal::whereNotNull('madre_id')->whereNotNull('padre_id')->with('madre', 'padre')->get();
        $this->assertGreaterThanOrEqual(1, $conMadreYPadre->count());

        Animal::with('madre', 'padre')->get()->each(function (Animal $animal) {
            if ($animal->madre) {
                $this->assertSame(Sexo::Hembra, $animal->madre->sexo, "Madre de {$animal->codigo_oficial}");
                $this->assertNotSame($animal->id, $animal->madre_id);
            }
            if ($animal->padre) {
                $this->assertSame(Sexo::Macho, $animal->padre->sexo, "Padre de {$animal->codigo_oficial}");
                $this->assertNotSame($animal->id, $animal->padre_id);
            }
        });
    }

    public function test_las_fechas_son_coherentes_con_su_precision(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $animales = Animal::all();

        // Están representadas las cuatro precisiones…
        $this->assertEqualsCanonicalizing(
            PrecisionFecha::cases(),
            $animales->pluck('precision_nacimiento')->unique()->values()->all(),
        );

        // …y cada fecha cumple su regla.
        $animales->each(function (Animal $animal) {
            $fecha = $animal->fecha_nacimiento;

            match ($animal->precision_nacimiento) {
                PrecisionFecha::Desconocida => $this->assertNull($fecha),
                PrecisionFecha::Mes => $this->assertSame(1, $fecha->day),
                PrecisionFecha::Anio => $this->assertSame('01-01', $fecha->format('m-d')),
                PrecisionFecha::Exacta => $this->assertNotNull($fecha),
            };

            if ($fecha) {
                $this->assertTrue($fecha->lte(today()), "Fecha futura en {$animal->codigo_oficial}");
            }
        });
    }

    public function test_las_fichas_quedan_a_nombre_del_primer_usuario_de_prueba(): void
    {
        $autor = User::factory()->create(['usuario' => UsuariosPruebaSeeder::USUARIOS[0]['usuario']]);

        $this->seed(CensoPruebaSeeder::class);

        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::where('creado_por', $autor->id)->count());
        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::where('modificado_por', $autor->id)->count());
    }

    public function test_sin_usuarios_de_prueba_crea_los_animales_sin_autor(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::whereNull('creado_por')->count());
    }

    public function test_se_puede_ejecutar_dos_veces_sin_duplicar_animales(): void
    {
        $this->seed(CensoPruebaSeeder::class);
        $this->seed(CensoPruebaSeeder::class);

        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::count());
    }

    // --- UUID fijos y crotales ocupados ------------------------------------

    public function test_cada_animal_tiene_un_uuid_fijo_derivado_de_su_numero(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $this->assertSame('00000000-0000-4000-8000-000000000007', CensoPruebaSeeder::id(7));
        $this->assertSame('ES000000000007', Animal::findOrFail(CensoPruebaSeeder::id(7))->codigo_oficial);
        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::whereKey(
            array_map(fn (int $n) => CensoPruebaSeeder::id($n), range(1, CensoPruebaSeeder::TOTAL))
        )->count());

        // La madre y el padre también se enlazan por su UUID fijo.
        $animal15 = Animal::findOrFail(CensoPruebaSeeder::id(15));
        $this->assertSame(CensoPruebaSeeder::id(5), $animal15->madre_id);
        $this->assertSame(CensoPruebaSeeder::id(1), $animal15->padre_id);
    }

    public function test_un_crotal_cambiado_a_mano_no_se_duplica(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        // A mano, en desarrollo: se cambia el crotal del animal 5.
        Animal::whereKey(CensoPruebaSeeder::id(5))->update(['codigo_oficial' => 'ES000000000777']);

        $this->seed(CensoPruebaSeeder::class);

        // No se vuelve a crear con su crotal original ni se toca el cambiado.
        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::count());
        $this->assertFalse(Animal::where('codigo_oficial', 'ES000000000005')->exists());
        $this->assertSame('ES000000000777', Animal::findOrFail(CensoPruebaSeeder::id(5))->codigo_oficial);
    }

    public function test_si_otro_animal_usa_un_crotal_de_prueba_se_salta_sin_error(): void
    {
        $ajeno = Animal::factory()->create(['codigo_oficial' => 'ES000000000005', 'nombre_o_numero' => 'Ajeno']);

        $this->seed(CensoPruebaSeeder::class);

        // Se crean los demás; el 5 no, y el ajeno no cambia.
        $this->assertSame(CensoPruebaSeeder::TOTAL, Animal::count());
        $this->assertNull(Animal::find(CensoPruebaSeeder::id(5)));
        $this->assertSame('Ajeno', $ajeno->fresh()->nombre_o_numero);

        // Sus hijas (15 y 16) se crean sin madre.
        $this->assertNull(Animal::findOrFail(CensoPruebaSeeder::id(15))->madre_id);
        $this->assertNull(Animal::findOrFail(CensoPruebaSeeder::id(16))->madre_id);
    }

    // --- Datos de compra ---------------------------------------------------

    public function test_los_comprados_tienen_fecha_de_compra_y_procedencia(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        $comprados = Animal::where('origen', Origen::Comprada)->get();
        $this->assertGreaterThanOrEqual(1, $comprados->count());

        $comprados->each(function (Animal $animal) {
            $this->assertNotNull($animal->fecha_compra, "Sin fecha de compra en {$animal->codigo_oficial}");
            $this->assertNotNull($animal->precision_compra, "Sin precisión de compra en {$animal->codigo_oficial}");
            $this->assertNotSame(PrecisionFecha::Desconocida, $animal->precision_compra);
            $this->assertSame('Procedencia de prueba', $animal->procedencia);
            $this->assertTrue($animal->fecha_compra->lte(today()), "Compra futura en {$animal->codigo_oficial}");

            // Nunca es (ni puede ser) anterior al nacimiento.
            $nacimiento = FechaAproximada::desde($animal->fecha_nacimiento, $animal->precision_nacimiento);
            if ($nacimiento !== null) {
                $this->assertTrue(
                    $animal->fecha_compra->gte($nacimiento->fin()),
                    "Compra antes del nacimiento en {$animal->codigo_oficial}",
                );
            }
        });

        // Alguna compra aproximada, para ver cómo se muestran en la app.
        $this->assertTrue($comprados->contains('precision_compra', PrecisionFecha::Mes));
        $this->assertTrue($comprados->contains('precision_compra', PrecisionFecha::Anio));

        $this->assertSame(0, Animal::where('origen', '!=', Origen::Comprada)
            ->where(fn ($q) => $q->whereNotNull('fecha_compra')->orWhereNotNull('procedencia'))
            ->count());
    }

    // --- Entornos ----------------------------------------------------------

    public function test_database_seeder_crea_el_censo_en_desarrollo(): void
    {
        config(['ovidex.seeder_password' => 'clave-de-prueba']);

        $this->seed(DatabaseSeeder::class);

        // El rebaño de prueba y las altas históricas (BajasPruebaSeeder).
        $this->assertSame(CensoPruebaSeeder::TOTAL + count(BajasPruebaSeeder::HISTORICAS), Animal::count());
    }

    public function test_database_seeder_no_crea_animales_en_el_entorno_de_uso(): void
    {
        $this->app['env'] = 'production';

        // En producción db:seed pide confirmación; --force la da por respondida.
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Animal::count());
    }
}
