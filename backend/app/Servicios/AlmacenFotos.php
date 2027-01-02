<?php

namespace App\Servicios;

use App\Enums\TipoFoto;
use App\Exceptions\CarpetaFotosNoRenombrable;
use App\Exceptions\FotoNoBorrable;
use App\Models\Foto;
use App\Models\TieneFotos;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Coloca, mueve, borra y renombra los archivos de las fotos, y mantiene la
 * tabla "fotos" de acuerdo con ellos.
 *
 * Sirve para cualquier ficha que cumpla TieneFotos (Animal y Material; más
 * adelante, partos). Las fotos de un material pasan antes por el servicio
 * Materiales, que las apunta en su historial.
 *
 * Organización de la carpeta de una ficha (por ejemplo ovejas/ES000000000001):
 *   2026-11-28_cara.jpg                     cara actual
 *   2026-11-28_costado.jpg                  costado actual
 *   galeria/2026-11-28_ab12cd34.jpg         foto de galería
 *   galeria/2026-05-10_cara_9f8e7d6c.jpg    cara sustituida
 *   miniaturas/…                            miniaturas, con la misma ruta
 * (ab12cd34 son los 8 primeros caracteres del UUID de la foto, para que dos
 * nombres no coincidan nunca).
 */
class AlmacenFotos
{
    private const CARPETA_GALERIA = 'galeria';

    private const CARPETA_MINIATURAS = 'miniaturas';

    // ---------------------------------------------------------------------
    // Nombres y rutas
    // ---------------------------------------------------------------------

    /**
     * Archivo de una foto nueva, relativo a la carpeta de su ficha.
     * $fecha es "AAAA-MM-DD".
     */
    public static function nombreArchivo(TipoFoto $tipo, string $fecha, string $id): string
    {
        return match ($tipo) {
            TipoFoto::Cara, TipoFoto::Costado => "{$fecha}_{$tipo->value}.jpg",
            TipoFoto::Galeria => self::CARPETA_GALERIA."/{$fecha}_".self::idCorto($id).'.jpg',
        };
    }

    /**
     * Archivo de una cara o un costado que pasa a la galería al sustituirlo.
     * La fecha se toma del nombre que ya tenía, para que no cambie.
     */
    public static function nombreSustituida(Foto $foto): string
    {
        $fecha = substr(basename($foto->archivo), 0, 10);

        return self::CARPETA_GALERIA."/{$fecha}_{$foto->tipo->value}_".self::idCorto($foto->id).'.jpg';
    }

    /**
     * Ruta de la miniatura correspondiente a un archivo de foto (relativa a
     * la carpeta de la ficha).
     */
    public static function archivoMiniatura(string $archivo): string
    {
        return self::CARPETA_MINIATURAS.'/'.$archivo;
    }

    /**
     * Ruta completa de una foto dentro del disco "fotos".
     */
    public function rutaFoto(Foto $foto): string
    {
        return $this->carpetaDe($foto).'/'.$foto->archivo;
    }

    /**
     * Ruta completa de la miniatura de una foto dentro del disco "fotos".
     */
    public function rutaMiniatura(Foto $foto): string
    {
        return $this->carpetaDe($foto).'/'.self::archivoMiniatura($foto->archivo);
    }

    // ---------------------------------------------------------------------
    // Subir (y sustituir)
    // ---------------------------------------------------------------------

    /**
     * Guarda una foto nueva en una ficha. Si es de cara o costado y la ficha
     * ya tenía una de ese tipo, la anterior pasa a la galería.
     *
     * $tomadaEl es la fecha en que se hizo, tal como la envía el móvil
     * (con su desfase horario, por ejemplo "2026-11-28T00:30:00+01:00").
     * Si falta o está en el futuro, se usa la hora actual.
     *
     * $tandaId agrupa las fotos que se suben juntas; sin él, la foto es su
     * propia tanda. La actividad no se registra aquí: lo hace quien llama,
     * antes de bloquear nada (ver RegistroActividad::registrarTanda()).
     *
     * Si algo falla a mitad, se deshacen los cambios de archivos ya hechos y
     * la transacción deshace los de la base de datos: no quedan a medias.
     */
    public function guardar(
        Model&TieneFotos $ficha,
        string $id,
        TipoFoto $tipo,
        ?string $tomadaEl,
        UploadedFile $foto,
        UploadedFile $miniatura,
        User $usuario,
        ?string $tandaId = null,
    ): Foto {
        $fecha = self::fechaDeLaFoto($tomadaEl);

        // Lista de lo que se ha hecho en el disco, para poder deshacerlo.
        $hechos = [];

        try {
            return DB::transaction(function () use ($ficha, $id, $tipo, $fecha, $foto, $miniatura, $usuario, $tandaId, &$hechos) {
                // Bloquea la fila de la ficha hasta el final de la transacción:
                // si llegan dos caras a la vez, la segunda espera a la primera
                // y no quedan dos caras.
                $ficha->newQuery()->whereKey($ficha->getKey())->lockForUpdate()->first();

                $carpeta = $ficha->carpetaFotos();

                if ($tipo->esIdentificacion()) {
                    $this->pasarAGaleria($ficha, $tipo, $usuario, $hechos);
                }

                $archivo = self::nombreArchivo($tipo, $fecha->format('Y-m-d'), $id);
                $this->escribir($carpeta.'/'.$archivo, $foto, $hechos);
                $this->escribir($carpeta.'/'.self::archivoMiniatura($archivo), $miniatura, $hechos);

                [$ancho, $alto] = getimagesize($foto->getRealPath()) ?: [0, 0];

                $nueva = new Foto([
                    'id' => $id,
                    'tipo' => $tipo,
                    'archivo' => $archivo,
                    // En la base de datos, siempre en UTC (la zona de la app).
                    'tomada_el' => $fecha->utc(),
                    'ancho' => $ancho,
                    'alto' => $alto,
                    'tamano' => $foto->getSize(),
                    'tanda_id' => $tandaId ?? $id,
                ]);
                $nueva->ficha()->associate($ficha);
                $nueva->creado_por = $usuario->id;
                $nueva->modificado_por = $usuario->id;
                $nueva->save();

                return $nueva;
            });
        } catch (Throwable $error) {
            $this->deshacer($hechos);

            throw $error;
        }
    }

    /**
     * Si la ficha tiene una foto del tipo indicado (cara o costado), la pasa
     * a la galería: mueve sus archivos y cambia su tipo. Su fecha y su autor
     * no cambian.
     *
     * @param  list<array{string, string, string|null}>  $hechos
     */
    private function pasarAGaleria(Model&TieneFotos $ficha, TipoFoto $tipo, User $usuario, array &$hechos): void
    {
        $anterior = $ficha->fotos()->where('tipo', $tipo)->first();
        if ($anterior === null) {
            return;
        }

        $carpeta = $ficha->carpetaFotos();
        $nuevoArchivo = self::nombreSustituida($anterior);

        $this->mover($carpeta.'/'.$anterior->archivo, $carpeta.'/'.$nuevoArchivo, $hechos);
        $this->mover(
            $carpeta.'/'.self::archivoMiniatura($anterior->archivo),
            $carpeta.'/'.self::archivoMiniatura($nuevoArchivo),
            $hechos,
        );

        $anterior->tipo = TipoFoto::Galeria;
        $anterior->archivo = $nuevoArchivo;
        $anterior->modificado_por = $usuario->id;
        $anterior->save();
    }

    // ---------------------------------------------------------------------
    // Borrar
    // ---------------------------------------------------------------------

    /**
     * Borra una foto de la galería: su fila y sus dos archivos. Las de cara y
     * costado no se pueden borrar.
     *
     * Primero se borra la fila y después los archivos: si fallara el borrado
     * de un archivo, quedaría un archivo suelto (que no molesta), nunca una
     * foto en la ficha sin su archivo.
     *
     * Por lo mismo, si se llama dentro de una transacción, los archivos
     * esperan a que se confirme (afterCommit): si se deshace, la fila vuelve y
     * sus archivos siguen ahí. Sin transacción, se borran al momento.
     */
    public function borrar(Foto $foto): void
    {
        if ($foto->tipo->esIdentificacion()) {
            throw new FotoNoBorrable;
        }

        $rutas = [$this->rutaFoto($foto), $this->rutaMiniatura($foto)];

        $foto->delete();

        DB::afterCommit(function () use ($rutas) {
            foreach ($rutas as $ruta) {
                try {
                    $this->disco()->delete($ruta);
                } catch (Throwable $error) {
                    Log::warning('No se ha podido borrar el archivo de una foto borrada', [
                        'ruta' => $ruta,
                        'error' => $error->getMessage(),
                    ]);
                }
            }
        });
    }

    // ---------------------------------------------------------------------
    // Renombrar la carpeta de una ficha
    // ---------------------------------------------------------------------

    /**
     * Renombra la carpeta de fotos de una ficha (por ejemplo, al corregir el
     * código oficial de un animal). Si la ficha no tiene carpeta (no tiene
     * fotos), no hace nada.
     *
     * @throws CarpetaFotosNoRenombrable si ya existe la carpeta nueva o no se
     *                                   puede mover.
     */
    public function renombrarCarpeta(string $antes, string $despues): void
    {
        if ($antes === $despues || ! $this->disco()->directoryExists($antes)) {
            return;
        }

        if ($this->disco()->exists($despues)) {
            throw new CarpetaFotosNoRenombrable("Ya existe la carpeta de fotos {$despues}");
        }

        // El disco de Laravel solo sabe mover archivos sueltos; para mover una
        // carpeta entera se usa la ruta real en el disco duro.
        $movida = File::moveDirectory($this->disco()->path($antes), $this->disco()->path($despues));

        if (! $movida) {
            throw new CarpetaFotosNoRenombrable("No se ha podido mover {$antes} a {$despues}");
        }
    }

    // ---------------------------------------------------------------------
    // Ayudantes
    // ---------------------------------------------------------------------

    private function disco(): Filesystem
    {
        return Storage::disk('fotos');
    }

    private function carpetaDe(Foto $foto): string
    {
        /** @var Model&TieneFotos $ficha */
        $ficha = $foto->ficha;

        return $ficha->carpetaFotos();
    }

    /**
     * 8 primeros caracteres del UUID (los que hay antes del primer guion).
     */
    private static function idCorto(string $id): string
    {
        return substr($id, 0, 8);
    }

    /**
     * Fecha en que se hizo la foto. Conserva el desfase horario enviado por
     * el móvil, para que la fecha del nombre del archivo sea la que veía el
     * móvil y no la de UTC. Si falta o es futura, la hora actual.
     */
    private static function fechaDeLaFoto(?string $tomadaEl): CarbonImmutable
    {
        $ahora = CarbonImmutable::now();

        if ($tomadaEl === null || $tomadaEl === '') {
            return $ahora;
        }

        $fecha = CarbonImmutable::parse($tomadaEl);

        return $fecha->greaterThan($ahora) ? $ahora : $fecha;
    }

    /**
     * Escribe un archivo subido en una ruta del disco y lo apunta en $hechos.
     * Nunca sobrescribe: si ya hay un archivo, es que algo no cuadra.
     *
     * @param  list<array{string, string, string|null}>  $hechos
     */
    private function escribir(string $ruta, UploadedFile $archivo, array &$hechos): void
    {
        if ($this->disco()->exists($ruta)) {
            throw new RuntimeException("Ya existe el archivo de foto {$ruta}");
        }

        $this->disco()->putFileAs(dirname($ruta), $archivo, basename($ruta));
        $hechos[] = ['escrito', $ruta, null];
    }

    /**
     * Mueve un archivo dentro del disco y lo apunta en $hechos.
     * Nunca sobrescribe el destino.
     *
     * @param  list<array{string, string, string|null}>  $hechos
     */
    private function mover(string $desde, string $hacia, array &$hechos): void
    {
        if ($this->disco()->exists($hacia)) {
            throw new RuntimeException("Ya existe el archivo de foto {$hacia}");
        }

        $this->disco()->move($desde, $hacia);
        $hechos[] = ['movido', $desde, $hacia];
    }

    /**
     * Deshace, en orden inverso, lo apuntado en $hechos: borra lo escrito y
     * devuelve a su sitio lo movido. Si algo no se puede deshacer, lo apunta
     * en el log y sigue con lo demás.
     *
     * @param  list<array{string, string, string|null}>  $hechos
     */
    private function deshacer(array $hechos): void
    {
        foreach (array_reverse($hechos) as [$accion, $ruta, $destino]) {
            try {
                if ($accion === 'escrito') {
                    $this->disco()->delete($ruta);
                } else {
                    $this->disco()->move($destino, $ruta);
                }
            } catch (Throwable $error) {
                Log::error('No se ha podido deshacer un cambio en las fotos', [
                    'accion' => $accion,
                    'ruta' => $ruta,
                    'destino' => $destino,
                    'error' => $error->getMessage(),
                ]);
            }
        }
    }
}
