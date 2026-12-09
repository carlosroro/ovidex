<?php

namespace Tests\Feature;

use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Enums\MotivoBaja;
use App\Enums\PrecisionFecha;
use App\Exceptions\CargaConErrores;
use App\Exceptions\CensoCambiado;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\CambiosLote;
use App\Servicios\CargaCenso\CargaCenso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\ComprobarBajas;
use Tests\Soporte\FilasDeCarga;
use Tests\TestCase;

/**
 * Importación de la carga (CargaCenso::importar), sin la API: todo o nada,
 * madre y padre en cualquier fila, bajas, lotes y cargas repetidas.
 */
class CargaCensoImportarTest extends TestCase
{
    use ComprobarBajas, FilasDeCarga, RefreshDatabase;

    private User $usuario;

    private Lote $lote;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usuario = User::factory()->create();
        $this->lote = Lote::factory()->create(['nombre' => 'Lote de prueba A']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $filas
     * @return array<string, int>
     */
    private function importar(array $filas): array
    {
        return app(CargaCenso::class)->importar($filas, $this->usuario);
    }

    private function assertNadaGuardado(): void
    {
        $this->assertSame(0, Animal::count());
        $this->assertSame(0, Baja::count());
        $this->assertSame(0, MovimientoLote::count());
    }

    /**
     * Archivo de ejemplo: la cría (fila 2) va antes que su madre (fila 3) y
     * que su padre (fila 5); la madre va al lote; la fila 4 es una oveja
     * muerta.
     *
     * @return array<int, array<string, mixed>>
     */
    private function archivoDeEjemplo(): array
    {
        return [
            $this->fila(2, [
                'Fecha de nacimiento' => '10/04/2023',
                'Madre' => $this->crotal(2),
                'Padre' => $this->crotal(4),
            ]),
            $this->fila(3, [
                'Fecha de nacimiento' => '2019',
                'Origen' => 'Comprada',
                'Fecha de compra' => '03/2020',
                'Lote' => 'lote de prueba a',
            ]),
            $this->filaHistorica(4),
            $this->fila(5, ['Sexo' => 'Macho', 'Reproductor' => 'Sí']),
        ];
    }

    // --- Carga correcta ---------------------------------------------------------

    public function test_carga_correcta(): void
    {
        $filas = $this->archivoDeEjemplo();

        $this->assertSame(['creados' => 4, 'activos' => 3, 'bajas' => 1, 'omitidos' => 0], $this->importar($filas));

        // Cada animal con el identificador que envió el navegador.
        $cria = Animal::findOrFail($filas[0]['id']);
        $madre = Animal::findOrFail($filas[1]['id']);
        $muerta = Animal::findOrFail($filas[2]['id']);
        $padre = Animal::findOrFail($filas[3]['id']);

        // Madre y padre en filas posteriores a la de la cría.
        $this->assertSame($madre->id, $cria->madre_id);
        $this->assertSame($padre->id, $cria->padre_id);
        $this->assertTrue($padre->reproductor);

        // Compra aproximada.
        $this->assertSame('2020-03-01', $madre->fecha_compra->toDateString());
        $this->assertSame(PrecisionFecha::Mes, $madre->precision_compra);

        // Lote con su movimiento de entrada.
        $this->assertSame($this->lote->id, $madre->lote_id);
        $movimiento = MovimientoLote::where('animal_id', $madre->id)->sole();
        $this->assertNull($movimiento->lote_origen_id);
        $this->assertSame($this->lote->id, $movimiento->lote_destino_id);
        $this->assertSame($this->usuario->id, $movimiento->creado_por);

        // Alta histórica con su baja, con el identificador enviado.
        $this->assertSame(EstadoAnimal::Baja, $muerta->estado);
        $baja = Baja::findOrFail($filas[2]['baja_id']);
        $this->assertSame($muerta->id, $baja->animal_id);
        $this->assertSame(MotivoBaja::Muerte, $baja->motivo);
        $this->assertSame('2019-01-01', $baja->fecha->toDateString());

        // Auditoría: el usuario de la sesión.
        foreach ([$cria, $madre, $muerta, $padre] as $animal) {
            $this->assertSame($this->usuario->id, $animal->creado_por);
            $this->assertSame($this->usuario->id, $animal->modificado_por);
        }
        $this->assertSame($this->usuario->id, $baja->creado_por);

        $this->assertEstadoYBajasCoinciden();
    }

    public function test_madre_del_censo(): void
    {
        $madre = Animal::factory()->create(['codigo_oficial' => $this->crotalNormalizado(99)]);
        $filas = [$this->fila(2, ['Madre' => $this->crotal(99)])];

        $this->importar($filas);

        $this->assertSame($madre->id, Animal::findOrFail($filas[0]['id'])->madre_id);
    }

    // --- Todo o nada ---------------------------------------------------------------

    public function test_una_fila_con_errores_no_guarda_nada(): void
    {
        $filas = $this->archivoDeEjemplo();
        $filas[] = $this->fila(6, ['Sexo' => 'Cordero']);

        try {
            $this->importar($filas);
            $this->fail('Debía rechazar la carga');
        } catch (CargaConErrores $e) {
            $fila = collect($e->resultado['filas'])->firstWhere('fila', 6);
            $this->assertSame('error', $fila['resultado']);
            $this->assertSame(1, $e->resultado['resumen']['con_errores']);
        }

        $this->assertNadaGuardado();
    }

    public function test_lote_archivado_entre_la_vista_previa_y_la_confirmacion(): void
    {
        $filas = $this->archivoDeEjemplo();
        $this->assertSame(0, app(CargaCenso::class)->validar($filas)['resumen']['con_errores']);

        // Otra persona archiva el lote (está vacío, así que se puede).
        app(CambiosLote::class)->archivar($this->lote, $this->usuario);
        $this->assertSame(EstadoLote::Archivado, $this->lote->fresh()->estado);

        try {
            $this->importar($filas);
            $this->fail('Debía rechazar la carga');
        } catch (CargaConErrores $e) {
            $fila = (array) collect($e->resultado['filas'])->firstWhere('fila', 3)['errores'];
            $this->assertSame(['Lote' => ['Ese lote está archivado.']], $fila);
        }

        $this->assertNadaGuardado();
    }

    public function test_si_falla_al_guardar_no_queda_nada(): void
    {
        // Simula que otra carga guarda el crotal de la última fila justo
        // antes que esta: el índice único lo rechaza a mitad de la carga.
        $ultima = $this->crotalNormalizado(4);
        Animal::creating(function (Animal $animal) use ($ultima) {
            if ($animal->codigo_oficial === $ultima) {
                DB::table('animales')->insert([
                    'id' => (string) Str::uuid(),
                    'codigo_oficial' => $ultima,
                    'sexo' => 'macho',
                    'precision_nacimiento' => 'desconocida',
                    'estado' => 'activa',
                ]);
            }
        });

        try {
            $this->importar($this->archivoDeEjemplo());
            $this->fail('Debía rechazar la carga');
        } catch (CensoCambiado $e) {
            $this->assertSame('El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.', $e->getMessage());
        }

        // Ni los animales ya creados, ni la baja, ni el movimiento, ni el
        // animal "de la otra carga" (era de la misma transacción de prueba).
        $this->assertNadaGuardado();
    }

    // --- Cargas repetidas ----------------------------------------------------------

    public function test_el_mismo_archivo_dos_veces(): void
    {
        $filas = $this->archivoDeEjemplo();
        $this->importar($filas);

        // Al volver a leerlo, el navegador genera identificadores nuevos.
        $otraVez = array_map(fn (array $f) => [...$f, 'id' => (string) Str::uuid(), 'baja_id' => (string) Str::uuid()], $filas);

        $this->assertSame(['creados' => 0, 'activos' => 0, 'bajas' => 0, 'omitidos' => 4], $this->importar($otraVez));
        $this->assertSame(4, Animal::count());
        $this->assertSame(1, Baja::count());
        $this->assertSame(1, MovimientoLote::count());
    }

    public function test_confirmacion_enviada_dos_veces(): void
    {
        $filas = $this->archivoDeEjemplo();
        $this->importar($filas);

        $this->assertSame(0, $this->importar($filas)['creados']);
        $this->assertSame(4, Animal::count());
    }

    public function test_ampliar_el_archivo_y_volver_a_cargarlo(): void
    {
        $filas = $this->archivoDeEjemplo();
        $this->importar($filas);

        $filas[] = $this->fila(6, ['Madre' => $this->crotal(2)]);

        $this->assertSame(['creados' => 1, 'activos' => 1, 'bajas' => 0, 'omitidos' => 4], $this->importar($filas));
        // Su madre ya estaba en el censo por la primera carga.
        $this->assertSame($filas[1]['id'], Animal::findOrFail($filas[4]['id'])->madre_id);
    }
}
