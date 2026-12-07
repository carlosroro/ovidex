<?php

/*
 * Segundo proceso de la comprobación de concurrencia de bajas (ver README.md
 * de esta carpeta). No se ejecuta solo: lo lanza concurrencia-bajas.php.
 *
 * Hace UNA operación con los servicios de verdad (dar de baja, archivar un
 * lote o anular una baja) y escribe el resultado. Recibe los identificadores
 * por variables de entorno.
 */

use App\Exceptions\BajaNoPermitida;
use App\Exceptions\CambioLoteNoPermitido;
use App\Models\Animal;
use App\Models\Baja;
use App\Models\Lote;
use App\Models\User;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

$usuario = User::findOrFail(getenv('PRUEBA_USUARIO'));

try {
    match (getenv('PRUEBA_ACCION')) {
        'dar_de_baja' => app(Bajas::class)->darDeBaja(
            Animal::findOrFail(getenv('PRUEBA_ANIMAL')),
            ['id' => (string) Str::uuid(), 'motivo' => 'sacrificio', 'fecha' => now()->toDateString(), 'precision_fecha' => 'exacta'],
            $usuario,
        ),
        'archivar' => app(CambiosLote::class)->archivar(Lote::findOrFail(getenv('PRUEBA_LOTE')), $usuario),
        'anular' => app(Bajas::class)->anular(Baja::findOrFail(getenv('PRUEBA_BAJA')), $usuario),
    };
    echo "RESULTADO: hecho\n";
} catch (BajaNoPermitida|CambioLoteNoPermitido $e) {
    echo 'RESULTADO: rechazado ('.$e->getMessage().")\n";
} catch (QueryException $e) {
    // Por ejemplo, el índice único de las bajas vigentes (error 1062) si se
    // ha quitado el bloqueo en la contraprueba.
    echo 'RESULTADO: error de la base de datos ('.($e->errorInfo[1] ?? '?').': '.Str::limit($e->errorInfo[2] ?? $e->getMessage(), 80).")\n";
}
