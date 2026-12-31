<?php

namespace Tests\Feature;

use App\Enums\CategoriaMaterial;
use App\Models\CambioMaterial;
use App\Models\Material;
use App\Models\OperacionMaterial;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MaterialPruebaSeeder;
use Database\Seeders\UsuariosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaterialPruebaSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ovidex.seeder_password' => 'clave-de-prueba']);
    }

    private function sembrar(): void
    {
        $this->seed([UsuariosPruebaSeeder::class, MaterialPruebaSeeder::class]);
    }

    public function test_crea_un_caso_de_cada_tipo(): void
    {
        $this->sembrar();
        $materiales = Material::all();

        $this->assertEqualsCanonicalizing(
            array_column(CategoriaMaterial::cases(), 'value'),
            $materiales->pluck('categoria.value')->unique()->values()->all(),
        );
        $this->assertTrue($materiales->contains(fn (Material $material) => $material->precio_unitario === null));
        $this->assertTrue($materiales->contains('precio_unitario', '33.333333'));
        $this->assertSame(1, $materiales->where('archivado', true)->count());

        // Mismo nombre, pero cada uno con su carpeta de fotos.
        $repetidos = $materiales->where('nombre', 'Comedero de prueba');
        $this->assertCount(2, $repetidos);
        $this->assertCount(2, $repetidos->map->carpetaFotos()->unique());

        // Historial con un cambio aplicado en parte.
        $conHistorial = Material::findOrFail(MaterialPruebaSeeder::id(5));
        $this->assertSame([9, 'Nave de prueba 2', 'regular'], [
            $conHistorial->cantidad, $conHistorial->ubicacion, $conHistorial->estado->value,
        ]);
        $this->assertSame(['cantidad'], CambioMaterial::where('aplicado', false)->pluck('campo')->all());
    }

    public function test_ejecutarlo_otra_vez_no_duplica_ni_deshace_lo_cambiado_a_mano(): void
    {
        $this->sembrar();
        $cuentas = fn () => [Material::count(), OperacionMaterial::count(), CambioMaterial::count()];
        $antes = $cuentas();
        Material::whereKey(MaterialPruebaSeeder::id(1))->update(['cantidad' => 99]);

        $this->sembrar();

        $this->assertSame($antes, $cuentas());
        $this->assertSame(99, Material::findOrFail(MaterialPruebaSeeder::id(1))->cantidad);
    }

    public function test_sin_los_usuarios_de_prueba_no_crea_nada(): void
    {
        $this->seed(MaterialPruebaSeeder::class);

        $this->assertSame(0, Material::count());
    }

    public function test_database_seeder_lo_crea_en_desarrollo_a_nombre_de_los_dos_usuarios(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(9, Material::count());
        $this->assertSame(2, OperacionMaterial::distinct()->count('creado_por'));
    }

    public function test_database_seeder_no_lo_crea_en_el_entorno_de_uso(): void
    {
        $this->app['env'] = 'production';

        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertSuccessful();

        $this->assertSame(0, Material::count());
    }
}
