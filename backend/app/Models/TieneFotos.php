<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Contrato de los modelos que pueden tener fotos (ahora Animal; más adelante
 * material y partos). El servicio AlmacenFotos trabaja con cualquier modelo
 * que lo cumpla, sin saber si es un animal o otra cosa.
 */
interface TieneFotos
{
    /**
     * Carpeta de las fotos de esta ficha dentro del disco "fotos", sin barra
     * al principio ni al final. Por ejemplo: "ovejas/ES000000000001".
     */
    public function carpetaFotos(): string;

    /**
     * Fotos de la ficha.
     *
     * @return MorphMany<Foto, Model>
     */
    public function fotos(): MorphMany;
}
