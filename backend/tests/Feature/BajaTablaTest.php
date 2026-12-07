<?php

namespace Tests\Feature;

use App\Models\Animal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Red de seguridad de la tabla "bajas": la columna generada
 * animal_vigente_id con índice único impide, en la propia base de datos, que
 * un animal tenga dos bajas vigentes, pero deja guardar varias anuladas.
 *
 * Inserta las filas directamente (sin el modelo ni el servicio) para probar
 * solo lo que hace la base de datos.
 */
class BajaTablaTest extends TestCase
{
    use RefreshDatabase;

    private function insertarBaja(Animal $animal, bool $anulada = false): void
    {
        DB::table('bajas')->insert([
            'id' => (string) Str::uuid(),
            'animal_id' => $animal->id,
            'motivo' => 'venta',
            'fecha' => '2026-01-10',
            'precision_fecha' => 'exacta',
            'anulada_el' => $anulada ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_la_columna_generada_vale_el_animal_solo_si_la_baja_esta_vigente(): void
    {
        $animal = Animal::factory()->create();
        $this->insertarBaja($animal, anulada: true);
        $this->insertarBaja($animal);

        $this->assertEqualsCanonicalizing(
            [null, $animal->id],
            DB::table('bajas')->pluck('animal_vigente_id')->all(),
        );
    }

    public function test_no_admite_dos_bajas_vigentes_del_mismo_animal(): void
    {
        $animal = Animal::factory()->create();
        $this->insertarBaja($animal);

        $this->expectException(QueryException::class);
        $this->insertarBaja($animal);
    }

    public function test_admite_varias_bajas_anuladas_y_una_vigente(): void
    {
        $animal = Animal::factory()->create();
        $this->insertarBaja($animal, anulada: true);
        $this->insertarBaja($animal, anulada: true);
        $this->insertarBaja($animal);

        $this->assertSame(3, DB::table('bajas')->where('animal_id', $animal->id)->count());
    }

    public function test_bajas_vigentes_de_animales_distintos(): void
    {
        $this->insertarBaja(Animal::factory()->create());
        $this->insertarBaja(Animal::factory()->create());

        $this->assertSame(2, DB::table('bajas')->count());
    }

    public function test_anular_la_vigente_deja_registrar_otra(): void
    {
        $animal = Animal::factory()->create();
        $this->insertarBaja($animal);

        DB::table('bajas')->where('animal_id', $animal->id)->update(['anulada_el' => now()]);
        $this->insertarBaja($animal);

        $this->assertSame(1, DB::table('bajas')->whereNull('anulada_el')->count());
    }
}
