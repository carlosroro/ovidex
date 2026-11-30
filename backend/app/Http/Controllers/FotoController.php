<?php

namespace App\Http\Controllers;

use App\Enums\TipoFoto;
use App\Http\Requests\SubirFotoRequest;
use App\Http\Resources\FotoResource;
use App\Models\Animal;
use App\Models\Foto;
use App\Servicios\AlmacenFotos;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API de fotos: subir una foto a un animal, servir una foto o su miniatura y
 * borrar una foto de la galería.
 *
 * El controlador solo recibe la petición y responde: la validación la hace
 * SubirFotoRequest y el trabajo con los archivos, AlmacenFotos. Laravel crea
 * el servicio y lo pasa como parámetro ("inyección de dependencias").
 */
class FotoController extends Controller
{
    /**
     * Cabecera de caché de las imágenes. El contenido de una foto nunca
     * cambia (al pasar a la galería solo cambia su ruta en el disco), así que
     * el navegador puede guardarla un año. "private": solo en el navegador
     * del usuario, nunca en una caché compartida.
     */
    private const CACHE_IMAGENES = 'private, max-age=31536000, immutable';

    /**
     * POST /api/animales/{animal}/fotos — sube una foto. Si es de cara o
     * costado y ya había una, la anterior pasa a la galería.
     */
    public function store(SubirFotoRequest $request, Animal $animal, AlmacenFotos $almacen): JsonResponse
    {
        $foto = $almacen->guardar(
            $animal,
            $request->validated('id'),
            TipoFoto::from($request->validated('tipo')),
            $request->validated('tomada_el'),
            $request->file('foto'),
            $request->file('miniatura'),
            $request->user(),
        );

        return (new FotoResource($foto->load('creador')))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /api/fotos/{foto} — la foto en JPEG.
     */
    public function show(Foto $foto, AlmacenFotos $almacen): StreamedResponse
    {
        return $this->servir($almacen->rutaFoto($foto));
    }

    /**
     * GET /api/fotos/{foto}/miniatura — la miniatura en JPEG.
     */
    public function miniatura(Foto $foto, AlmacenFotos $almacen): StreamedResponse
    {
        return $this->servir($almacen->rutaMiniatura($foto));
    }

    /**
     * DELETE /api/fotos/{foto} — borra una foto de la galería. Con una cara o
     * un costado, el servicio lanza FotoNoBorrable y la API responde 422.
     */
    public function destroy(Foto $foto, AlmacenFotos $almacen): Response
    {
        $almacen->borrar($foto);

        return response()->noContent();
    }

    /**
     * Envía un archivo del disco "fotos" como imagen. Si el archivo no
     * existe (algo raro: la fila sí existe), responde 404.
     */
    private function servir(string $ruta): StreamedResponse
    {
        /** @var FilesystemAdapter $disco */
        $disco = Storage::disk('fotos');

        abort_unless($disco->exists($ruta), 404);

        return $disco->response($ruta, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => self::CACHE_IMAGENES,
        ]);
    }
}
