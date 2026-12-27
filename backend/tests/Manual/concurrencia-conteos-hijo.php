<?php

/*
 * Segundo proceso de la comprobación de concurrencia de conteos (ver
 * README.md de esta carpeta). No se ejecuta solo: lo lanza
 * concurrencia-conteos.php.
 *
 * Envía UN conteo a la API de verdad (rutas, validación y ConteoController),
 * como si llegara del móvil, y escribe la respuesta. Así se comprueba también
 * qué recibiría la persona. Los datos llegan por variables de entorno.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

// Como si la persona hubiera iniciado sesión.
auth()->guard('sanctum')->setUser(User::findOrFail(getenv('PRUEBA_USUARIO')));

$respuesta = app(Kernel::class)->handle(Request::create(
    '/api/conteos',
    'POST',
    server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
    content: json_encode(['conteos' => [json_decode(getenv('PRUEBA_CONTEO'), true)]]),
));

$estado = $respuesta->getStatusCode();
$mensaje = Str::limit((string) (json_decode($respuesta->getContent(), true)['message'] ?? ''), 90);

echo 'RESULTADO: '.match (true) {
    $estado < 300 => "hecho ($estado)",
    $estado === 422 => "rechazado ($estado: $mensaje)",
    default => "error ($estado: $mensaje)",
}."\n";
