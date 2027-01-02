<?php

/*
 * Comprobación manual en MariaDB: archivar un lote y mover animales a él a la
 * vez. Instrucciones en el README.md de esta carpeta.
 *
 * - Este proceso hace de "persona 1": abre una transacción, deja una operación
 *   a medias (con el lote bloqueado, como hace el servicio) y no la termina.
 * - Lanza un segundo proceso de PHP (concurrencia-lotes-hijo.php), la
 *   "persona 2", que intenta la operación contraria con el servicio
 *   CambiosLote.
 * - Espera a ver en MariaDB que la persona 2 está esperando el bloqueo, y
 *   entonces termina la transacción de la persona 1.
 * - Lo que importa es el resultado final: el lote nunca puede quedar archivado
 *   con un animal activo. En los escenarios 3 y 4 (crear y editar un animal
 *   por la API), además, la persona 2 debe recibir un 422 con su mensaje y no
 *   un error de la base de datos.
 * - El escenario 6 no va de lotes: dos cargas del censo a la vez con un
 *   crotal en común. Una se guarda entera y la otra recibe un 409, sin
 *   guardar nada.
 *
 * Usa la conexión configurada en .env (no lleva credenciales escritas). Crea
 * un usuario, un lote y un animal de prueba (los animales que la persona 2
 * intenta crear o cargar solo se guardan si algo falla; en el escenario 6, la
 * carga de la persona 1, dos animales) y, al final (también si algo falla),
 * borra SOLO eso.
 */

use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\CambiosLote;
use App\Servicios\CargaCenso\CargaCenso;
use Illuminate\Support\Facades\DB;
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

$usuario = User::factory()->create(['nombre' => 'Prueba concurrencia', 'usuario' => "prueba_concurrencia_$sufijo"]);
$lote = Lote::factory()->create(['nombre' => "Lote prueba concurrencia $sufijo"]);
$animal = Animal::factory()->create();

// Códigos de prueba ES00009… que no coinciden con ninguno existente ni entre
// sí.
$usados = [];
$codigoLibre = function () use (&$usados): string {
    do {
        $codigo = 'ES00009'.random_int(1_000_000, 9_999_999);
    } while (in_array($codigo, $usados, true) || Animal::where('codigo_oficial', $codigo)->exists());

    return $usados[] = $codigo;
};

// Animal que la persona 2 intenta crear en el escenario 3 (solo se guarda si
// algo va mal).
$nuevoId = (string) Str::uuid();
$nuevoCodigo = $codigoLibre();

// Animal que la persona 2 intenta cargar desde un archivo en el escenario 5
// (solo se guarda si algo va mal).
$cargaId = (string) Str::uuid();
$cargaCodigo = $codigoLibre();

// Escenario 6: dos cargas con un crotal en común. La de la persona 1 lleva el
// común y otro suyo; la de la persona 2, uno suyo y después el común (así se
// ve que, al fallar, tampoco se queda guardado el que ya había creado).
$comunCodigo = $codigoLibre();
$comunId1 = (string) Str::uuid();
$soloUnoId = (string) Str::uuid();
$soloUnoCodigo = $codigoLibre();
$comunId2 = (string) Str::uuid();
$soloDosId = (string) Str::uuid();
$soloDosCodigo = $codigoLibre();

/*
 * Fila de una carga como la envía el navegador: una hembra activa nacida en
 * la explotación, sin lote.
 *
 * @return array<string, mixed>
 */
$filaCarga = fn (int $numero, string $id, string $codigo): array => [
    'fila' => $numero,
    'id' => $id,
    'baja_id' => (string) Str::uuid(),
    'celdas' => [
        'Crotal' => $codigo,
        'Identificador electrónico' => 'Ninguno',
        'Sexo' => 'Hembra',
        'Origen' => 'Nacida',
    ],
];

// --- Ayudas -----------------------------------------------------------------

/*
 * Lanza la persona 2 en segundo plano y devuelve el proceso y sus salidas.
 * El comando se pasa como lista (sin pasar por la consola), así que no hay
 * que preocuparse por comillas ni espacios.
 */
$lanzar = function (string $accion) use ($lote, $usuario, $animal, $nuevoId, $nuevoCodigo, $cargaId, $cargaCodigo, $filaCarga, $soloDosId, $soloDosCodigo, $comunId2, $comunCodigo) {
    $entorno = array_merge(getenv(), [
        'PRUEBA_ACCION' => $accion,
        'PRUEBA_LOTE' => $lote->id,
        'PRUEBA_USUARIO' => $usuario->id,
        'PRUEBA_ANIMAL' => $animal->id,
        'PRUEBA_NUEVO' => $nuevoId,
        'PRUEBA_CODIGO' => $nuevoCodigo,
        'PRUEBA_CARGA' => $cargaId,
        'PRUEBA_CODIGO_CARGA' => $cargaCodigo,
        // Escenario 6: las filas de la carga de la persona 2, ya preparadas.
        'PRUEBA_FILAS_CARGA' => json_encode([
            $filaCarga(2, $soloDosId, $soloDosCodigo),
            $filaCarga(3, $comunId2, $comunCodigo),
        ]),
    ]);
    $script = str_replace('\\', '/', __DIR__).'/concurrencia-lotes-hijo.php';
    $proceso = proc_open(
        [PHP_BINARY, 'artisan', 'tinker', '--execute=require \''.$script.'\';'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tuberias,
        base_path(),
        $entorno,
    );

    return [$proceso, $tuberias];
};

/*
 * ¿Está la persona 2 esperando el bloqueo? Se pregunta hasta 20 s.
 * Sin el permiso PROCESS, PROCESSLIST muestra solo las conexiones del mismo
 * usuario de la base de datos, que es el que usa la persona 2: se busca otra
 * conexión con una consulta "for update" (o la que se indique) que lleva al
 * menos 1 s sin terminar.
 */
$esperandoBloqueo = function (string $consulta = '%for update%'): bool {
    for ($i = 0; $i < 40; $i++) {
        $esperando = DB::table('information_schema.PROCESSLIST')
            ->where('ID', '!=', DB::raw('CONNECTION_ID()'))
            ->where('INFO', 'like', $consulta)
            ->where('TIME', '>=', 1)
            ->count();
        if ($esperando > 0) {
            return true;
        }
        usleep(500_000);
    }

    return false;
};

$terminar = function ($proceso, array $tuberias): string {
    $salida = stream_get_contents($tuberias[1]).stream_get_contents($tuberias[2]);
    proc_close($proceso);
    preg_match('/RESULTADO: .*/', $salida, $coincidencia);

    return $coincidencia[0] ?? 'sin resultado: '.trim($salida);
};

$resultadoFinal = function () use ($lote): string {
    $lote->refresh();
    $activos = Animal::where('lote_id', $lote->id)->where('estado', 'activa')->count();
    $mal = $lote->estado->value === 'archivado' && $activos > 0;

    return "lote {$lote->estado->value} con $activos animal(es) activo(s) → ".($mal ? 'FALLO' : 'OK');
};

// Escenarios 3 y 4 (API): además del lote, la persona debe recibir una
// respuesta clara (422 con su mensaje), nunca un error de la base de datos.
$respuestaLimpia = fn (string $resultado): string => str_contains($resultado, 'RESULTADO: error')
    || str_contains($resultado, 'sin resultado') ? 'NO → FALLO' : 'sí → OK';

// Escenarios 3 y 4: la persona 1 archiva el lote con el servicio de verdad,
// dentro de una transacción que se deja abierta (sus bloqueos siguen puestos
// hasta que termina la de fuera). Antes, el lote se deja activo y vacío.
$empezarArchivado = function () use ($lote, $usuario): void {
    Lote::whereKey($lote->id)->update(['estado' => 'activo']);
    DB::beginTransaction();
    app(CambiosLote::class)->archivar($lote->fresh(), $usuario);
};

// --- Comprobación -----------------------------------------------------------

echo 'Motor: '.DB::getDriverName().PHP_EOL;

try {
    // Escenario 1: persona 1 MUEVE el animal al lote; persona 2 ARCHIVA.
    DB::beginTransaction();
    Lote::whereKey($lote->id)->lockForUpdate()->first();
    Animal::whereKey($animal->id)->update(['lote_id' => $lote->id]);

    [$proceso, $tuberias] = $lanzar('archivar');
    echo '1. Persona 2 esperando el bloqueo del lote: '.($esperandoBloqueo() ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    echo '   Persona 2 al archivar: '.$terminar($proceso, $tuberias).PHP_EOL;
    echo '   Final: '.$resultadoFinal().PHP_EOL;

    // Escenario 2: persona 1 ARCHIVA el lote; persona 2 MUEVE.
    // Primero se deja el lote vacío y activo.
    app(CambiosLote::class)->mover([$animal->id], null, $usuario, (string) Str::uuid());
    Lote::whereKey($lote->id)->update(['estado' => 'activo']);

    DB::beginTransaction();
    Lote::whereKey($lote->id)->lockForUpdate()->first();
    Lote::whereKey($lote->id)->update(['estado' => 'archivado']);

    [$proceso, $tuberias] = $lanzar('mover');
    echo '2. Persona 2 esperando el bloqueo del lote: '.($esperandoBloqueo() ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    echo '   Persona 2 al mover: '.$terminar($proceso, $tuberias).PHP_EOL;
    echo '   Final: '.$resultadoFinal().PHP_EOL;

    // Escenario 3: persona 1 ARCHIVA el lote; persona 2 CREA un animal en
    // ese lote (alta por la API).
    $empezarArchivado();

    [$proceso, $tuberias] = $lanzar('crear');
    echo '3. Persona 2 esperando el bloqueo del lote: '.($esperandoBloqueo() ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    echo '   Persona 2 al crear: '.$resultado.PHP_EOL;
    echo '   Respuesta clara: '.$respuestaLimpia($resultado).PHP_EOL;
    echo '   Final: '.$resultadoFinal().PHP_EOL;

    // Escenario 4: persona 1 ARCHIVA el lote; persona 2 EDITA un animal sin
    // lote para ponerlo en ese lote (edición por la API).
    $empezarArchivado();

    [$proceso, $tuberias] = $lanzar('editar');
    echo '4. Persona 2 esperando el bloqueo del lote: '.($esperandoBloqueo() ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    echo '   Persona 2 al editar: '.$resultado.PHP_EOL;
    echo '   Respuesta clara: '.$respuestaLimpia($resultado).PHP_EOL;
    echo '   Final: '.$resultadoFinal().PHP_EOL;

    // Escenario 5: persona 1 ARCHIVA el lote; persona 2 CONFIRMA una carga
    // desde una hoja de cálculo con una fila en ese lote. La carga tiene que
    // esperar al bloqueo, ver el lote ya archivado y rechazarse entera con el
    // error de la fila (422), sin guardar el animal.
    $empezarArchivado();

    [$proceso, $tuberias] = $lanzar('cargar');
    echo '5. Persona 2 esperando el bloqueo del lote: '.($esperandoBloqueo() ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    $cargado = Animal::whereKey($cargaId)->exists();
    echo '   Persona 2 al cargar: '.$resultado.PHP_EOL;
    echo '   Respuesta clara: '.$respuestaLimpia($resultado).PHP_EOL;
    echo '   Animal de la carga guardado: '.($cargado ? 'sí → FALLO' : 'no → OK').PHP_EOL;
    echo '   Final: '.$resultadoFinal().PHP_EOL;

    // Escenario 6: persona 1 CONFIRMA una carga con el crotal común y la
    // deja a medias (animales creados, transacción sin terminar); persona 2
    // CONFIRMA a la vez otra carga con el mismo crotal, por la API. La
    // persona 2 tiene que esperar a que la 1 termine (el índice único del
    // crotal la frena al insertarlo) y después recibir un 409 sin guardar
    // nada; la carga de la persona 1 queda entera.
    DB::beginTransaction();
    app(CargaCenso::class)->importar([
        $filaCarga(2, $comunId1, $comunCodigo),
        $filaCarga(3, $soloUnoId, $soloUnoCodigo),
    ], $usuario);

    [$proceso, $tuberias] = $lanzar('cargar-api');
    echo '6. Persona 2 esperando al guardar el crotal común: '.($esperandoBloqueo('insert into `animales`%') ? 'sí' : 'NO').PHP_EOL;
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    $comun = Animal::where('codigo_oficial', $comunCodigo)->pluck('id');
    $deLaUno = Animal::whereKey([$comunId1, $soloUnoId])->count();
    $deLaDos = Animal::whereKey([$comunId2, $soloDosId])->count();
    echo '   Persona 2 al cargar: '.$resultado.PHP_EOL;
    echo '   Respuesta clara: '.(str_contains($resultado, 'rechazado (409') ? 'sí → OK' : 'NO → FALLO').PHP_EOL;
    echo "   Final: crotal común guardado {$comun->count()} vez/veces; carga de la persona 1: $deLaUno de 2 animales; de la persona 2: $deLaDos de 2 → "
        .($comun->all() === [$comunId1] && $deLaUno === 2 && $deLaDos === 0 ? 'OK' : 'FALLO').PHP_EOL;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    // Limpieza: solo lo creado aquí, en el orden que permiten las claves. Los
    // animales de los escenarios 3 y 5, y los de la persona 2 en el 6, solo
    // existen si la persona 2 llegó a crearlos.
    $ids = [$animal->id, $nuevoId, $cargaId, $comunId1, $soloUnoId, $comunId2, $soloDosId];
    $borrados = MovimientoLote::whereIn('animal_id', $ids)->delete();
    $animales = Animal::whereKey($ids)->delete();
    $lote->delete();
    // Sus entradas en la actividad: todo lo ha hecho el usuario de prueba.
    Actividad::where('creado_por', $usuario->id)->delete();
    $usuario->delete();
    echo "Limpieza: $borrados movimiento(s), $animales animal(es), 1 lote y 1 usuario de prueba borrados".PHP_EOL;
}
