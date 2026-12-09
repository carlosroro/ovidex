<?php

namespace Tests\Feature;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\Bajas;
use App\Utilidades\FechaAproximada;
use Database\Seeders\BajasPruebaSeeder;
use Database\Seeders\CensoPruebaSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LotesPruebaSeeder;
use Database\Seeders\UsuariosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Soporte\ComprobarBajas;
use Tests\TestCase;

class BajasPruebaSeederTest extends TestCase
{
    use ComprobarBajas, RefreshDatabase;

    /** Los tres seeders de datos de prueba, en el orden de DatabaseSeeder. */
    private function sembrarTodo(): void
    {
        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class, BajasPruebaSeeder::class]);
    }

    private function animal(int $numero): Animal
    {
        return Animal::findOrFail(CensoPruebaSeeder::id($numero));
    }

    // --- Lo que crea -------------------------------------------------------

    public function test_da_de_baja_animales_del_rebano_con_cada_motivo(): void
    {
        $this->sembrarTodo();

        $bajas = Baja::whereIn('animal_id', array_map(
            fn (int $n) => CensoPruebaSeeder::id($n),
            BajasPruebaSeeder::DEL_REBANO,
        ))->get();

        $this->assertCount(count(BajasPruebaSeeder::DEL_REBANO), $bajas);
        $this->assertEqualsCanonicalizing(MotivoBaja::cases(), $bajas->pluck('motivo')->all());

        // La muerte, con su causa y un detalle.
        $muerte = $bajas->firstWhere('motivo', MotivoBaja::Muerte);
        $this->assertNotNull($muerte->causa);
        $this->assertNotNull($muerte->detalle);

        // UUID fijos.
        $this->assertSame(BajasPruebaSeeder::idBaja(1), $this->animal(30)->bajaVigente->id);

        // Alguna es de un animal que está en un lote, y lo conserva.
        $this->assertNotNull($this->animal(22)->lote_id);
        $this->assertSame(EstadoAnimal::Baja, $this->animal(22)->estado);

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_crea_las_altas_historicas(): void
    {
        $this->sembrarTodo();

        foreach (BajasPruebaSeeder::HISTORICAS as $numero) {
            $animal = $this->animal($numero);
            $this->assertSame(CensoPruebaSeeder::codigo($numero), $animal->codigo_oficial);
            $this->assertSame(EstadoAnimal::Baja, $animal->estado);
            $this->assertNotNull($animal->bajaVigente);
            $this->assertNull($animal->lote_id);
        }

        // Una con fecha de baja aproximada y datos sin saber.
        $sinDatos = Animal::whereKey(array_map(fn (int $n) => CensoPruebaSeeder::id($n), BajasPruebaSeeder::HISTORICAS))
            ->whereNull('tipo_electronico')
            ->whereNull('origen')
            ->whereHas('bajaVigente', fn ($q) => $q->where('precision_fecha', '!=', PrecisionFecha::Exacta))
            ->count();
        $this->assertSame(1, $sinDatos);

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_las_fechas_de_baja_son_coherentes(): void
    {
        $this->sembrarTodo();

        Baja::with('animal')->get()->each(function (Baja $baja) {
            $animal = $baja->animal;
            $fecha = FechaAproximada::desde($baja->fecha, $baja->precision_fecha);

            $this->assertTrue($baja->fecha->lte(today()), "Baja futura de {$animal->codigo_oficial}");

            $nacimiento = FechaAproximada::desde($animal->fecha_nacimiento, $animal->precision_nacimiento);
            $compra = FechaAproximada::desde($animal->fecha_compra, $animal->precision_compra);
            $this->assertFalse($nacimiento !== null && $fecha->esSeguroAnteriorA($nacimiento), "Baja antes del nacimiento de {$animal->codigo_oficial}");
            $this->assertFalse($compra !== null && $fecha->esSeguroAnteriorA($compra), "Baja antes de la compra de {$animal->codigo_oficial}");

            // Causa solo en las muertes, y guardada según su precisión.
            $this->assertSame($baja->motivo === MotivoBaja::Muerte, $baja->causa instanceof CausaMuerte);
            $this->assertEquals($baja->precision_fecha->normalizar($baja->fecha->toDateString()), $baja->fecha->toDateString());
        });
    }

    public function test_bajas_y_altas_historicas_quedan_a_nombre_del_primer_usuario_de_prueba(): void
    {
        $autor = User::factory()->create(['usuario' => UsuariosPruebaSeeder::USUARIOS[0]['usuario']]);

        $this->sembrarTodo();

        $total = count(BajasPruebaSeeder::DEL_REBANO) + count(BajasPruebaSeeder::HISTORICAS);
        $this->assertSame($total, Baja::where('creado_por', $autor->id)->count());
        $this->assertSame($autor->id, $this->animal(901)->creado_por);
    }

    public function test_sin_el_censo_de_prueba_crea_solo_las_altas_historicas(): void
    {
        $this->seed(BajasPruebaSeeder::class);

        $this->assertSame(count(BajasPruebaSeeder::HISTORICAS), Animal::count());
        $this->assertSame(count(BajasPruebaSeeder::HISTORICAS), Baja::count());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- Varias ejecuciones ------------------------------------------------

    public function test_ejecutarlo_dos_veces_no_cambia_nada(): void
    {
        $this->sembrarTodo();
        $antes = Baja::orderBy('id')->get(['id', 'animal_id', 'updated_at'])->toArray();
        $animales = Animal::count();

        $this->seed(BajasPruebaSeeder::class);

        $this->assertSame($antes, Baja::orderBy('id')->get(['id', 'animal_id', 'updated_at'])->toArray());
        $this->assertSame($animales, Animal::count());
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_no_rehace_una_baja_anulada_a_mano(): void
    {
        $this->sembrarTodo();

        // A mano, en desarrollo: se anula la venta del animal 30.
        $baja = $this->animal(30)->bajaVigente;
        app(Bajas::class)->anular($baja, null);

        $this->seed(BajasPruebaSeeder::class);

        // Sigue activo, con su única baja (anulada).
        $animal = $this->animal(30);
        $this->assertSame(EstadoAnimal::Activa, $animal->estado);
        $this->assertSame(1, $animal->bajas()->count());
        $this->assertFalse($baja->fresh()->estaVigente());
        $this->assertEstadoYBajasCoinciden();
    }

    // --- No toca lo que no es suyo -----------------------------------------

    public function test_no_toca_animales_que_no_son_de_prueba_ni_un_crotal_ocupado(): void
    {
        $this->seed(CensoPruebaSeeder::class);
        $ajeno = Animal::factory()->create();
        $conCrotal901 = Animal::factory()->create(['codigo_oficial' => CensoPruebaSeeder::codigo(901)]);

        $this->seed(BajasPruebaSeeder::class);

        $this->assertSame(EstadoAnimal::Activa, $ajeno->fresh()->estado);
        $this->assertSame(EstadoAnimal::Activa, $conCrotal901->fresh()->estado);
        $this->assertSame(0, Baja::whereIn('animal_id', [$ajeno->id, $conCrotal901->id])->count());

        // El alta histórica 901 no se crea; la 902, sí.
        $this->assertNull(Animal::find(CensoPruebaSeeder::id(901)));
        $this->assertNotNull(Animal::find(CensoPruebaSeeder::id(902)));
        $this->assertEstadoYBajasCoinciden();
    }

    public function test_no_da_de_baja_un_animal_de_prueba_que_ya_tuvo_una_baja(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        // A mano: el animal 22 se dio de baja y se anuló (otra fecha).
        $bajas = app(Bajas::class);
        $propia = $bajas->darDeBaja($this->animal(22), [
            'motivo' => 'sacrificio',
            'fecha' => today()->toDateString(),
            'precision_fecha' => 'exacta',
        ], null);
        $bajas->anular($propia, null);

        $this->seed(BajasPruebaSeeder::class);

        $this->assertSame(EstadoAnimal::Activa, $this->animal(22)->estado);
        $this->assertSame(1, $this->animal(22)->bajas()->count());
        $this->assertNull(Baja::find(BajasPruebaSeeder::idBaja(2)));
    }

    // --- Entornos ----------------------------------------------------------

    public function test_database_seeder_deja_estado_y_bajas_de_acuerdo(): void
    {
        config(['ovidex.seeder_password' => 'clave-de-prueba']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            count(BajasPruebaSeeder::DEL_REBANO) + count(BajasPruebaSeeder::HISTORICAS),
            Baja::count(),
        );
        $this->assertEstadoYBajasCoinciden();

        // Ningún lote archivado con animales activos.
        $this->assertSame(0, Lote::where('estado', EstadoLote::Archivado)
            ->whereHas('animales', fn ($q) => $q->where('estado', EstadoAnimal::Activa))
            ->count());
    }

    public function test_database_seeder_no_crea_bajas_en_el_entorno_de_uso(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Baja::count());
        $this->assertSame(0, Animal::count());
    }
}
