<?php

namespace App\Servicios;

use App\Enums\PrecisionFecha;
use App\Enums\TipoActividad;
use App\Enums\TipoFoto;
use App\Enums\TipoOperacionMaterial;
use App\Models\CambioMaterial;
use App\Models\Foto;
use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use App\Utilidades\HoraDelMovil;
use App\Utilidades\Texto;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Único sitio donde se crea y se cambia un material. Cada operación guarda a
 * la vez su historial: quién, cuándo y qué campos.
 *
 * Un cambio trae solo los campos modificados. En cada campo vale el cambio
 * que se hizo más tarde según la hora del móvil, llegue cuando llegue; el que
 * pierde se guarda igualmente en el historial, marcado como no aplicado.
 *
 * Los campos llegan ya validados, con los nombres de la API. La fecha de
 * compra y su precisión son un solo campo:
 *   'fecha_compra' => ['fecha' => '2021-01-01', 'precision' => 'anio']
 *
 * El historial y la actividad se guardan juntos, aquí, y la actividad solo
 * apunta a la operación del historial: los valores y lo que no se aplicó están
 * en un único sitio, así que no pueden decir cosas distintas.
 *
 * Peticiones que chocan (ver CLAUDE.md):
 * - crear() solo añade filas: si otra petición se adelanta, se REPITE.
 * - cambiar(), subirFoto() y borrarFoto() dependen de lo que ya hay: BLOQUEAN
 *   el material antes de leer.
 */
class Materiales
{
    /** Código de MariaDB: la fila ha cambiado desde que se leyó. */
    private const ERROR_REGISTRO_CAMBIADO = 1020;

    /** Campos que se pueden indicar en el alta. */
    private const CAMPOS_ALTA = [
        'nombre',
        'categoria',
        'cantidad',
        'ubicacion',
        'estado',
        'fecha_compra',
        'precio_unitario',
        'notas',
    ];

    public function __construct(
        private readonly AlmacenFotos $almacen,
        private readonly RegistroActividad $registro,
    ) {}

    // ---------------------------------------------------------------------
    // Alta
    // ---------------------------------------------------------------------

    /**
     * Da de alta un material. Reenviar la misma alta es seguro: devuelve el
     * material tal como está ahora, sin guardar nada más.
     *
     * @param  string  $id  UUID del material, generado en el cliente
     * @param  string  $cambiadoEl  hora del móvil con su desfase
     *                              ("2026-01-10T20:00:00+01:00")
     * @param  array<string, mixed>  $campos  los que falten quedan vacíos
     * @return array{material: Material, nuevo: bool}
     *
     * @throws ValidationException si ese UUID ya se usó con otros datos
     */
    public function crear(string $id, string $cambiadoEl, array $campos, User $usuario): array
    {
        try {
            return $this->intentarCrear($id, $cambiadoEl, $campos, $usuario);
        } catch (QueryException $e) {
            if (! $this->otraPeticionSeAdelanto($e)) {
                throw $e;
            }

            // La misma alta ha llegado dos veces a la vez y la otra ha
            // guardado antes el UUID. Se repite una sola vez, en una
            // transacción nueva, que ya encuentra esas filas y las trata como
            // un reenvío. Si también falla, el error sigue adelante.
            return $this->intentarCrear($id, $cambiadoEl, $campos, $usuario);
        }
    }

    /**
     * @param  array<string, mixed>  $campos
     * @return array{material: Material, nuevo: bool}
     */
    private function intentarCrear(string $id, string $cambiadoEl, array $campos, User $usuario): array
    {
        return DB::transaction(function () use ($id, $cambiadoEl, $campos, $usuario) {
            $hora = self::leerHora($cambiadoEl);
            // Todos los campos, también los que no vienen: así el historial
            // del alta está completo y un reenvío se compara entero.
            $valores = self::normalizar([...array_fill_keys(self::CAMPOS_ALTA, null), ...$campos]);

            // La operación del alta lleva el mismo UUID que el material.
            $existente = OperacionMaterial::with('cambios')->find($id);

            if ($existente !== null) {
                if (! $this->esReenvio($existente, TipoOperacionMaterial::Alta, $id, $hora, $valores)) {
                    throw self::error('id', 'Ya existe otro material con ese identificador.');
                }

                return ['material' => Material::findOrFail($id), 'nuevo' => false];
            }

            $orden = (new HoraDelMovil($hora, self::ahora()))->momentoDeOrden([]);

            $material = new Material(['id' => $id]);
            foreach ($valores as $campo => $valor) {
                self::ponerValor($material, $campo, $valor);
            }
            $material->archivado = false;
            $material->ultimo_cambio_el = $orden;
            $material->creado_por = $usuario->id;
            $material->modificado_por = $usuario->id;
            $material->save();

            $operacion = $this->nuevaOperacion($id, $material, TipoOperacionMaterial::Alta, $hora, $orden, $usuario);
            $operacion->save();
            foreach ($valores as $campo => $valor) {
                $operacion->cambios()->create(['campo' => $campo, 'valor_nuevo' => $valor, 'aplicado' => true]);
            }
            $this->registrar(TipoActividad::MaterialAlta, $operacion, $material, $usuario);

            return ['material' => $material, 'nuevo' => true];
        });
    }

    /**
     * ¿Ha fallado porque otra petición ha guardado el mismo UUID a la vez?
     * MariaDB responde con la clave repetida o, si esta transacción ya había
     * mirado la tabla, con el error 1020.
     */
    private function otraPeticionSeAdelanto(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || ($e->errorInfo[1] ?? null) === self::ERROR_REGISTRO_CAMBIADO;
    }

    // ---------------------------------------------------------------------
    // Cambios
    // ---------------------------------------------------------------------

    /**
     * Aplica un cambio: editar, archivar, reactivar o elegir la foto
     * principal. También a un material archivado: rechazarlo haría perder lo
     * que alguien cambió sin saber que otra persona lo había archivado.
     *
     * @param  string  $id  UUID del cambio, generado en el cliente
     * @param  string  $cambiadoEl  hora del móvil con su desfase
     * @param  array<string, mixed>  $campos  solo los que cambian
     * @return array{material: Material, sin_aplicar: list<string>} el
     *                                                              material como queda y los campos que no se han
     *                                                              aplicado
     *
     * @throws ValidationException si ese UUID ya se usó con otros datos, o la
     *                             foto elegida no es de este material
     */
    public function cambiar(Material $material, string $id, string $cambiadoEl, array $campos, User $usuario): array
    {
        return DB::transaction(function () use ($material, $id, $cambiadoEl, $campos, $usuario) {
            // Lo PRIMERO, antes de cualquier otra lectura: en MariaDB, la
            // primera lectura normal fija lo que ve la transacción. Quien
            // llegue a la vez espera aquí y después ve este cambio guardado.
            $material = Material::whereKey($material->id)->lockForUpdate()->firstOrFail();

            $hora = self::leerHora($cambiadoEl);
            $valores = self::normalizar($campos);

            $existente = OperacionMaterial::with('cambios')->find($id);
            if ($existente !== null) {
                if (! $this->esReenvio($existente, TipoOperacionMaterial::Edicion, $material->id, $hora, $valores)) {
                    throw self::error('id', 'Ya existe otro cambio con ese identificador.');
                }

                return ['material' => $material, 'sin_aplicar' => self::sinAplicar($existente->cambios)];
            }

            // Las fotos no cuentan: no cambian los datos del material.
            $anteriores = $material->operaciones()
                ->whereIn('tipo', [TipoOperacionMaterial::Alta, TipoOperacionMaterial::Edicion])
                ->with('cambios')
                ->get();

            $orden = (new HoraDelMovil($hora, self::ahora()))->momentoDeOrden(
                $anteriores->map(fn (OperacionMaterial $otra) => [$otra->cambiado_el, $otra->ordenado_el]),
            );
            $operacion = $this->nuevaOperacion($id, $material, TipoOperacionMaterial::Edicion, $hora, $orden, $usuario);

            $carpetaAntes = $material->carpetaFotos();
            $cambios = $this->aplicar($operacion, $valores, $material, $anteriores);

            // El último en modificarlo es el del cambio más reciente, no el
            // del último en llegar.
            if ($anteriores->every(fn (OperacionMaterial $otra) => OperacionMaterial::comparar($operacion, $otra) > 0)) {
                $material->ultimo_cambio_el = $orden;
                $material->modificado_por = $usuario->id;
            }

            $material->save();
            $operacion->save();
            $operacion->cambios()->saveMany($cambios);

            // Confirmar lo que ya había va al historial (decide qué cambio vale
            // después), pero no es actividad: no ha cambiado nada. Lo que no se
            // aplica sí lo es: alguien lo hizo y conviene que lo vea.
            if ($cambios->contains(fn (CambioMaterial $cambio) => $cambio->valor_anterior !== $cambio->valor_nuevo)) {
                $this->registrar(TipoActividad::MaterialEdicion, $operacion, $material, $usuario);
            }

            // Lo último, porque los archivos no los deshace la transacción:
            // si no se puede renombrar, lanza un error y no se guarda nada.
            $this->almacen->renombrarCarpeta($carpetaAntes, $material->carpetaFotos());

            return ['material' => $material, 'sin_aplicar' => self::sinAplicar($cambios)];
        });
    }

    /**
     * Decide campo a campo si el cambio vale, y si vale lo pone en el
     * material (sin guardarlo todavía).
     *
     * @param  array<string, mixed>  $valores
     * @param  Collection<int, OperacionMaterial>  $anteriores
     * @return Collection<int, CambioMaterial>
     */
    private function aplicar(OperacionMaterial $operacion, array $valores, Material $material, Collection $anteriores): Collection
    {
        return collect($valores)->map(function (mixed $valor, string $campo) use ($operacion, $material, $anteriores) {
            $sePuede = $campo !== 'foto_principal_id' || $this->fotoDisponible($material, $valor);
            $aplicado = $sePuede && ! $this->hayOtroPosterior($operacion, $campo, $anteriores);

            // También se guardan los que no se aplican y los que no cambian el
            // valor: confirmar "8" a las 10:05 tiene que ganar a un "5" de las
            // 10:02 que llegue después.
            $cambio = new CambioMaterial([
                'campo' => $campo,
                'valor_anterior' => self::valorActual($material, $campo),
                'valor_nuevo' => $valor,
                'aplicado' => $aplicado,
            ]);

            if ($aplicado) {
                self::ponerValor($material, $campo, $valor);
            }

            return $cambio;
        })->values();
    }

    /**
     * ¿Hay ya una edición de ese campo hecha más tarde que esta? El alta no
     * cuenta: una edición siempre se hizo sobre un material que ya existía,
     * aunque los relojes de dos móviles digan otra cosa.
     *
     * Basta con mirar las aplicadas: una que no se aplicó perdió frente a
     * otra aún más reciente (o elegía una foto borrada, y no debe estorbar).
     *
     * @param  Collection<int, OperacionMaterial>  $anteriores
     */
    private function hayOtroPosterior(OperacionMaterial $operacion, string $campo, Collection $anteriores): bool
    {
        return $anteriores->contains(
            fn (OperacionMaterial $otra) => $otra->tipo === TipoOperacionMaterial::Edicion
                && $otra->cambios->contains(fn (CambioMaterial $cambio) => $cambio->campo === $campo && $cambio->aplicado)
                && OperacionMaterial::comparar($otra, $operacion) > 0,
        );
    }

    /**
     * ¿Se puede usar esa foto como principal? Null es "ninguna elegida".
     *
     * Si la foto se borró entretanto, no se puede, pero tampoco es un error:
     * rechazarlo dejaría el cambio atascado en el móvil.
     *
     * @throws ValidationException si es de otra ficha o nunca existió
     */
    private function fotoDisponible(Material $material, ?string $fotoId): bool
    {
        if ($fotoId === null) {
            return true;
        }

        $foto = Foto::find($fotoId);

        if ($foto === null) {
            $borrada = $material->operaciones()
                ->where('tipo', TipoOperacionMaterial::FotoBorrada)
                ->where('foto_id', $fotoId)
                ->exists();

            return $borrada ? false : throw self::error('campos.foto_principal_id', 'Esa foto no existe.');
        }

        if ($foto->ficha_type !== $material->getMorphClass() || $foto->ficha_id !== $material->id) {
            throw self::error('campos.foto_principal_id', 'Esa foto no es de este material.');
        }

        return true;
    }

    // ---------------------------------------------------------------------
    // Fotos
    // ---------------------------------------------------------------------

    /**
     * Añade una foto (siempre de galería) y lo apunta en el historial. Los
     * archivos los coloca AlmacenFotos, igual que los de los animales.
     *
     * En el historial hay una operación por foto; en la actividad, una entrada
     * por tanda.
     *
     * @param  string|null  $tandaId  UUID común a las fotos que se suben juntas;
     *                                sin él, la foto es su propia tanda
     *
     * @throws ValidationException si ese UUID ya se usó
     */
    public function subirFoto(
        Material $material,
        string $id,
        ?string $tomadaEl,
        UploadedFile $foto,
        UploadedFile $miniatura,
        User $usuario,
        ?string $tandaId = null,
    ): Foto {
        return DB::transaction(function () use ($material, $id, $tomadaEl, $foto, $miniatura, $usuario, $tandaId) {
            // Lo primero, antes incluso de bloquear el material (ver
            // registrarTanda()): el orden es siempre tanda → ficha.
            $this->registro->registrarTanda($tandaId ?? $id, $usuario, $material);

            // Se usa el material recién bloqueado, no el que llega: si otra
            // persona acaba de cambiar el nombre, su carpeta ya es otra.
            $material = Material::whereKey($material->id)->lockForUpdate()->firstOrFail();

            // La petición ya lo comprueba, pero la misma foto puede haber
            // llegado a la vez. Y si se subió y se borró, la fila no está pero
            // su operación sí: un reenvío atrasado no debe devolverla.
            if (Foto::whereKey($id)->exists() || OperacionMaterial::whereKey($id)->exists()) {
                throw self::error('id', 'Ya existe una foto con ese identificador.');
            }

            $this->apuntarFoto($id, $material, TipoOperacionMaterial::FotoAnadida, $id, $usuario);

            // Lo último, porque los archivos no los deshace la transacción.
            return $this->almacen->guardar(
                $material, $id, TipoFoto::Galeria, $tomadaEl, $foto, $miniatura, $usuario, $tandaId,
            );
        });
    }

    /**
     * Borra una foto y lo apunta en el historial. Si era la principal, la
     * clave foránea de foto_principal_id la deja vacía en la misma
     * transacción, y vuelve a mostrarse la más reciente.
     *
     * @throws ModelNotFoundException si otra persona ya la ha borrado (404)
     */
    public function borrarFoto(Foto $foto, User $usuario): void
    {
        DB::transaction(function () use ($foto, $usuario) {
            $material = Material::whereKey($foto->ficha_id)->lockForUpdate()->firstOrFail();
            $foto = Foto::findOrFail($foto->id);
            // Para que la carpeta salga del material bloqueado.
            $foto->setRelation('ficha', $material);

            $operacion = $this->apuntarFoto(
                (string) Str::uuid(), $material, TipoOperacionMaterial::FotoBorrada, $foto->id, $usuario,
            );
            $this->registro->registrarFotoBorrada($foto, $material, $usuario, $operacion->ordenado_el);

            $this->almacen->borrar($foto);
        });
    }

    /**
     * Operación de una foto, con la hora del servidor. No cambia el último en
     * modificar el material ni compite con los cambios de sus campos.
     */
    private function apuntarFoto(
        string $id,
        Material $material,
        TipoOperacionMaterial $tipo,
        string $fotoId,
        User $usuario,
    ): OperacionMaterial {
        $ahora = self::ahora();
        $operacion = $this->nuevaOperacion($id, $material, $tipo, $ahora, $ahora, $usuario);
        $operacion->foto_id = $fotoId;
        $operacion->save();

        return $operacion;
    }

    // ---------------------------------------------------------------------
    // Ayudantes
    // ---------------------------------------------------------------------

    /**
     * La entrada de la actividad de una operación del historial: su mismo
     * identificador y sus mismas horas, sin copiar los valores.
     */
    private function registrar(TipoActividad $tipo, OperacionMaterial $operacion, Material $material, User $usuario): void
    {
        $this->registro->registrar(
            $tipo,
            $usuario,
            $material,
            operacionId: $operacion->id,
            hechaEl: $operacion->cambiado_el,
            ordenadaEl: $operacion->ordenado_el,
        );
    }

    /**
     * ¿Es la misma operación, enviada otra vez?
     *
     * @param  array<string, mixed>  $valores
     */
    private function esReenvio(
        OperacionMaterial $guardada,
        TipoOperacionMaterial $tipo,
        string $materialId,
        CarbonImmutable $hora,
        array $valores,
    ): bool {
        $guardados = $guardada->cambios->pluck('valor_nuevo', 'campo')->all();
        // El orden de los campos no importa; sus valores y tipos, sí.
        ksort($guardados);
        ksort($valores);

        return $guardada->tipo === $tipo
            && $guardada->material_id === $materialId
            && $guardada->cambiado_el->equalTo($hora)
            && $guardados === $valores;
    }

    private function nuevaOperacion(
        string $id,
        Material $material,
        TipoOperacionMaterial $tipo,
        CarbonImmutable $hora,
        CarbonImmutable $orden,
        User $usuario,
    ): OperacionMaterial {
        $operacion = new OperacionMaterial([
            'id' => $id,
            'material_id' => $material->id,
            'tipo' => $tipo,
            // En UTC: al guardar, Laravel escribe la hora tal cual.
            'cambiado_el' => $hora->utc(),
        ]);
        $operacion->ordenado_el = $orden;
        $operacion->creado_por = $usuario->id;

        return $operacion;
    }

    /**
     * Cada valor, tal como se guarda y se compara en el historial.
     *
     * @param  array<string, mixed>  $campos
     * @return array<string, mixed>
     */
    private static function normalizar(array $campos): array
    {
        return collect($campos)->map(fn (mixed $valor, string $campo) => match ($campo) {
            'nombre' => Texto::sinEspaciosSobrantes($valor),
            'ubicacion' => Texto::sinEspaciosSobrantes($valor ?? '') ?: null,
            'categoria', 'estado', 'notas', 'foto_principal_id' => $valor,
            'cantidad' => (int) $valor,
            'archivado' => (bool) $valor,
            // Siempre con 6 decimales y como texto: "12.5" y "12.50" son el
            // mismo precio. BigDecimal es exacto; float no lo sería.
            'precio_unitario' => $valor === null ? null : (string) BigDecimal::of($valor)->toScale(6),
            'fecha_compra' => $valor === null ? null : [
                'fecha' => PrecisionFecha::from($valor['precision'])->normalizar($valor['fecha']),
                'precision' => $valor['precision'],
            ],
        })->all();
    }

    /**
     * Valor que tiene ahora un campo, en el mismo formato que normalizar().
     */
    private static function valorActual(Material $material, string $campo): mixed
    {
        return match ($campo) {
            'categoria', 'estado' => $material->{$campo}->value,
            'fecha_compra' => $material->fecha_compra === null ? null : [
                'fecha' => $material->fecha_compra->toDateString(),
                'precision' => $material->precision_compra->value,
            ],
            default => $material->{$campo},
        };
    }

    private static function ponerValor(Material $material, string $campo, mixed $valor): void
    {
        if ($campo === 'fecha_compra') {
            $material->fecha_compra = $valor['fecha'] ?? null;
            $material->precision_compra = $valor['precision'] ?? null;

            return;
        }

        $material->{$campo} = $valor;
    }

    /**
     * @param  Collection<int, CambioMaterial>  $cambios
     * @return list<string>
     */
    private static function sinAplicar(Collection $cambios): array
    {
        return $cambios->reject(fn (CambioMaterial $cambio) => $cambio->aplicado)->pluck('campo')->values()->all();
    }

    /**
     * Sin fracciones de segundo, como se guarda en la base de datos.
     */
    private static function leerHora(string $hora): CarbonImmutable
    {
        return CarbonImmutable::parse($hora)->startOfSecond();
    }

    private static function ahora(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfSecond();
    }

    private static function error(string $campo, string $mensaje): ValidationException
    {
        return ValidationException::withMessages([$campo => $mensaje]);
    }
}
