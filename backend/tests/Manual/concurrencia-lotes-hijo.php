<?php

/*
 * Segundo proceso de la comprobación de concurrencia de lotes (ver README.md
 * de esta carpeta). No se ejecuta solo: lo lanza concurrencia-lotes.php.
 *
 * Hace UNA operación con el servicio CambiosLote (archivar o mover) y escribe
 * el resultado. Recibe los identificadores por variables de entorno.
 */

use App\Exceptions\CambioLoteNoPermitido;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\CambiosLote;
use Illuminate\Support\Str;

$lote = Lote::findOrFail(getenv('PRUEBA_LOTE'));
$usuario = User::findOrFail(getenv('PRUEBA_USUARIO'));
$cambios = app(CambiosLote::class);

try {
    if (getenv('PRUEBA_ACCION') === 'archivar') {
        $cambios->archivar($lote, $usuario);
    } else {
        $cambios->mover([getenv('PRUEBA_ANIMAL')], $lote, $usuario, (string) Str::uuid());
    }
    echo "RESULTADO: hecho\n";
} catch (CambioLoteNoPermitido $e) {
    echo 'RESULTADO: rechazado ('.$e->getMessage().")\n";
}
