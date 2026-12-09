<?php

/*
 * Segundo proceso de la comprobación de concurrencia de lotes (ver README.md
 * de esta carpeta). No se ejecuta solo: lo lanza concurrencia-lotes.php.
 *
 * Hace UNA operación y escribe el resultado. Recibe los identificadores por
 * variables de entorno.
 *
 * - archivar y mover: con el servicio CambiosLote.
 * - crear y editar: un animal con lote, a través de la API de verdad (la
 *   petición pasa por las rutas, la validación y AnimalController, como si
 *   llegara del móvil). Así se comprueba también qué respuesta recibiría la
 *   persona: un 422 con un mensaje claro y no un error 500.
 * - cargar: confirma una carga del censo con una fila en el lote, con el
 *   servicio CargaCenso, y traduce el resultado a lo que respondería la API
 *   (422 con el error de la fila, 409 o, si es un fallo, 500).
 * - cargar-api: confirma una carga del censo a través de la API de verdad
 *   (POST /api/carga-censo/importar), con las filas que le pasa el script.
 */

use App\Exceptions\CambioLoteNoPermitido;
use App\Exceptions\CargaConErrores;
use App\Exceptions\CensoCambiado;
use App\Models\Animal;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\CambiosLote;
use App\Servicios\CargaCenso\CargaCenso;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

$lote = Lote::findOrFail(getenv('PRUEBA_LOTE'));
$usuario = User::findOrFail(getenv('PRUEBA_USUARIO'));
$cambios = app(CambiosLote::class);

/*
 * Envía una petición a la API con la sesión del usuario de prueba y devuelve
 * el resultado en una línea.
 *
 * @param  array<string, mixed>  $datos
 */
$peticion = function (string $metodo, string $ruta, array $datos) use ($usuario): string {
    // Como si la persona hubiera iniciado sesión: el middleware auth:sanctum
    // encuentra este usuario y deja pasar la petición.
    auth()->guard('sanctum')->setUser($usuario);

    $respuesta = app(Kernel::class)->handle(Request::create(
        $ruta,
        $metodo,
        server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
        content: json_encode($datos),
    ));

    $estado = $respuesta->getStatusCode();
    $mensaje = Str::limit((string) (json_decode($respuesta->getContent(), true)['message'] ?? ''), 90);

    return match (true) {
        $estado < 300 => "hecho ($estado)",
        $estado === 422, $estado === 409 => "rechazado ($estado: $mensaje)",
        default => "error ($estado: $mensaje)",
    };
};

$accion = getenv('PRUEBA_ACCION');

if ($accion === 'crear') {
    echo 'RESULTADO: '.$peticion('POST', '/api/animales', [
        'id' => getenv('PRUEBA_NUEVO'),
        'codigo_oficial' => getenv('PRUEBA_CODIGO'),
        'tipo_electronico' => 'ninguno',
        'sexo' => 'hembra',
        'precision_nacimiento' => 'desconocida',
        'origen' => 'nacida',
        'lote_id' => $lote->id,
    ])."\n";

    return;
}

if ($accion === 'editar') {
    $animal = Animal::findOrFail(getenv('PRUEBA_ANIMAL'));

    // Los mismos datos que ya tiene, cambiando solo el lote.
    echo 'RESULTADO: '.$peticion('PUT', "/api/animales/{$animal->id}", [
        'codigo_oficial' => $animal->codigo_oficial,
        'tipo_electronico' => $animal->tipo_electronico?->value,
        'nombre_o_numero' => $animal->nombre_o_numero,
        'sexo' => $animal->sexo->value,
        'reproductor' => $animal->reproductor,
        'raza' => $animal->raza,
        'precision_nacimiento' => $animal->precision_nacimiento->value,
        'fecha_nacimiento' => $animal->fecha_nacimiento?->toDateString(),
        'origen' => $animal->origen?->value,
        'fecha_compra' => $animal->fecha_compra?->toDateString(),
        'procedencia' => $animal->procedencia,
        'madre_id' => $animal->madre_id,
        'padre_id' => $animal->padre_id,
        'notas' => $animal->notas,
        'lote_id' => $lote->id,
    ])."\n";

    return;
}

if ($accion === 'cargar') {
    // Una fila inventada: una hembra nueva en el lote de la prueba.
    $filas = [[
        'fila' => 2,
        'id' => getenv('PRUEBA_CARGA'),
        'baja_id' => (string) Str::uuid(),
        'celdas' => [
            'Crotal' => getenv('PRUEBA_CODIGO_CARGA'),
            'Identificador electrónico' => 'Ninguno',
            'Sexo' => 'Hembra',
            'Origen' => 'Nacida',
            'Lote' => $lote->nombre,
        ],
    ]];

    try {
        $resumen = app(CargaCenso::class)->importar($filas, $usuario);
        echo "RESULTADO: hecho (creados: {$resumen['creados']})\n";
    } catch (CargaConErrores $e) {
        $primerError = collect($e->resultado['filas'])
            ->map(fn (array $fila) => (array) $fila['errores'])
            ->flatten()
            ->first();
        echo "RESULTADO: rechazado (422: $primerError)\n";
    } catch (CensoCambiado $e) {
        echo 'RESULTADO: rechazado (409: '.$e->getMessage().")\n";
    } catch (Throwable $e) {
        echo 'RESULTADO: error (500: '.Str::limit($e->getMessage(), 90).")\n";
    }

    return;
}

if ($accion === 'cargar-api') {
    echo 'RESULTADO: '.$peticion('POST', '/api/carga-censo/importar', [
        'filas' => json_decode(getenv('PRUEBA_FILAS_CARGA'), true),
    ])."\n";

    return;
}

try {
    if ($accion === 'archivar') {
        $cambios->archivar($lote, $usuario);
    } else {
        $cambios->mover([getenv('PRUEBA_ANIMAL')], $lote, $usuario, (string) Str::uuid());
    }
    echo "RESULTADO: hecho\n";
} catch (CambioLoteNoPermitido $e) {
    echo 'RESULTADO: rechazado ('.$e->getMessage().")\n";
}
