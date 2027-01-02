<?php

use App\Http\Controllers\ActividadController;
use App\Http\Controllers\AnimalController;
use App\Http\Controllers\BajaController;
use App\Http\Controllers\CargaCensoController;
use App\Http\Controllers\ConteoController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\FotoController;
use App\Http\Controllers\LoteController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MovimientoLoteController;
use App\Http\Controllers\SesionController;
use App\Http\Middleware\SoloDesdeFrontend;
use Illuminate\Support\Facades\Route;

/*
 * Rutas públicas (sin sesión). Además de estas, Sanctum registra
 * GET /api/sanctum/csrf-cookie.
 */

// Comprobación de la conexión.
Route::get('/estado', EstadoController::class);

// Inicio de sesión.
Route::post('/login', [SesionController::class, 'iniciar'])->middleware(SoloDesdeFrontend::class);

/*
 * Rutas que requieren sesión iniciada. Sin sesión responden 401.
 * Toda ruta nueva de la app va dentro de este grupo.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [SesionController::class, 'cerrar']);
    Route::get('/usuario', [SesionController::class, 'actual']);

    // Actividad reciente, por páginas. Solo se lee: las entradas las deja cada
    // operación.
    Route::get('/actividad', ActividadController::class)->name('actividad.index');

    // Censo: GET /animales, GET /animales/{animal}, POST /animales y
    // PATCH /animales/{animal}. No hay ruta de borrar: un DELETE responde 405.
    // Laravel admite también PUT: los dos cambian solo los campos recibidos.
    // - parameters: sin esto el parámetro se llamaría {animale} (Laravel
    //   forma el singular en inglés quitando la "s").
    // - where: solo se aceptan UUID; cualquier otra cosa responde 404 sin
    //   llegar a consultar la base de datos.
    Route::apiResource('animales', AnimalController::class)
        ->only(['index', 'show', 'store', 'update'])
        ->parameters(['animales' => 'animal'])
        ->where(['animal' => '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}']);

    // Lotes: GET /lotes, GET /lotes/{lote}, POST /lotes y PATCH /lotes/{lote}.
    // No hay ruta de borrar (un DELETE responde 405): los lotes se archivan.
    Route::apiResource('lotes', LoteController::class)
        ->only(['index', 'show', 'store', 'update'])
        ->whereUuid('lote');

    // Archivar y reactivar son acciones propias, no un campo del PUT: así
    // la edición no mezcla los datos con la regla de los animales activos.
    Route::controller(LoteController::class)
        ->prefix('lotes/{lote}')
        ->whereUuid('lote')
        ->group(function () {
            Route::post('/archivar', 'archivar')->name('lotes.archivar');
            Route::post('/reactivar', 'reactivar')->name('lotes.reactivar');
        });

    // Mover uno o varios animales a un lote (o sacarlos de su lote) en una
    // sola operación. El historial no tiene más rutas: los movimientos no se
    // crean, editan ni borran sueltos.
    Route::post('/movimientos-lote', MovimientoLoteController::class)->name('movimientos-lote.store');

    // Bajas: dar de baja (POST /bajas), corregir (PATCH /bajas/{baja}) y
    // anular (POST /bajas/{baja}/anular). No hay ruta de borrar (un DELETE
    // responde 405): una baja equivocada se anula y queda guardada. Tampoco
    // hay listado: las bajas se ven a través de su animal.
    Route::post('/bajas', [BajaController::class, 'store'])->name('bajas.store');

    Route::controller(BajaController::class)
        ->prefix('bajas/{baja}')
        ->whereUuid('baja')
        ->group(function () {
            Route::match(['put', 'patch'], '/', 'update')->name('bajas.update');
            Route::post('/anular', 'anular')->name('bajas.anular');
        });

    // Conteo diario: guardar (POST /conteos), los que valen en un periodo
    // (GET /conteos?desde=&hasta=) y todos los de un día (GET
    // /conteos/2026-01-10). Un conteo guardado no se edita ni se borra (PUT y
    // DELETE responden 405): corregirlo es guardar otro.
    Route::controller(ConteoController::class)
        ->prefix('conteos')
        ->group(function () {
            Route::post('/', 'store')->name('conteos.store');
            Route::get('/', 'index')->name('conteos.index');
            Route::get('/{fecha}', 'show')
                ->where('fecha', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
                ->name('conteos.show');
        });

    // Carga inicial del censo desde una hoja de cálculo: validar (vista
    // previa, no guarda nada) e importar (guarda todo o nada). Reciben el
    // texto de las celdas, no el archivo.
    Route::controller(CargaCensoController::class)
        ->prefix('carga-censo')
        ->group(function () {
            Route::post('/validar', 'validar')->name('carga-censo.validar');
            Route::post('/importar', 'importar')->name('carga-censo.importar');
        });

    // Material del almacén. Editar, archivar, reactivar y elegir la foto
    // principal son la misma acción: enviar un cambio con los campos
    // modificados. No hay PUT ni DELETE (responden 405): el material no se
    // borra, se archiva.
    Route::controller(MaterialController::class)
        ->prefix('materiales')
        ->whereUuid('material')
        ->group(function () {
            Route::get('/', 'index')->name('materiales.index');
            Route::post('/', 'store')->name('materiales.store');
            Route::get('/opciones', 'opciones')->name('materiales.opciones');
            Route::get('/{material}', 'show')->name('materiales.show');
            Route::post('/{material}/cambios', 'cambiar')->name('materiales.cambiar');
        });

    // Fotos. La subida cuelga del animal o del material, porque necesita
    // saber de quién es la foto. Ver y borrar son genéricas (/fotos/{foto}):
    // sirven igual para todas.
    // whereUuid: solo se aceptan UUID; cualquier otra cosa responde 404.
    // name(): nombre de la ruta, para generar su dirección con route().
    Route::post('/animales/{animal}/fotos', [FotoController::class, 'store'])
        ->whereUuid('animal')
        ->name('animales.fotos.store');

    Route::post('/materiales/{material}/fotos', [FotoController::class, 'storeMaterial'])
        ->whereUuid('material')
        ->name('materiales.fotos.store');

    Route::controller(FotoController::class)
        ->prefix('fotos/{foto}')
        ->whereUuid('foto')
        ->group(function () {
            Route::get('/', 'show')->name('fotos.show');
            Route::get('/miniatura', 'miniatura')->name('fotos.miniatura');
            Route::delete('/', 'destroy')->name('fotos.destroy');
        });
});
