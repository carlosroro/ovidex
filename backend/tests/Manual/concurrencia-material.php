<?php

/*
 * Comprobación manual en MariaDB: peticiones de material que llegan a la vez.
 * Instrucciones en el README.md de esta carpeta.
 *
 * - Este proceso hace de "petición 1": abre una transacción, usa el servicio
 *   Materiales y NO la termina, así que sus bloqueos siguen puestos.
 * - Lanza un segundo proceso (concurrencia-material-hijo.php), la "petición
 *   2", que llama a la API de verdad.
 * - Espera a ver en MariaDB que la petición 2 está esperando, y entonces
 *   termina la transacción de la petición 1.
 *
 * Usa la conexión configurada en .env (no lleva credenciales escritas) y una
 * carpeta de fotos temporal. Crea un usuario y un material por escenario, y
 * al final (también si algo falla) borra SOLO eso.
 */

use App\Models\Actividad;
use App\Models\CambioMaterial;
use App\Models\Foto;
use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use App\Servicios\AlmacenFotos;
use App\Servicios\Materiales;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// --- Protecciones -----------------------------------------------------------

if (! app()->environment('local')) {
    echo 'Esta comprobación solo se ejecuta en el entorno de desarrollo (APP_ENV=local).'.PHP_EOL;

    return;
}

if (! in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
    echo 'Esta comprobación necesita MariaDB: con '.DB::getDriverName().' los bloqueos no se aplican.'.PHP_EOL;

    return;
}

// --- Datos de prueba --------------------------------------------------------

$sufijo = Str::lower(Str::random(6));

// Carpeta de fotos propia: no se toca la de desarrollo.
$carpetaFotos = str_replace('\\', '/', sys_get_temp_dir())."/ovidex-concurrencia-$sufijo";
File::makeDirectory($carpetaFotos);
config(['filesystems.disks.fotos.root' => $carpetaFotos]);
Storage::forgetDisk('fotos');

$usuario = User::factory()->create(['nombre' => 'Prueba concurrencia', 'usuario' => "prueba_concurrencia_$sufijo"]);
$servicio = app(Materiales::class);
$creados = [];

$hora = fn (int $minutos) => now()->addMinutes($minutos)->toIso8601String();

/* Cuerpo de un alta. Apunta su id para borrarlo al final. */
$datosAlta = function () use ($sufijo, $hora, &$creados): array {
    $creados[] = $id = (string) Str::uuid();

    return ['id' => $id, 'cambiado_el' => $hora(-60), 'campos' => [
        'nombre' => "Material prueba concurrencia $sufijo",
        'categoria' => 'otros',
        'cantidad' => 10,
        'ubicacion' => 'Nave de prueba 1',
        'estado' => 'bueno',
    ]];
};

$datosCambio = fn (int $minutos, array $campos): array => [
    'id' => (string) Str::uuid(), 'cambiado_el' => $hora($minutos), 'campos' => $campos,
];

$crear = fn (array $datos): Material => $servicio
    ->crear($datos['id'], $datos['cambiado_el'], $datos['campos'], $usuario)['material'];

$cambiar = fn (Material $material, array $datos) => $servicio
    ->cambiar($material, $datos['id'], $datos['cambiado_el'], $datos['campos'], $usuario);

// --- Ayudas -----------------------------------------------------------------

/*
 * Lanza la petición 2 en segundo plano. El comando va como lista (sin pasar
 * por la consola): no hay que preocuparse por comillas ni espacios.
 */
$lanzar = function (string $ruta, array $cuerpo, bool $conFoto = false) use ($usuario, $carpetaFotos): array {
    $script = str_replace('\\', '/', __DIR__).'/concurrencia-material-hijo.php';
    $proceso = proc_open(
        [PHP_BINARY, 'artisan', 'tinker', '--execute=require \''.$script.'\';'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        base_path(),
        array_merge(getenv(), [
            'PRUEBA_USUARIO' => $usuario->id,
            'PRUEBA_RUTA' => $ruta,
            'PRUEBA_CUERPO' => json_encode($cuerpo),
            'PRUEBA_CON_FOTO' => $conFoto ? '1' : '0',
            'PRUEBA_CARPETA_FOTOS' => $carpetaFotos,
        ]),
    );

    return [$proceso, $tuberias];
};

/*
 * ¿Está la petición 2 esperando? Se pregunta hasta 20 s o hasta que termine.
 * Devuelve el principio de la consulta en la que espera, o null (ver
 * concurrencia-conteos.php).
 */
$esperando = function ($proceso): ?string {
    for ($i = 0; $i < 80; $i++) {
        $consulta = DB::table('information_schema.PROCESSLIST')
            ->where('ID', '!=', DB::raw('CONNECTION_ID()'))
            ->where('TIME', '>=', 1)
            ->where('INFO', 'like', '%material%')
            ->value('INFO');
        if ($consulta !== null) {
            return Str::limit(preg_replace('/\s+/', ' ', $consulta), 75);
        }
        if (! proc_get_status($proceso)['running']) {
            return null;
        }
        usleep(250_000);
    }

    return null;
};

$terminar = function ($proceso, array $tuberias): string {
    $salida = stream_get_contents($tuberias[1]).stream_get_contents($tuberias[2]);
    proc_close($proceso);
    preg_match('/RESULTADO: .*/', $salida, $coincidencia);

    return $coincidencia[0] ?? 'sin resultado: '.trim($salida);
};

$veredicto = fn (bool $bien): string => $bien ? 'OK' : 'FALLO';

/*
 * Un escenario: la petición 1 hace lo suyo sin terminar, la 2 espera, la 1
 * termina y se comprueba la respuesta de la 2.
 */
$aLaVez = function (string $titulo, callable $peticion1, array $peticion2, string $esperada) use ($lanzar, $esperando, $terminar, $veredicto): void {
    DB::beginTransaction();
    $peticion1();

    [$proceso, $tuberias] = $lanzar(...$peticion2);
    $consulta = $esperando($proceso);
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    echo $titulo.PHP_EOL;
    echo '   Petición 2 esperando: '.($consulta === null ? 'NO → FALLO' : "sí, en «{$consulta}»").PHP_EOL;
    echo "   Petición 2: $resultado → ".$veredicto($resultado === "RESULTADO: $esperada").PHP_EOL;
};

$ediciones = fn (Material $material): int => $material->operaciones()->where('tipo', 'edicion')->count();

// --- Comprobación -----------------------------------------------------------

echo 'Motor: '.DB::getDriverName().PHP_EOL;

try {
    $alta = $datosAlta();
    $aLaVez('1. La misma alta', fn () => $crear($alta), ['/api/materiales', $alta], 'hecho (200)');
    $filas = Material::whereKey($alta['id'])->count();
    $altas = OperacionMaterial::where('material_id', $alta['id'])->count();
    echo "   Final: $filas material y $altas alta en el historial → ".$veredicto($filas === 1 && $altas === 1).PHP_EOL;

    $material = $crear($datosAlta());
    $cambio = $datosCambio(-10, ['cantidad' => 8]);
    $aLaVez(
        '2. El mismo cambio',
        fn () => $cambiar($material, $cambio),
        ["/api/materiales/{$material->id}/cambios", $cambio],
        'hecho (200; sin aplicar: nada)',
    );
    $material->refresh();
    echo "   Final: cantidad {$material->cantidad}, {$ediciones($material)} cambio(s) en el historial → "
        .$veredicto($material->cantidad === 8 && $ediciones($material) === 1).PHP_EOL;

    $material = $crear($datosAlta());
    $aLaVez(
        '3. Campos distintos',
        fn () => $cambiar($material, $datosCambio(-10, ['cantidad' => 8])),
        ["/api/materiales/{$material->id}/cambios", $datosCambio(-5, ['ubicacion' => 'Nave de prueba 2'])],
        'hecho (200; sin aplicar: nada)',
    );
    $material->refresh();
    echo "   Final: cantidad {$material->cantidad}, «{$material->ubicacion}», {$ediciones($material)} cambio(s) en el historial → "
        .$veredicto($material->cantidad === 8 && $material->ubicacion === 'Nave de prueba 2' && $ediciones($material) === 2).PHP_EOL;

    $material = $crear($datosAlta());
    $aLaVez(
        '4. El mismo campo: llega primero el hecho más tarde',
        fn () => $cambiar($material, $datosCambio(-5, ['cantidad' => 9])),
        ["/api/materiales/{$material->id}/cambios", $datosCambio(-10, ['cantidad' => 8])],
        'hecho (200; sin aplicar: cantidad)',
    );
    $material->refresh();
    echo "   Final: cantidad {$material->cantidad}, {$ediciones($material)} cambio(s) en el historial → "
        .$veredicto($material->cantidad === 9 && $ediciones($material) === 2).PHP_EOL;

    $material = $crear($datosAlta());
    // Una foto anterior: sin ella no habría carpeta que renombrar.
    $servicio->subirFoto(
        $material, (string) Str::uuid(), null,
        UploadedFile::fake()->image('foto.jpg', 40, 30), UploadedFile::fake()->image('miniatura.jpg', 20, 15), $usuario,
    );
    $aLaVez(
        '5. Una foto mientras se cambia el nombre',
        fn () => $cambiar($material, $datosCambio(-10, ['nombre' => "Renombrado prueba concurrencia $sufijo"])),
        ["/api/materiales/{$material->id}/fotos", ['id' => (string) Str::uuid(), 'tipo' => 'galeria'], true],
        'hecho (201)',
    );
    $material->refresh();
    $disco = Storage::disk('fotos');
    $almacen = app(AlmacenFotos::class);
    $fotos = $material->fotos()->get();
    $visibles = $fotos->filter(fn (Foto $foto) => $disco->exists($almacen->rutaFoto($foto)) && $disco->exists($almacen->rutaMiniatura($foto)))->count();
    $carpetas = count($disco->directories('material'));
    echo "   Final: se ven $visibles de {$fotos->count()} fotos, en $carpetas carpeta(s) → "
        .$veredicto($fotos->count() === 2 && $visibles === 2 && $carpetas === 1).PHP_EOL;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    // Limpieza: solo lo creado aquí, en el orden que permiten las claves.
    $fotosBorradas = Foto::where('ficha_type', 'material')->whereIn('ficha_id', $creados)->delete();
    $operaciones = OperacionMaterial::whereIn('material_id', $creados)->pluck('id');
    CambioMaterial::whereIn('operacion_id', $operaciones)->delete();
    OperacionMaterial::whereKey($operaciones)->delete();
    $borrados = Material::whereKey($creados)->delete();
    // Sus entradas en la actividad: todo lo ha hecho el usuario de prueba.
    Actividad::where('creado_por', $usuario->id)->delete();
    $usuario->delete();
    File::deleteDirectory($carpetaFotos);
    echo "Limpieza: $borrados material(es), {$operaciones->count()} operación(es), $fotosBorradas foto(s), 1 usuario y la carpeta temporal borrados".PHP_EOL;
}
