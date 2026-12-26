<?php

namespace Database\Seeders;

use App\Models\Conteo;
use App\Models\Lote;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Conteos de prueba para desarrollo, en los lotes de LotesPruebaSeeder: los
 * últimos 35 días, con un caso de cada tipo para ver el historial (ver
 * dias()). Los números son inventados.
 *
 * Si ya hay algún conteo, sea de quien sea, no crea ninguno: las fechas
 * dependen del día en que se ejecuta, y repetirlo mezclaría conteos de prueba
 * con los hechos a mano. Hoy queda siempre sin contar, para probar la
 * pantalla.
 *
 * Escribe las filas directamente, sin el servicio Conteos, porque una hora
 * adelantada depende de cuándo llegó el conteo al servidor, y aquí se inventa.
 */
class ConteosPruebaSeeder extends Seeder
{
    /** Adultos que "esperaba el censo" en cada lote (claves de LotesPruebaSeeder). */
    private const ESPERADOS = ['a' => 16, 'b' => 3, 'paridas' => 5];

    private const ULTIMO_DIA = 35;

    private int $creados = 0;

    /**
     * UUID fijo de un conteo de prueba: 3 → "00000000-0000-4000-c000-000000000003".
     */
    public static function id(int $numero): string
    {
        return '00000000-0000-4000-c000-'.str_pad((string) $numero, 12, '0', STR_PAD_LEFT);
    }

    /**
     * Lo que cambia en los días especiales, por cuántos días hace. Los demás
     * días cuadran. En cada lote:
     * - adultos, corderos: lo contado, si no es lo normal;
     * - antes: adultos de un conteo anterior del mismo día, ya corregido;
     * - adelanto: minutos que iba adelantado el móvil;
     * - null: el lote no se contó.
     * Un día con valor null no se contó.
     *
     * @return array<int, array<string, array<string, int|null>|null>|null>
     */
    private static function dias(): array
    {
        return [
            2 => ['a' => ['adultos' => 14]],                               // faltan 2
            3 => ['a' => ['antes' => 15]],                                 // corregido: 15 → 16
            4 => ['paridas' => null],                                      // incompleto: 2 de 3
            5 => ['a' => ['adultos' => 15], 'b' => ['adultos' => 4]],      // falta 1 y sobra 1
            6 => ['b' => ['adelanto' => 60]],                              // hora adelantada
            7 => null,                                                     // día sin contar
            8 => ['paridas' => ['corderos' => null]],                      // corderos sin contar
        ];
    }

    public function run(): void
    {
        if (Conteo::exists()) {
            $this->command?->warn('Ya hay conteos: no se crean los de prueba.');

            return;
        }

        // Por su UUID fijo. Puede faltar alguno (ver LotesPruebaSeeder).
        $lotes = [];
        foreach (array_keys(self::ESPERADOS) as $clave) {
            $lote = Lote::find(LotesPruebaSeeder::LOTES[$clave]['id']);
            if ($lote !== null) {
                $lotes[$clave] = $lote;
            }
        }

        // Los dos usuarios de prueba, si existen, se reparten los conteos.
        $usuarios = collect(UsuariosPruebaSeeder::USUARIOS)
            ->map(fn (array $datos) => User::where('usuario', $datos['usuario'])->first());

        $this->creados = 0;
        $especiales = self::dias();

        // Todo o nada: si quedaran a medias, otra ejecución ya no los
        // completaría.
        DB::transaction(function () use ($lotes, $usuarios, $especiales) {
            for ($dia = self::ULTIMO_DIA; $dia >= 1; $dia--) {
                if (array_key_exists($dia, $especiales) && $especiales[$dia] === null) {
                    continue;
                }

                $cambios = $especiales[$dia] ?? [];

                foreach ($lotes as $clave => $lote) {
                    if (array_key_exists($clave, $cambios) && $cambios[$clave] === null) {
                        continue;
                    }

                    $this->contar($lote, $clave, $dia, $cambios[$clave] ?? [], count($lotes), $usuarios->all());
                }
            }
        });
    }

    /**
     * Guarda el conteo de un lote en un día y, si se corrigió, el anterior.
     *
     * @param  array<string, int|null>  $cambios
     * @param  array<int, User|null>  $usuarios
     */
    private function contar(Lote $lote, string $clave, int $dia, array $cambios, int $previstos, array $usuarios): void
    {
        // A las 19:00 UTC: por la tarde en España, en verano y en invierno.
        $momento = Carbon::today('UTC')->subDays($dia)->setTime(19, 0);

        // Los corderos van cambiando un poco, para que el gráfico tenga forma.
        $corderos = $lote->cuenta_corderos ? 4 + intdiv(self::ULTIMO_DIA - $dia, 7) : null;

        if (isset($cambios['antes'])) {
            $this->guardar($lote, $momento, $momento, $cambios['antes'], $corderos, self::ESPERADOS[$clave], $previstos, $usuarios[0]);
            $momento = $momento->copy()->addMinutes(20);
        }

        $this->guardar(
            $lote,
            $momento->copy()->addMinutes($cambios['adelanto'] ?? 0),
            $momento,
            $cambios['adultos'] ?? self::ESPERADOS[$clave],
            array_key_exists('corderos', $cambios) ? $cambios['corderos'] : $corderos,
            self::ESPERADOS[$clave],
            $previstos,
            // El conteo corregido, de la otra persona; el resto, por lotes.
            $usuarios[isset($cambios['antes']) || $clave === 'b' ? 1 : 0],
        );
    }

    private function guardar(Lote $lote, Carbon $contadoEl, Carbon $ordenadoEl, int $adultos, ?int $corderos, int $esperados, int $previstos, ?User $autor): void
    {
        $conteo = new Conteo([
            'id' => self::id(++$this->creados),
            'lote_id' => $lote->id,
            'fecha' => $ordenadoEl->toDateString(),
            'contado_el' => $contadoEl,
            'adultos' => $adultos,
            'corderos' => $corderos,
            'adultos_esperados' => $esperados,
            'lotes_previstos' => $previstos,
        ]);

        // No son asignables en bloque: se ponen a mano.
        $conteo->ordenado_el = $ordenadoEl;
        $conteo->creado_por = $autor?->id;
        $conteo->save();
    }
}
