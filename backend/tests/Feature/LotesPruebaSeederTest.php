<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use Database\Seeders\CensoPruebaSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LotesPruebaSeeder;
use Database\Seeders\UsuariosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LotesPruebaSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Animal del rebaño de prueba por su número (1 a 30). */
    private function animalDePrueba(int $numero): Animal
    {
        return Animal::findOrFail(CensoPruebaSeeder::id($numero));
    }

    private function loteDePrueba(string $clave): ?Lote
    {
        return Lote::find(LotesPruebaSeeder::LOTES[$clave]['id']);
    }

    /** Animales que el seeder coloca en algún lote. */
    private function totalRepartidos(): int
    {
        return array_sum(array_map('count', LotesPruebaSeeder::reparto()));
    }

    // --- Lo que crea -------------------------------------------------------

    public function test_crea_los_lotes_de_prueba_y_reparte_el_rebano(): void
    {
        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);

        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::count());

        // Hay un lote que cuenta corderos y uno archivado sin animales activos.
        $this->assertTrue($this->loteDePrueba('paridas')->cuenta_corderos);
        $archivado = $this->loteDePrueba('archivado');
        $this->assertSame(EstadoLote::Archivado, $archivado->estado);
        $this->assertSame(0, $archivado->animales()->where('estado', EstadoAnimal::Activa)->count());

        // Reparto fijo.
        $this->assertSame($this->loteDePrueba('b')->id, $this->animalDePrueba(1)->lote_id);
        $this->assertSame($this->loteDePrueba('paridas')->id, $this->animalDePrueba(5)->lote_id);
        $this->assertSame($this->loteDePrueba('a')->id, $this->animalDePrueba(20)->lote_id);

        // Algunos activos se quedan sin lote.
        $this->assertNull($this->animalDePrueba(30)->lote_id);
        $this->assertGreaterThan(0, Animal::where('estado', EstadoAnimal::Activa)->whereNull('lote_id')->count());

        // Cada animal colocado tiene su movimiento de entrada.
        $this->assertSame($this->totalRepartidos(), Animal::whereNotNull('lote_id')->count());
        $this->assertSame($this->totalRepartidos(), MovimientoLote::whereNull('lote_origen_id')->count());
    }

    public function test_lotes_y_movimientos_quedan_a_nombre_del_primer_usuario_de_prueba(): void
    {
        $autor = User::factory()->create(['usuario' => UsuariosPruebaSeeder::USUARIOS[0]['usuario']]);

        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);

        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::where('creado_por', $autor->id)->count());
        $this->assertSame($this->totalRepartidos(), MovimientoLote::where('creado_por', $autor->id)->count());
    }

    public function test_sin_usuarios_de_prueba_funciona_sin_autor(): void
    {
        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);

        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::whereNull('creado_por')->count());
        $this->assertSame($this->totalRepartidos(), MovimientoLote::whereNull('creado_por')->count());
    }

    public function test_sin_el_censo_de_prueba_crea_solo_los_lotes(): void
    {
        $this->seed(LotesPruebaSeeder::class);

        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::count());
        $this->assertSame(0, MovimientoLote::count());
    }

    // --- Varias ejecuciones ------------------------------------------------

    public function test_ejecutarlo_dos_veces_no_duplica_lotes_ni_movimientos(): void
    {
        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);
        $lotes = Lote::count();
        $movimientos = MovimientoLote::count();

        $this->seed(LotesPruebaSeeder::class);

        $this->assertSame($lotes, Lote::count());
        $this->assertSame($movimientos, MovimientoLote::count());
    }

    public function test_no_recoloca_un_animal_movido_a_mano(): void
    {
        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);

        // A mano: se saca del lote un animal que el seeder había colocado.
        $animal = $this->animalDePrueba(20);
        app(CambiosLote::class)->mover([$animal->id], null, null, (string) Str::uuid());

        $this->seed(LotesPruebaSeeder::class);

        $this->assertNull($animal->fresh()->lote_id);
    }

    public function test_localiza_los_animales_por_su_uuid_aunque_cambie_el_crotal(): void
    {
        $this->seed(CensoPruebaSeeder::class);

        // A mano, antes de crear los lotes: se cambia el crotal del animal 20.
        Animal::whereKey(CensoPruebaSeeder::id(20))->update(['codigo_oficial' => 'ES000000000777']);

        $this->seed(LotesPruebaSeeder::class);

        $this->assertSame($this->loteDePrueba('a')->id, $this->animalDePrueba(20)->lote_id);
    }

    // --- No toca lo que no es suyo -----------------------------------------

    public function test_no_modifica_un_lote_de_prueba_que_ya_existe(): void
    {
        $this->seed(LotesPruebaSeeder::class);

        // A mano: se renombra y se archiva el "Lote de prueba A".
        $lote = $this->loteDePrueba('a');
        $lote->update(['nombre' => 'Renombrado a mano', 'notas' => null]);
        Lote::whereKey($lote->id)->update(['estado' => EstadoLote::Archivado]);

        $this->seed([CensoPruebaSeeder::class, LotesPruebaSeeder::class]);

        $lote->refresh();
        $this->assertSame('Renombrado a mano', $lote->nombre);
        $this->assertSame(EstadoLote::Archivado, $lote->estado);
        // No se ha creado otro "Lote de prueba A" ni se han puesto animales
        // en el archivado.
        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::count());
        $this->assertSame(0, $lote->animales()->count());
        $this->assertNull($this->animalDePrueba(20)->lote_id);
    }

    public function test_no_toca_otro_lote_con_el_mismo_nombre(): void
    {
        $this->seed(CensoPruebaSeeder::class);
        $propio = Lote::factory()->create(['nombre' => 'lote de PRUEBA a', 'notas' => 'Mío']);

        $this->seed(LotesPruebaSeeder::class);

        // No crea el suyo, no cambia el existente y no le añade animales.
        $this->assertNull($this->loteDePrueba('a'));
        $propio->refresh();
        $this->assertSame('lote de PRUEBA a', $propio->nombre);
        $this->assertSame('Mío', $propio->notas);
        $this->assertSame(0, $propio->animales()->count());
        $this->assertNull($this->animalDePrueba(20)->lote_id);

        // El resto de lotes de prueba sí se crean y reciben sus animales.
        $this->assertSame($this->loteDePrueba('b')->id, $this->animalDePrueba(1)->lote_id);
    }

    public function test_no_toca_animales_que_no_son_del_rebano_de_prueba(): void
    {
        $this->seed(CensoPruebaSeeder::class);
        $ajeno = Animal::factory()->create();

        $this->seed(LotesPruebaSeeder::class);

        $this->assertNull($ajeno->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::where('animal_id', $ajeno->id)->count());
    }

    public function test_no_toca_animales_de_prueba_que_ya_estan_en_otro_lote_o_de_baja(): void
    {
        $this->seed(CensoPruebaSeeder::class);
        $propio = Lote::factory()->create(['nombre' => 'Lote propio de prueba']);

        $enOtroLote = $this->animalDePrueba(20);
        app(CambiosLote::class)->mover([$enOtroLote->id], $propio, null, (string) Str::uuid());

        $deBaja = $this->animalDePrueba(21);
        app(Bajas::class)->darDeBaja($deBaja, [
            'motivo' => 'venta',
            'fecha' => today()->toDateString(),
            'precision_fecha' => 'exacta',
        ], null);

        $this->seed(LotesPruebaSeeder::class);

        $this->assertSame($propio->id, $enOtroLote->fresh()->lote_id);
        $this->assertNull($deBaja->fresh()->lote_id);
        $this->assertSame(0, MovimientoLote::where('animal_id', $deBaja->id)->count());
    }

    // --- Entornos ----------------------------------------------------------

    public function test_database_seeder_crea_los_lotes_en_desarrollo(): void
    {
        config(['ovidex.seeder_password' => 'clave-de-prueba']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(count(LotesPruebaSeeder::LOTES), Lote::count());
        $this->assertSame($this->totalRepartidos(), Animal::whereNotNull('lote_id')->count());
    }

    public function test_database_seeder_no_crea_lotes_en_el_entorno_de_uso(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Lote::count());
        $this->assertSame(0, MovimientoLote::count());
    }
}
