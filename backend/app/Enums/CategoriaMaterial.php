<?php

namespace App\Enums;

/**
 * Categoría de un material del almacén.
 *
 * Este es el ÚNICO sitio donde están las categorías: la validación las toma
 * de aquí y el frontend las pide a la API. Para añadir una basta con un caso
 * nuevo y su texto en texto(); no hace falta migración (la columna es un
 * texto) ni tocar el frontend.
 *
 * El orden de los casos es el orden en que se muestran: "Otros", al final.
 * El valor (entre comillas) se guarda en la base de datos: no se debe cambiar
 * cuando ya hay materiales. El texto sí se puede cambiar.
 */
enum CategoriaMaterial: string
{
    case Tablones = 'tablones';
    case Dornajos = 'dornajos';
    case Comederos = 'comederos';
    case Bebederos = 'bebederos';
    case Herramientas = 'herramientas';
    case Maquinaria = 'maquinaria';
    case Otros = 'otros';

    /**
     * Nombre que ve el usuario. Si se añade un caso sin su texto, "match"
     * lanza un error y las pruebas lo detectan.
     */
    public function texto(): string
    {
        return match ($this) {
            self::Tablones => 'Tablones',
            self::Dornajos => 'Dornajos',
            self::Comederos => 'Comederos',
            self::Bebederos => 'Bebederos',
            self::Herramientas => 'Herramientas',
            self::Maquinaria => 'Maquinaria',
            self::Otros => 'Otros',
        };
    }
}
