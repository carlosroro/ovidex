<?php

namespace Database\Seeders;

use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\CambiosLote;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Lotes de prueba para desarrollo, con los animales del rebaño de prueba
 * (CensoPruebaSeeder) repartidos en ellos.
 *
 * Se puede ejecutar varias veces y no toca nada que no haya creado él:
 *
 * - Cada lote tiene un UUID fijo. Si ya existe un lote con ese UUID, no se
 *   modifica (aunque se haya renombrado o archivado a mano). Si ya existe
 *   OTRO lote con el mismo nombre, el de prueba no se crea y tampoco se
 *   colocan animales en él.
 * - Solo se colocan animales del rebaño de prueba (los UUID fijos de
 *   CensoPruebaSeeder), y solo si están activos, no tienen lote y nunca han
 *   tenido un movimiento de lote. Un animal que ya se ha movido alguna vez
 *   (a mano o en una ejecución anterior) se deja donde esté.
 *
 * El reparto usa el servicio CambiosLote, así que también genera historial.
 */
class LotesPruebaSeeder extends Seeder
{
    /**
     * Lotes de prueba, por una clave interna. Nombres claramente inventados.
     */
    public const LOTES = [
        'a' => [
            'id' => '00000000-0000-4000-a000-000000000001',
            'nombre' => 'Lote de prueba A',
            'cuenta_corderos' => false,
            'estado' => EstadoLote::Activo,
            'notas' => 'Lote inventado para desarrollo.',
        ],
        'b' => [
            'id' => '00000000-0000-4000-a000-000000000002',
            'nombre' => 'Lote de prueba B',
            'cuenta_corderos' => false,
            'estado' => EstadoLote::Activo,
            'notas' => null,
        ],
        'paridas' => [
            'id' => '00000000-0000-4000-a000-000000000003',
            'nombre' => 'Paridas de prueba',
            'cuenta_corderos' => true,
            'estado' => EstadoLote::Activo,
            'notas' => 'Lote inventado en el que se cuentan corderos.',
        ],
        'archivado' => [
            'id' => '00000000-0000-4000-a000-000000000004',
            'nombre' => 'Lote de prueba archivado',
            'cuenta_corderos' => false,
            'estado' => EstadoLote::Archivado,
            'notas' => 'Lote inventado, archivado y sin animales.',
        ],
    ];

    /**
     * Reparto fijo: número del rebaño de prueba (ver CensoPruebaSeeder) →
     * clave del lote. Los que no aparecen (27 a 30) se quedan sin lote.
     *
     * @return array<string, array<int, int>>
     */
    public static function reparto(): array
    {
        return [
            'b' => [1, 2, 3, 4],              // los machos
            'paridas' => range(5, 10),        // parte de las ovejas adultas
            'a' => range(11, 26),             // el resto de adultas y las jóvenes
        ];
    }

    public function run(CambiosLote $cambios): void
    {
        // Lotes y movimientos quedan a nombre del primer usuario de prueba,
        // si existe (igual que el censo de prueba).
        $autor = User::where('usuario', UsuariosPruebaSeeder::USUARIOS[0]['usuario'])->first();

        // Lotes de prueba que se pueden usar en esta ejecución.
        $lotes = [];
        foreach (self::LOTES as $clave => $datos) {
            $lote = $this->loteDePrueba($datos, $autor);
            if ($lote !== null) {
                $lotes[$clave] = $lote;
            }
        }

        foreach (self::reparto() as $clave => $numeros) {
            $lote = $lotes[$clave] ?? null;

            // Sin su lote (otro con el mismo nombre) o archivado a mano: no
            // se colocan animales.
            if ($lote === null || ! $lote->estaActivo()) {
                continue;
            }

            $ids = $this->animalesSinTocar($numeros);
            if ($ids !== []) {
                $cambios->mover($ids, $lote, $autor, (string) Str::uuid());
            }
        }
    }

    /**
     * Devuelve el lote de prueba: el que ya existe con su UUID (sin tocarlo)
     * o uno nuevo. Devuelve null si otro lote ya usa su nombre.
     *
     * @param  array<string, mixed>  $datos
     */
    private function loteDePrueba(array $datos, ?User $autor): ?Lote
    {
        $existente = Lote::find($datos['id']);
        if ($existente !== null) {
            return $existente;
        }

        // Misma comparación que la validación de la API (sin distinguir
        // mayúsculas, también en SQLite): ver DatosLoteRequest.
        $nombreOcupado = Lote::where('nombre', $datos['nombre'])
            ->orWhereRaw('LOWER(nombre) = LOWER(?)', [$datos['nombre']])
            ->exists();

        if ($nombreOcupado) {
            $this->command?->warn("Ya existe otro lote llamado \"{$datos['nombre']}\": no se crea el de prueba.");

            return null;
        }

        $lote = new Lote([
            'id' => $datos['id'],
            'nombre' => $datos['nombre'],
            'notas' => $datos['notas'],
            'cuenta_corderos' => $datos['cuenta_corderos'],
        ]);

        // Estado y auditoría no son asignables en bloque: se ponen a mano.
        $lote->estado = $datos['estado'];
        $lote->creado_por = $autor?->id;
        $lote->modificado_por = $autor?->id;
        $lote->save();

        return $lote;
    }

    /**
     * UUID de los animales del rebaño de prueba con esos números que se
     * pueden colocar: activos, sin lote y sin ningún movimiento de lote.
     *
     * @param  array<int, int>  $numeros
     * @return array<int, string>
     */
    private function animalesSinTocar(array $numeros): array
    {
        // Por su UUID fijo, no por el crotal: así se encuentran aunque se les
        // haya cambiado el crotal a mano.
        $ids = array_map(fn (int $numero) => CensoPruebaSeeder::id($numero), $numeros);

        return Animal::whereKey($ids)
            ->where('estado', EstadoAnimal::Activa)
            ->whereNull('lote_id')
            ->whereDoesntHave('movimientosLote')
            ->pluck('id')
            ->all();
    }
}
