<?php

namespace Tests\Soporte;

use App\Enums\TipoFoto;
use App\Models\Animal;
use App\Models\Foto;
use App\Models\Material;
use App\Models\User;
use App\Servicios\AlmacenFotos;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Ayudantes para las pruebas de la API de fotos.
 *
 * Las imágenes se generan con GD (UploadedFile::fake()->image()): son
 * rectángulos de color, nunca fotos reales. El disco "fotos" está en la
 * carpeta temporal del sistema (lo prepara Tests\TestCase).
 */
trait FotosDePrueba
{
    /**
     * Datos válidos para subir una foto, con un UUID nuevo. Cada prueba
     * cambia solo lo que quiere comprobar.
     *
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    protected function datosFoto(array $cambios = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'tipo' => 'galeria',
            'tomada_el' => '2026-11-20T12:00:00+01:00',
            'foto' => UploadedFile::fake()->image('foto.jpg', 1920, 1440),
            'miniatura' => UploadedFile::fake()->image('miniatura.jpg', 480, 360),
        ], $cambios);
    }

    /**
     * Sube una foto a un animal por la API, como lo hará el frontend:
     * formulario multipart (no JSON) pidiendo la respuesta en JSON.
     *
     * @param  array<string, mixed>  $datos
     */
    protected function subirFoto(Animal|string $animal, array $datos): TestResponse
    {
        $id = $animal instanceof Animal ? $animal->id : $animal;

        return $this->withHeader('Accept', 'application/json')
            ->post("/api/animales/{$id}/fotos", $datos);
    }

    /**
     * Igual, a un material.
     *
     * @param  array<string, mixed>  $datos
     */
    protected function subirFotoMaterial(Material|string $material, array $datos): TestResponse
    {
        $id = $material instanceof Material ? $material->id : $material;

        return $this->withHeader('Accept', 'application/json')
            ->post("/api/materiales/{$id}/fotos", $datos);
    }

    /**
     * Crea una foto ya guardada (sin pasar por la API), para las pruebas de
     * ver y borrar.
     */
    protected function crearFoto(Animal $animal, TipoFoto $tipo, User $autor, string $tomadaEl = '2026-11-20T12:00:00+01:00'): Foto
    {
        return app(AlmacenFotos::class)->guardar(
            $animal,
            (string) Str::uuid(),
            $tipo,
            $tomadaEl,
            UploadedFile::fake()->image('foto.jpg', 1920, 1440),
            UploadedFile::fake()->image('miniatura.jpg', 480, 360),
            $autor,
        );
    }

    protected function discoFotos(): FilesystemAdapter
    {
        /** @var FilesystemAdapter */
        return Storage::disk('fotos');
    }
}
