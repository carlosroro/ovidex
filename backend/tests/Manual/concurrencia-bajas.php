<?php

/*
 * Comprobación manual en MariaDB: dos personas que actúan a la vez sobre
 * bajas. Instrucciones en el README.md de esta carpeta.
 *
 * - Este proceso hace de "persona 1": abre una transacción, hace una
 *   operación con el servicio de verdad (Bajas o CambiosLote) y NO la
 *   termina, así que sus bloqueos siguen puestos. (La transacción del
 *   servicio queda dentro de la de este script, y los bloqueos duran hasta
 *   que termina la de fuera.)
 * - Lanza un segundo proceso de PHP (concurrencia-bajas-hijo.php), la
 *   "persona 2", que intenta otra operación con el servicio.
 * - Espera a ver en MariaDB que la persona 2 está esperando, y entonces
 *   termina la transacción de la persona 1.
 * - Lo que importa es el resultado final:
 *     1. un animal nunca tiene dos bajas vigentes, y su estado coincide con
 *        su baja;
 *     2. nunca queda un lote archivado con animales activos.
 *
 * Usa la conexión configurada en .env (no lleva credenciales escritas). Crea
 * un usuario, dos lotes y tres animales de prueba (con sus bajas y
 * movimientos) y, al final (también si algo falla), borra SOLO eso.
 */

use App\Enums\EstadoAnimal;
use App\Enums\EstadoLote;
use App\Models\Actividad;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\MovimientoLote;
use App\Models\User;
use App\Servicios\Bajas;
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
$loteA = Lote::factory()->create(['nombre' => "Lote prueba concurrencia A $sufijo"]);
$loteB = Lote::factory()->create(['nombre' => "Lote prueba concurrencia B $sufijo"]);

// Escenario 1: un animal activo, sin lote.
$animal1 = Animal::factory()->create();
// Escenario 2: un animal de baja en el lote A.
$animal2 = Animal::factory()->enLote($loteA)->deBaja()->create();
// Escenario 3: un animal de baja en el lote B (el único del lote).
$animal3 = Animal::factory()->enLote($loteB)->deBaja()->create();

$animales = [$animal1->id, $animal2->id, $animal3->id];

$bajas = app(Bajas::class);
$cambiosLote = app(CambiosLote::class);

// --- Ayudas -----------------------------------------------------------------

/*
 * Lanza la persona 2 en segundo plano y devuelve el proceso y sus salidas.
 * El comando se pasa como lista (sin pasar por la consola), así que no hay
 * que preocuparse por comillas ni espacios.
 *
 * @param  array<string, string>  $datos  identificadores para la persona 2
 */
$lanzar = function (string $accion, array $datos) use ($usuario) {
    $entorno = array_merge(getenv(), [
        'PRUEBA_ACCION' => $accion,
        'PRUEBA_USUARIO' => $usuario->id,
    ], $datos);
    $script = str_replace('\\', '/', __DIR__).'/concurrencia-bajas-hijo.php';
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
 * ¿Está la persona 2 esperando? Se pregunta hasta 20 s. Devuelve el
 * principio de la consulta en la que espera, o null.
 *
 * Sin el permiso PROCESS, PROCESSLIST muestra solo las conexiones del mismo
 * usuario de la base de datos, que es el que usa la persona 2: se busca otra
 * conexión con una consulta sobre estas tablas que lleva al menos 1 s sin
 * terminar. Puede esperar en un "select … for update" (el bloqueo del
 * servicio) o en otra consulta (por ejemplo, un insert parado por el índice
 * único, si se ha quitado el bloqueo en la contraprueba).
 */
$esperando = function (): ?string {
    for ($i = 0; $i < 40; $i++) {
        $consulta = DB::table('information_schema.PROCESSLIST')
            ->where('ID', '!=', DB::raw('CONNECTION_ID()'))
            // Sin filtrar por COMMAND: Laravel usa consultas preparadas, que
            // aparecen como "Execute" y no como "Query".
            ->where('TIME', '>=', 1)
            ->where(fn ($q) => $q->where('INFO', 'like', '%`animales`%')
                ->orWhere('INFO', 'like', '%`bajas`%')
                ->orWhere('INFO', 'like', '%`lotes`%'))
            ->value('INFO');
        if ($consulta !== null) {
            return Str::limit(preg_replace('/\s+/', ' ', $consulta), 60);
        }
        usleep(500_000);
    }

    return null;
};

$informarEspera = function (string $numero) use ($esperando): void {
    $consulta = $esperando();
    echo "$numero. Persona 2 esperando: ".($consulta === null ? 'NO' : "sí, en «{$consulta}»").PHP_EOL;
};

$terminar = function ($proceso, array $tuberias): string {
    $salida = stream_get_contents($tuberias[1]).stream_get_contents($tuberias[2]);
    proc_close($proceso);
    preg_match('/RESULTADO: .*/', $salida, $coincidencia);

    return $coincidencia[0] ?? 'sin resultado: '.trim($salida);
};

// Escenario 1: bajas vigentes del animal y si su estado coincide.
$finalAnimal = function (Animal $animal): string {
    $animal->refresh();
    $vigentes = Baja::where('animal_id', $animal->id)->whereNull('anulada_el')->count();
    $coincide = ($animal->estado === EstadoAnimal::Baja) === ($vigentes === 1);
    $bien = $vigentes <= 1 && $coincide;

    return "animal {$animal->estado->value} con $vigentes baja(s) vigente(s) → ".($bien ? 'OK' : 'FALLO');
};

// Escenarios 2 y 3: el lote nunca queda archivado con animales activos.
$finalLote = function (Lote $lote, Animal $animal): string {
    $lote->refresh();
    $animal->refresh();
    $activos = Animal::where('lote_id', $lote->id)->where('estado', EstadoAnimal::Activa)->count();
    $mal = $lote->estado === EstadoLote::Archivado && $activos > 0;
    $dondeEsta = $animal->lote_id === null ? 'sin lote' : 'en el lote';

    return "lote {$lote->estado->value} con $activos animal(es) activo(s); el animal, {$animal->estado->value} y $dondeEsta → "
        .($mal ? 'FALLO' : 'OK');
};

// --- Comprobación -----------------------------------------------------------

echo 'Motor: '.DB::getDriverName().PHP_EOL;

try {
    // Escenario 1: persona 1 DA DE BAJA el animal; persona 2 también.
    DB::beginTransaction();
    $bajas->darDeBaja($animal1, ['id' => (string) Str::uuid(), 'motivo' => 'venta', 'fecha' => now()->toDateString(), 'precision_fecha' => 'exacta'], $usuario);

    [$proceso, $tuberias] = $lanzar('dar_de_baja', ['PRUEBA_ANIMAL' => $animal1->id]);
    $informarEspera('1');
    DB::commit();

    echo '   Persona 2 al dar de baja: '.$terminar($proceso, $tuberias).PHP_EOL;
    echo '   Final: '.$finalAnimal($animal1).PHP_EOL;

    // Escenario 2: persona 1 ANULA la baja de un animal del lote A;
    // persona 2 ARCHIVA el lote A.
    DB::beginTransaction();
    $bajas->anular($animal2->bajaVigente, $usuario);

    [$proceso, $tuberias] = $lanzar('archivar', ['PRUEBA_LOTE' => $loteA->id]);
    $informarEspera('2');
    DB::commit();

    echo '   Persona 2 al archivar: '.$terminar($proceso, $tuberias).PHP_EOL;
    echo '   Final: '.$finalLote($loteA, $animal2).PHP_EOL;

    // Escenario 3: persona 1 ARCHIVA el lote B (solo tiene un animal de
    // baja); persona 2 ANULA la baja de ese animal.
    DB::beginTransaction();
    $cambiosLote->archivar($loteB, $usuario);

    [$proceso, $tuberias] = $lanzar('anular', ['PRUEBA_BAJA' => $animal3->bajaVigente->id]);
    $informarEspera('3');
    DB::commit();

    echo '   Persona 2 al anular: '.$terminar($proceso, $tuberias).PHP_EOL;
    echo '   Final: '.$finalLote($loteB, $animal3).PHP_EOL;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }

    // Limpieza: solo lo creado aquí, en el orden que permiten las claves.
    $bajasBorradas = Baja::whereIn('animal_id', $animales)->delete();
    $movimientos = MovimientoLote::whereIn('animal_id', $animales)->delete();
    $animalesBorrados = Animal::whereKey($animales)->delete();
    $lotesBorrados = Lote::whereKey([$loteA->id, $loteB->id])->delete();
    // Sus entradas en la actividad: todo lo ha hecho el usuario de prueba.
    Actividad::where('creado_por', $usuario->id)->delete();
    $usuario->delete();
    echo "Limpieza: $bajasBorradas baja(s), $movimientos movimiento(s), $animalesBorrados animal(es), $lotesBorrados lote(s) y 1 usuario de prueba borrados".PHP_EOL;
}
