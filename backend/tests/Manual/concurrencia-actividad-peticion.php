<?php

/*
 * Ayuda de concurrencia-actividad.php y de su segundo proceso: devuelve una
 * función que envía una petición a la API de verdad (rutas, validación y
 * controlador), con la sesión del usuario indicado, y resume la respuesta.
 */

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

return function (User $usuario, string $metodo, string $ruta, array $cuerpo): string {
    // Como si la persona hubiera iniciado sesión.
    auth()->guard('sanctum')->setUser($usuario);

    $peticion = str_ends_with($ruta, '/fotos')
        ? Request::create($ruta, $metodo, $cuerpo, files: [
            'foto' => UploadedFile::fake()->image('foto.jpg', 40, 30),
            'miniatura' => UploadedFile::fake()->image('miniatura.jpg', 20, 15),
        ], server: ['HTTP_ACCEPT' => 'application/json'])
        : Request::create(
            $ruta,
            $metodo,
            server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'],
            content: json_encode($cuerpo),
        );

    $respuesta = app(Kernel::class)->handle($peticion);
    $estado = $respuesta->getStatusCode();
    $mensaje = Str::limit((string) (json_decode($respuesta->getContent(), true)['message'] ?? ''), 90);

    return match (true) {
        $estado < 300 => "hecho ($estado)",
        $estado < 500 => "rechazado ($estado: $mensaje)",
        default => "error ($estado: $mensaje)",
    };
};
