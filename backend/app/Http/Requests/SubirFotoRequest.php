<?php

namespace App\Http\Requests;

use App\Enums\TipoFoto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Subida de una foto a un animal (POST /api/animales/{animal}/fotos). La de
 * un material (SubirFotoMaterialRequest) solo cambia los tipos admitidos.
 *
 * Llega como "multipart/form-data" (el formato de los formularios con
 * archivos), no como JSON. El móvil ya ha preparado la foto: reducida, con su
 * miniatura y sin metadatos (los quita al redibujarla). Aquí se comprueba
 * que los dos archivos son JPEG y no pasan del tamaño ni de las dimensiones
 * máximas.
 *
 * La fecha que falta o que está en el futuro NO se rechaza: la corrige el
 * servicio AlmacenFotos (relojes del móvil y del PC desajustados).
 */
class SubirFotoRequest extends FormRequest
{
    /** Límites de la foto: 3 MB (en KB, como pide la regla "max") y 2560 px. */
    public const FOTO_MAX_KB = 3072;

    public const FOTO_MAX_PX = 2560;

    /** Límites de la miniatura: 300 KB y 640 px. */
    public const MINIATURA_MAX_KB = 300;

    public const MINIATURA_MAX_PX = 640;

    /**
     * Los UUID se comparan en minúsculas: "ABC…" y "abc…" son el mismo.
     */
    protected function prepareForValidation(): void
    {
        foreach (['id', 'tanda_id'] as $campo) {
            if (is_string($this->input($campo))) {
                $this->merge([$campo => strtolower($this->input($campo))]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // UUID generado en el cliente. Si la misma foto llega dos veces,
            // la segunda da 422 y no se duplica.
            'id' => ['required', 'uuid', Rule::unique('fotos', 'id')],
            // UUID común a las fotos que se suben juntas (opcional).
            'tanda_id' => ['nullable', 'uuid'],
            'tipo' => ['required', Rule::enum(TipoFoto::class)],
            'tomada_el' => ['nullable', 'date'],
            'foto' => $this->reglasArchivo(self::FOTO_MAX_KB, self::FOTO_MAX_PX),
            'miniatura' => $this->reglasArchivo(self::MINIATURA_MAX_KB, self::MINIATURA_MAX_PX),
        ];
    }

    /**
     * Reglas de un archivo de imagen, en este orden:
     * - bail: al primer fallo deja de comprobar ese campo (un solo mensaje).
     * - file + mimetypes: es un archivo JPEG.
     * - max: tamaño máximo en KB.
     * - dimensions: ancho y alto máximos en píxeles. Lee el contenido del
     *   archivo, así que un texto con extensión .jpg tampoco pasa.
     *
     * @return list<mixed>
     */
    private function reglasArchivo(int $maxKb, int $maxPx): array
    {
        return [
            'bail',
            'required',
            'file',
            'mimetypes:image/jpeg',
            'max:'.$maxKb,
            Rule::dimensions()->maxWidth($maxPx)->maxHeight($maxPx),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'Falta el identificador de la foto.',
            'id.uuid' => 'El identificador de la foto no es un UUID válido.',
            'id.unique' => 'Ya existe una foto con ese identificador.',
            'tanda_id.uuid' => 'El identificador de la tanda no es un UUID válido.',
            'tipo.required' => 'Falta el tipo de foto.',
            'tipo.enum' => 'El tipo de foto tiene que ser cara, costado o galería.',
            'tomada_el.date' => 'La fecha de la foto no es válida.',

            // Mensajes de los dos archivos (foto y miniatura)
            'required' => 'Falta la :attribute.',
            // El archivo no ha llegado bien: normalmente porque PHP lo ha
            // descartado por superar upload_max_filesize (php.ini).
            'uploaded' => 'No se ha podido recibir la :attribute; puede que sea demasiado grande.',
            'file' => 'La :attribute tiene que ser un archivo.',
            'mimetypes' => 'La :attribute tiene que ser una imagen JPEG.',
            'foto.max' => 'La foto no puede ocupar más de '.(self::FOTO_MAX_KB / 1024).' MB.',
            'miniatura.max' => 'La miniatura no puede ocupar más de '.self::MINIATURA_MAX_KB.' KB.',
            'dimensions' => 'La :attribute es demasiado grande: como máximo, '.self::FOTO_MAX_PX.' × '.self::FOTO_MAX_PX.' píxeles.',
            'miniatura.dimensions' => 'La miniatura es demasiado grande: como máximo, '.self::MINIATURA_MAX_PX.' × '.self::MINIATURA_MAX_PX.' píxeles.',
        ];
    }

    /**
     * Nombres de los campos en los mensajes generales ("Falta la foto.").
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'foto' => 'foto',
            'miniatura' => 'miniatura',
        ];
    }
}
