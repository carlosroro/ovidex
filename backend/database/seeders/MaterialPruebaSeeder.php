<?php

namespace Database\Seeders;

use App\Models\Material;
use App\Models\User;
use App\Servicios\Materiales;
use Illuminate\Database\Seeder;

/**
 * Material de prueba para desarrollo, claramente inventado: uno de cada
 * categoría y un caso de cada tipo (ver materiales()).
 *
 * Usa el servicio Materiales con identificadores y horas fijos, así que
 * ejecutarlo otra vez es un reenvío: no duplica nada ni deshace lo que se haya
 * cambiado a mano.
 */
class MaterialPruebaSeeder extends Seeder
{
    /**
     * UUID fijo de un material de prueba: 3 →
     * "00000003-0000-4000-8000-000000000003". El principio cambia a propósito:
     * forma parte del nombre de la carpeta de fotos.
     */
    public static function id(int $numero): string
    {
        return sprintf('%08d-0000-4000-8000-%012d', $numero, $numero);
    }

    private static function idCambio(int $numero): string
    {
        return sprintf('%08d-0000-4000-9000-%012d', $numero, $numero);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function materiales(): array
    {
        return [
            1 => [
                'nombre' => 'Tablones de prueba', 'categoria' => 'tablones', 'cantidad' => 20,
                'ubicacion' => 'Nave de prueba 1', 'estado' => 'bueno', 'precio_unitario' => '2.5',
            ],
            // Sin precio y para reparar.
            2 => [
                'nombre' => 'Dornajo de prueba', 'categoria' => 'dornajos', 'cantidad' => 4,
                'ubicacion' => 'Nave de prueba 2', 'estado' => 'para_reparar', 'notas' => 'Nota inventada: falta una pata.',
            ],
            // 100 € entre 3: no divide exacto.
            3 => [
                'nombre' => 'Comedero de prueba', 'categoria' => 'comederos', 'cantidad' => 3,
                'ubicacion' => 'Nave de prueba 1', 'estado' => 'bueno', 'precio_unitario' => '33.333333',
                'fecha_compra' => ['fecha' => '2021-01-01', 'precision' => 'anio'],
            ],
            // El mismo nombre que el anterior.
            4 => [
                'nombre' => 'Comedero de prueba', 'categoria' => 'comederos', 'cantidad' => 5,
                'ubicacion' => 'Nave de prueba 2', 'estado' => 'nuevo', 'precio_unitario' => '45.9',
                'fecha_compra' => ['fecha' => '2024-05-14', 'precision' => 'exacta'],
            ],
            // Con historial (ver cambios()).
            5 => [
                'nombre' => 'Bebedero de prueba', 'categoria' => 'bebederos', 'cantidad' => 10,
                'ubicacion' => 'Nave de prueba 1', 'estado' => 'nuevo', 'precio_unitario' => '18',
            ],
            // Precio cero: no costó nada, que no es lo mismo que no saberlo.
            6 => [
                'nombre' => 'Pala de prueba', 'categoria' => 'herramientas', 'cantidad' => 2,
                'estado' => 'regular', 'precio_unitario' => '0',
            ],
            7 => [
                'nombre' => 'Máquina de prueba', 'categoria' => 'maquinaria', 'cantidad' => 1,
                'ubicacion' => 'Almacén de prueba', 'estado' => 'bueno', 'precio_unitario' => '1234.5',
                'fecha_compra' => ['fecha' => '2023-09-01', 'precision' => 'mes'],
            ],
            8 => [
                'nombre' => 'Cuerda de prueba', 'categoria' => 'otros', 'cantidad' => 7, 'estado' => 'nuevo',
            ],
            // Archivado (ver cambios()): su precio no cuenta en el valor.
            9 => [
                'nombre' => 'Escalera archivada de prueba', 'categoria' => 'herramientas', 'cantidad' => 1,
                'estado' => 'para_reparar', 'precio_unitario' => '60',
            ],
        ];
    }

    /**
     * Cambios, en el orden en que llegan: [material, hora, usuario, campos].
     *
     * @return array<int, array{int, string, int, array<string, mixed>}>
     */
    private static function cambios(): array
    {
        return [
            1 => [5, '2025-03-02T10:00:00+01:00', 0, ['cantidad' => 8]],
            2 => [5, '2025-03-02T10:05:00+01:00', 1, ['cantidad' => 9, 'estado' => 'regular']],
            // Se hizo antes que el anterior pero llega después: la cantidad
            // no se aplica y la ubicación sí.
            3 => [5, '2025-03-02T10:02:00+01:00', 0, ['cantidad' => 7, 'ubicacion' => 'Nave de prueba 2']],
            4 => [9, '2025-03-03T10:00:00+01:00', 1, ['archivado' => true]],
        ];
    }

    public function run(Materiales $servicio): void
    {
        $usuarios = array_map(
            fn (array $datos) => User::where('usuario', $datos['usuario'])->first(),
            UsuariosPruebaSeeder::USUARIOS,
        );

        // El historial necesita un autor.
        if (in_array(null, $usuarios, true)) {
            $this->command?->warn('Faltan los usuarios de prueba: no se crea el material de prueba.');

            return;
        }

        foreach (self::materiales() as $numero => $campos) {
            $servicio->crear(self::id($numero), '2025-03-01T10:00:00+01:00', $campos, $usuarios[0]);
        }

        foreach (self::cambios() as $numero => [$material, $hora, $usuario, $campos]) {
            $servicio->cambiar(
                Material::findOrFail(self::id($material)), self::idCambio($numero), $hora, $campos, $usuarios[$usuario],
            );
        }
    }
}
