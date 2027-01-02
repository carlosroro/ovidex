<?php

/*
 * Comprobación manual en MariaDB: conteos que llegan a la vez. Instrucciones
 * en el README.md de esta carpeta.
 *
 * - Este proceso hace de "petición 1": abre una transacción, guarda un conteo
 *   con el servicio de verdad (Conteos) y NO la termina.
 * - Lanza un segundo proceso de PHP (concurrencia-conteos-hijo.php), la
 *   "petición 2", que envía otro conteo a la API de verdad.
 * - Escenario 1: es el MISMO conteo (un reenvío). La petición 2 espera por la
 *   clave primaria; cuando este proceso termina, tiene que responder 200 y no
 *   guardar otra fila.
 * - Escenario 2: son dos personas que cuentan el mismo lote. Ninguna espera a
 *   la otra, se guardan los dos conteos y vale el contado más tarde, aunque
 *   sea el que llegó antes.
 *
 * Usa la conexión configurada en .env (no lleva credenciales escritas). Crea
 * un usuario, dos lotes y tres conteos de prueba y, al final (también si algo
 * falla), borra SOLO eso.
 */

use App\Models\Actividad;
use App\Models\Conteo;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\Conteos;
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
$loteA = Lote::factory()->create(['nombre' => "Lote prueba concurrencia A $sufijo"]);
$loteB = Lote::factory()->create(['nombre' => "Lote prueba concurrencia B $sufijo"]);

// Ayer, para que ninguna hora quede adelantada ni a caballo de medianoche.
$ayer = now()->subDay()->toDateString();

$datosConteo = fn (Lote $lote, string $hora, int $adultos): array => [
    'id' => (string) Str::uuid(),
    'lote_id' => $lote->id,
    'fecha' => $ayer,
    'contado_el' => "{$ayer}T{$hora}+00:00",
    'adultos' => $adultos,
    'corderos' => null,
    'adultos_esperados' => 12,
    'lotes_previstos' => 1,
];

$repetido = $datosConteo($loteA, '19:50:00', 10);
$masTarde = $datosConteo($loteB, '19:50:00', 12);
$masPronto = $datosConteo($loteB, '19:40:00', 11);

$conteos = app(Conteos::class);

// --- Ayudas -----------------------------------------------------------------

/*
 * Lanza la petición 2 en segundo plano y devuelve el proceso y sus salidas.
 * El comando se pasa como lista (sin pasar por la consola), así que no hay
 * que preocuparse por comillas ni espacios.
 */
$lanzar = function (array $conteo) use ($usuario) {
    $entorno = array_merge(getenv(), [
        'PRUEBA_USUARIO' => $usuario->id,
        'PRUEBA_CONTEO' => json_encode($conteo),
    ]);
    $script = str_replace('\\', '/', __DIR__).'/concurrencia-conteos-hijo.php';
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
 * Pregunta hasta 20 s si la petición 2 está esperando en MariaDB o si ya ha
 * terminado. Devuelve el principio de la consulta en la que espera, o null.
 * (Sin el permiso PROCESS, PROCESSLIST muestra solo las conexiones del mismo
 * usuario de la base de datos, que es el que usa la petición 2.)
 */
$esperando = function ($proceso): ?string {
    for ($i = 0; $i < 80; $i++) {
        $consulta = DB::table('information_schema.PROCESSLIST')
            ->where('ID', '!=', DB::raw('CONNECTION_ID()'))
            // Sin filtrar por COMMAND: las consultas preparadas aparecen como
            // "Execute" y no como "Query".
            ->where('TIME', '>=', 1)
            ->where('INFO', 'like', '%`conteos`%')
            ->value('INFO');
        if ($consulta !== null) {
            return Str::limit(preg_replace('/\s+/', ' ', $consulta), 40);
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

// --- Comprobación -----------------------------------------------------------

echo 'Motor: '.DB::getDriverName().PHP_EOL;

try {
    // Escenario 1: el mismo conteo llega dos veces a la vez.
    DB::beginTransaction();
    $conteos->guardar([$repetido], $usuario);

    [$proceso, $tuberias] = $lanzar($repetido);
    $consulta = $esperando($proceso);
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    $filas = Conteo::where('lote_id', $loteA->id)->count();
    echo '1. Petición 2 esperando: '.($consulta === null ? 'NO → FALLO' : "sí, en «{$consulta}»").PHP_EOL;
    echo "   Petición 2 al reenviar: $resultado".PHP_EOL;
    echo '   Respuesta de reenvío (200): '.$veredicto(str_contains($resultado, 'hecho (200)')).PHP_EOL;
    echo "   Final: el conteo está guardado $filas vez/veces → ".$veredicto($filas === 1).PHP_EOL;

    // Escenario 2: dos personas cuentan el mismo lote. El contado más tarde
    // se escribe antes que el otro.
    DB::beginTransaction();
    $conteos->guardar([$masTarde], $usuario);
    // La petición 2 escribe en un segundo posterior (lo usa la contraprueba B).
    sleep(1);

    [$proceso, $tuberias] = $lanzar($masPronto);
    $consulta = $esperando($proceso);
    DB::commit();

    $resultado = $terminar($proceso, $tuberias);
    $filas = Conteo::where('lote_id', $loteB->id)->count();
    $vigente = $conteos->vigente($loteB->id, $ayer);
    echo '2. Petición 2 esperando: '.($consulta === null ? 'no (no hace falta) → OK' : "SÍ, en «{$consulta}» → FALLO").PHP_EOL;
    echo "   Petición 2 al guardar: $resultado → ".$veredicto(str_contains($resultado, 'hecho (201)')).PHP_EOL;
    echo "   Final: $filas conteos guardados; vale el de las {$vigente?->contado_el->format('H:i')} → "
        .$veredicto($filas === 2 && $vigente?->id === $masTarde['id']).PHP_EOL;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    // Limpieza: solo lo creado aquí, en el orden que permiten las claves.
    $conteosBorrados = Conteo::whereKey([$repetido['id'], $masTarde['id'], $masPronto['id']])->delete();
    $lotesBorrados = Lote::whereKey([$loteA->id, $loteB->id])->delete();
    // Sus entradas en la actividad: todo lo ha hecho el usuario de prueba.
    Actividad::where('creado_por', $usuario->id)->delete();
    $usuario->delete();
    echo "Limpieza: $conteosBorrados conteo(s), $lotesBorrados lote(s) y 1 usuario de prueba borrados".PHP_EOL;
}
