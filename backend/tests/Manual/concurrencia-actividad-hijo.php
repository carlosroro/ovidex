<?php

/*
 * Segundo proceso de la comprobación de concurrencia de la actividad (ver
 * README.md de esta carpeta). No se ejecuta solo: lo lanza
 * concurrencia-actividad.php. Envía UNA petición y escribe la respuesta. Los
 * datos llegan por variables de entorno.
 */

use App\Models\User;

// La misma carpeta temporal que usa el primer proceso, no la de desarrollo.
config(['filesystems.disks.fotos.root' => getenv('PRUEBA_CARPETA_FOTOS')]);

$enviar = require __DIR__.'/concurrencia-actividad-peticion.php';

echo 'RESULTADO: '.$enviar(
    User::findOrFail(getenv('PRUEBA_USUARIO')),
    getenv('PRUEBA_METODO'),
    getenv('PRUEBA_RUTA'),
    json_decode(getenv('PRUEBA_CUERPO'), true),
)."\n";
