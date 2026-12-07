<?php

namespace Database\Seeders;

use App\Enums\CausaMuerte;
use App\Enums\EstadoAnimal;
use App\Enums\MotivoBaja;
use App\Enums\Origen;
use App\Enums\PrecisionFecha;
use App\Enums\Sexo;
use App\Enums\TipoElectronico;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\User;
use App\Servicios\Bajas;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Bajas de prueba para desarrollo, con el servicio Bajas (el mismo que usa la
 * API), así que el estado de cada animal y su baja siempre coinciden.
 *
 * - Da de baja unos pocos animales fijos del rebaño de prueba
 *   (CensoPruebaSeeder): una venta, una muerte con causa y detalle y un
 *   sacrificio con fecha aproximada. Dos de ellos están en un lote
 *   (LotesPruebaSeeder) y lo conservan, como cualquier baja.
 * - Crea dos altas históricas: animales que ya no están en el rebaño, con
 *   crotales de prueba fuera del rango del rebaño (901 y 902). Una tiene la
 *   fecha de baja aproximada y datos sin saber.
 *
 * Se puede ejecutar varias veces y no toca nada que no haya creado él. Todas
 * las bajas y los animales históricos tienen UUID fijos:
 * - Un animal del rebaño solo se da de baja si existe, sigue activo y NUNCA ha
 *   tenido una baja. Si se le anula la baja a mano en desarrollo, no se
 *   vuelve a dar de baja.
 * - Un alta histórica no se crea si ya existe su animal (por UUID), si otro
 *   animal usa su crotal o si ya existe su baja.
 */
class BajasPruebaSeeder extends Seeder
{
    /**
     * Números (ver CensoPruebaSeeder) de los animales del rebaño que se dan de
     * baja. Sus datos, en bajasDelRebano(): 30 venta, 22 muerte (lote A) y
     * 4 sacrificio (lote B).
     */
    public const DEL_REBANO = [30, 22, 4];

    /** Números de crotal de las altas históricas. */
    public const HISTORICAS = [901, 902];

    /**
     * UUID fijo de una baja de prueba: 3 → "00000000-0000-4000-b000-000000000003".
     */
    public static function idBaja(int $numero): string
    {
        return '00000000-0000-4000-b000-'.str_pad((string) $numero, 12, '0', STR_PAD_LEFT);
    }

    public function run(Bajas $bajas): void
    {
        // Quedan a nombre del primer usuario de prueba, si existe.
        $autor = User::where('usuario', UsuariosPruebaSeeder::USUARIOS[0]['usuario'])->first();

        foreach ($this->bajasDelRebano() as $numero => $datosBaja) {
            $animal = Animal::find(CensoPruebaSeeder::id($numero));

            if ($animal === null
                || $animal->estado !== EstadoAnimal::Activa
                || $animal->bajas()->exists()
                || Baja::whereKey($datosBaja['id'])->exists()) {
                continue;
            }

            $bajas->darDeBaja($animal, $datosBaja, $autor);
        }

        foreach ($this->historicas() as $numero => [$datosAnimal, $datosBaja]) {
            $id = CensoPruebaSeeder::id($numero);
            $codigo = CensoPruebaSeeder::codigo($numero);

            if (Animal::whereKey($id)->exists() || Baja::whereKey($datosBaja['id'])->exists()) {
                continue;
            }

            if (Animal::where('codigo_oficial', $codigo)->exists()) {
                $this->command?->warn("Ya existe otro animal con el crotal {$codigo}: no se crea el alta histórica de prueba.");

                continue;
            }

            $animal = new Animal(['id' => $id, 'codigo_oficial' => $codigo, ...$datosAnimal]);
            $animal->creado_por = $autor?->id;
            $animal->modificado_por = $autor?->id;

            $bajas->registrarHistorica($animal, $datosBaja, $autor);
        }
    }

    /**
     * Las fechas son siempre posteriores al nacimiento y a la compra de cada
     * animal (ver CensoPruebaSeeder).
     *
     * @return array<int, array<string, mixed>>
     */
    private function bajasDelRebano(): array
    {
        $hoy = Carbon::today();

        return [
            // Sin lote, comprada: vendida hace 20 días.
            30 => [
                'id' => self::idBaja(1),
                'motivo' => MotivoBaja::Venta,
                'fecha' => $hoy->copy()->subDays(20)->toDateString(),
                'precision_fecha' => PrecisionFecha::Exacta,
                'causa' => null,
                'detalle' => 'Venta inventada para desarrollo.',
            ],
            // En el lote A: muerta hace dos meses.
            22 => [
                'id' => self::idBaja(2),
                'motivo' => MotivoBaja::Muerte,
                'fecha' => $hoy->copy()->subMonths(2)->toDateString(),
                'precision_fecha' => PrecisionFecha::Exacta,
                'causa' => CausaMuerte::Enfermedad,
                'detalle' => 'Detalle inventado de la enfermedad.',
            ],
            // En el lote B (macho no reproductor): sacrificado hace unos
            // tres meses, sin saber el día.
            4 => [
                'id' => self::idBaja(3),
                'motivo' => MotivoBaja::Sacrificio,
                'fecha' => $hoy->copy()->subMonths(3)->startOfMonth()->toDateString(),
                'precision_fecha' => PrecisionFecha::Mes,
                'causa' => null,
                'detalle' => null,
            ],
        ];
    }

    /**
     * Altas históricas: número de crotal → [datos del animal, datos de la baja].
     *
     * @return array<int, array{array<string, mixed>, array<string, mixed>}>
     */
    private function historicas(): array
    {
        $hoy = Carbon::today();

        return [
            // Con todos los datos: murió de vieja hace algo más de un año.
            901 => [
                [
                    'tipo_electronico' => TipoElectronico::Bolo,
                    'nombre_o_numero' => 'Histórica Prueba 901',
                    'sexo' => Sexo::Hembra,
                    'raza' => 'Raza de prueba A',
                    'fecha_nacimiento' => $hoy->copy()->subYears(10)->subMonths(2)->toDateString(),
                    'precision_nacimiento' => PrecisionFecha::Exacta,
                    'origen' => Origen::Nacida,
                    'notas' => 'Alta histórica inventada para desarrollo.',
                ],
                [
                    'id' => self::idBaja(4),
                    'motivo' => MotivoBaja::Muerte,
                    'fecha' => $hoy->copy()->subYear()->subMonths(4)->toDateString(),
                    'precision_fecha' => PrecisionFecha::Exacta,
                    'causa' => CausaMuerte::Vejez,
                    'detalle' => null,
                ],
            ],
            // Rellenada de memoria: sin identificador electrónico, sin origen,
            // nacimiento desconocido y vendida "hace cinco años".
            902 => [
                [
                    'tipo_electronico' => null,
                    'sexo' => Sexo::Hembra,
                    'fecha_nacimiento' => null,
                    'precision_nacimiento' => PrecisionFecha::Desconocida,
                    'origen' => null,
                ],
                [
                    'id' => self::idBaja(5),
                    'motivo' => MotivoBaja::Venta,
                    'fecha' => $hoy->copy()->subYears(5)->startOfYear()->toDateString(),
                    'precision_fecha' => PrecisionFecha::Anio,
                    'causa' => null,
                    'detalle' => null,
                ],
            ],
        ];
    }
}
