<?php

namespace App\Http\Controllers;

use App\Enums\EstadoAnimal;
use App\Enums\TipoActividad;
use App\Http\Requests\ActualizarAnimalRequest;
use App\Http\Requests\GuardarAnimalRequest;
use App\Http\Resources\AnimalResource;
use App\Models\Animal;
use App\Models\Lote;
use App\Servicios\AlmacenFotos;
use App\Servicios\Bajas;
use App\Servicios\CambiosLote;
use App\Servicios\RegistroActividad;
use App\Utilidades\Cambios;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * API del censo: listar, ver, crear y editar animales. No se borran.
 *
 * La validación ya está hecha cuando se llega aquí: si los datos no son
 * válidos, el Form Request responde 422 y el método ni se ejecuta.
 */
class AnimalController extends Controller
{
    /**
     * GET /api/animales — el censo completo, activos y de baja, sin paginar.
     * El frontend busca y filtra sobre esta lista.
     */
    public function index(): AnonymousResourceCollection
    {
        return AnimalResource::collection(
            Animal::consultaDeListado()->orderBy('codigo_oficial')->get()
        );
    }

    /**
     * GET /api/animales/{animal} — un animal con su madre, su padre y quién
     * lo creó y modificó. Laravel busca el animal por el UUID de la dirección
     * (route model binding) y responde 404 si no existe.
     */
    public function show(Animal $animal): AnimalResource
    {
        return new AnimalResource($animal->cargarParaFicha());
    }

    /**
     * POST /api/animales — alta con el UUID enviado por el cliente.
     *
     * Si se indica un lote, el animal entra en él con el servicio
     * CambiosLote (que guarda el movimiento en el historial), dentro de la
     * misma transacción: si algo falla, no queda ni el animal ni el
     * movimiento.
     *
     * Alta histórica (si llega el objeto "baja"): el animal se guarda ya de
     * baja junto con su baja, con el servicio Bajas, que es el único que
     * cambia el estado. O se guardan los dos o ninguno.
     *
     * En los dos casos queda UNA entrada en la actividad, la del alta: ni el
     * movimiento ni la baja dejan la suya.
     */
    public function store(
        GuardarAnimalRequest $request,
        CambiosLote $cambios,
        Bajas $bajas,
        RegistroActividad $registro,
    ): JsonResponse {
        $datosBaja = $request->datosBaja();
        // Un animal nuevo no tiene lote: cambia si la petición trae uno (en
        // el alta histórica, la validación ya ha rechazado el lote).
        $cambiaLote = $this->cambiaLote($request, null);

        $animal = DB::transaction(function () use ($request, $cambios, $bajas, $registro, $datosBaja, $cambiaLote) {
            // Lo primero, antes de cualquier otra consulta (ver bloquearDestino()).
            $destino = $cambiaLote ? $this->bloquearDestino($request) : null;

            // validated() solo trae los campos de las reglas: aunque el
            // cliente envíe "estado" o "creado_por", no llegan aquí. El lote
            // se quita (solo lo cambia CambiosLote) y la baja también (se
            // guarda aparte, en su tabla).
            $animal = new Animal(Arr::except($request->validated(), ['lote_id', 'baja']));

            // Esto no se acepta del cliente: se fija aquí.
            $animal->creado_por = $request->user()->id;
            $animal->modificado_por = $request->user()->id;

            if ($datosBaja !== null) {
                $baja = $bajas->registrarHistorica($animal, $datosBaja, $request->user());
                $registro->registrar(
                    TipoActividad::AnimalAltaHistorica,
                    $request->user(),
                    $animal,
                    ['motivo' => $baja->motivo->value],
                    $animal->id,
                );

                return $animal;
            }

            $animal->estado = EstadoAnimal::Activa;
            $animal->save();

            if ($cambiaLote) {
                $this->moverAlLote($request, $animal, $destino, $cambios);
            }

            $registro->registrar(
                TipoActividad::AnimalAlta,
                $request->user(),
                $animal,
                $animal->lote_id === null ? [] : ['lote_id' => $animal->lote_id],
                $animal->id,
            );

            return $animal;
        });

        return (new AnimalResource($animal->cargarParaFicha()))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PATCH (o PUT) /api/animales/{animal} — edición. Solo cambian los campos
     * recibidos; el id y el estado, nunca.
     *
     * Si cambia el código oficial, su carpeta de fotos se renombra dentro de
     * la misma transacción: si no se puede renombrar, el servicio lanza
     * CarpetaFotosNoRenombrable, la transacción deshace la edición y la API
     * responde 409. Así nunca queda un animal apuntando a una carpeta que no
     * existe.
     *
     * Si cambia el lote, se aplica con el servicio CambiosLote en la misma
     * transacción.
     *
     * Queda UNA entrada en la actividad con todos los campos que han cambiado,
     * el lote entre ellos, o ninguna si no ha cambiado nada.
     */
    public function update(
        ActualizarAnimalRequest $request,
        Animal $animal,
        AlmacenFotos $almacen,
        CambiosLote $cambios,
        RegistroActividad $registro,
    ): AnimalResource {
        $animal = DB::transaction(function () use ($request, $animal, $almacen, $cambios, $registro) {
            // Lo primero, bloquear: el lote y después el animal, en el mismo
            // orden que CambiosLote. El animal se lee de nuevo: los campos que
            // no llegan se quedan como estén ahora, no como estaban al empezar.
            $destino = $this->bloquearDestino($request);
            $animal = Animal::whereKey($animal->id)->lockForUpdate()->firstOrFail();

            $datos = $request->validarCon($animal);
            $antes = clone $animal;
            $cambiaLote = $this->cambiaLote($request, $animal->lote_id);

            $animal->fill(Arr::except($datos, 'lote_id'));

            if ($animal->isDirty()) {
                $animal->modificado_por = $request->user()->id;
                $animal->save();
            }

            if ($cambiaLote) {
                $this->moverAlLote($request, $animal, $destino, $cambios);
            }

            // Se compara con la ficha ya guardada: constan también los campos
            // que se han vaciado solos.
            $hechos = Cambios::entre($antes, $animal);

            if ($hechos !== []) {
                $registro->registrar(TipoActividad::AnimalEdicion, $request->user(), $animal, ['cambios' => $hechos]);
            }

            // Lo último: si algo de lo anterior falla, la base de datos se
            // deshace sola, pero una carpeta ya renombrada no. (Si el código
            // no cambia, no hace nada.)
            $almacen->renombrarCarpeta($antes->carpetaFotos(), $animal->carpetaFotos());

            return $animal;
        });

        return new AnimalResource($animal->cargarParaFicha());
    }

    /**
     * ¿Hay que cambiar el lote? Solo si la petición trae el campo lote_id y
     * es distinto del lote actual. Si el campo no viene, el animal conserva
     * su lote.
     *
     * En la edición se decide con el animal ya bloqueado: si otra persona lo
     * acaba de mover, se compara con el lote que tiene ahora.
     */
    private function cambiaLote(FormRequest $request, ?string $loteActual): bool
    {
        return $request->has('lote_id') && $request->validated('lote_id') !== $loteActual;
    }

    /**
     * Bloquea el lote de destino (null si el animal sale de su lote). Debe
     * ser lo PRIMERO de la transacción, por dos motivos:
     *
     * - El orden de los bloqueos: siempre el lote antes que el animal, como
     *   en CambiosLote. Si no, dos operaciones a la vez podrían quedarse
     *   esperando la una a la otra (un "deadlock").
     * - En MariaDB, la primera lectura normal de una transacción fija lo que
     *   esa transacción ve. Si se leyera el lote sin bloquearlo y otra
     *   persona lo archivara antes de bloquearlo, MariaDB respondería con el
     *   error 1020 (un error 500) en lugar de dejar que CambiosLote lo vea
     *   archivado y responda con un 422 claro.
     *
     * Aquí no se comprueba si el lote existe ni si está activo: en la edición
     * se bloquea antes de validar. Lo comprueban las reglas y CambiosLote.
     */
    private function bloquearDestino(FormRequest $request): ?Lote
    {
        $loteId = $request->input('lote_id');

        return is_string($loteId) ? Lote::whereKey(strtolower($loteId))->lockForUpdate()->first() : null;
    }

    /**
     * Mueve el animal con el servicio, que guarda el movimiento con un
     * identificador de operación propio y comprueba las reglas. No deja
     * entrada en la actividad: es parte del alta o de la edición.
     */
    private function moverAlLote(FormRequest $request, Animal $animal, ?Lote $destino, CambiosLote $cambios): void
    {
        $cambios->aplicarMovimiento([$animal->id], $destino, $request->user(), (string) Str::uuid());

        // El servicio cambia la base de datos, no este objeto: se vuelve a
        // leer para que la respuesta lleve el lote nuevo.
        $animal->refresh();
    }
}
