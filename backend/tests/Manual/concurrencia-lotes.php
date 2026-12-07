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
 *   con un animal activo.
 *
 * Usa la conexión configurada en .env (no lleva credenciales escritas). Crea
 * un usuario, un lote y un animal de prueba y, al final (también si algo
 * falla), borra SOLO eso.
 */

use App\Models\Animal;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\CambiosLote;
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

// --- Ayudas -----------------------------------------------------------------

/*
 * Lanza la persona 2 en segundo plano y devuelve el proceso y sus salidas.
 * El comando se pasa como lista (sin pasar por la consola), así que no hay
 * que preocuparse por comillas ni espacios.
 */
$lanzar = function (string $accion) use ($lote, $usuario, $animal) {
    $entorno = array_merge(getenv(), [
        'PRUEBA_ACCION' => $accion,
        'PRUEBA_LOTE' => $lote->id,
        'PRUEBA_USUARIO' => $usuario->id,
        'PRUEBA_ANIMAL' => $animal->id,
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
 * conexión con una consulta "for update" que lleva al menos 1 s sin terminar.
 */
$esperandoBloqueo = function (): bool {
    for ($i = 0; $i < 40; $i++) {
        $esperando = DB::table('information_schema.PROCESSLIST')
            ->where('ID', '!=', DB::raw('CONNECTION_ID()'))
            ->where('INFO', 'like', '%for update%')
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
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    // Limpieza: solo lo creado aquí, en el orden que permiten las claves.
    $borrados = MovimientoLote::where('animal_id', $animal->id)->delete();
    $animal->delete();
    $lote->delete();
    $usuario->delete();
    echo "Limpieza: $borrados movimiento(s), 1 animal, 1 lote y 1 usuario de prueba borrados".PHP_EOL;
}
