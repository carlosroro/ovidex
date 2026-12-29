<?php

/*
 * Segundo proceso de la comprobación de concurrencia del material (ver
 * README.md de esta carpeta). No se ejecuta solo: lo lanza
 * concurrencia-material.php.
 *
 * Envía UNA petición a la API de verdad (rutas, validación y controlador),
 * como si llegara del móvil, y escribe la respuesta. Los datos llegan por
 * variables de entorno: PRUEBA_RUTA, PRUEBA_CUERPO (JSON) y, si es una foto,
 * PRUEBA_CON_FOTO.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

// La misma carpeta temporal que usa el primer proceso, no la de desarrollo.
config(['filesystems.disks.fotos.root' => getenv('PRUEBA_CARPETA_FOTOS')]);

// Como si la persona hubiera iniciado sesión.
auth()->guard('sanctum')->setUser(User::findOrFail(getenv('PRUEBA_USUARIO')));

$cuerpo = getenv('PRUEBA_CUERPO');

$peticion = getenv('PRUEBA_CON_FOTO') === '1'
    ? Request::create(getenv('PRUEBA_RUTA'), 'POST', json_decode($cuerpo, true), files: [
        'foto' => UploadedFile::fake()->image('foto.jpg', 40, 30),
        'miniatura' => UploadedFile::fake()->image('miniatura.jpg', 20, 15),
    ], server: ['HTTP_ACCEPT' => 'application/json'])
    : Request::create(
        getenv('PRUEBA_RUTA'),
        'POST',
        server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
        content: $cuerpo,
    );

$respuesta = app(Kernel::class)->handle($peticion);

$estado = $respuesta->getStatusCode();
$datos = json_decode($respuesta->getContent(), true) ?? [];
$mensaje = Str::limit((string) ($datos['message'] ?? ''), 90);
$sinAplicar = isset($datos['sin_aplicar']) ? '; sin aplicar: '.(implode(', ', $datos['sin_aplicar']) ?: 'nada') : '';

echo 'RESULTADO: '.match (true) {
    $estado < 300 => "hecho ($estado$sinAplicar)",
    $estado === 422 => "rechazado ($estado: $mensaje)",
    default => "error ($estado: $mensaje)",
}."\n";
