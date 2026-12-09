<?php

namespace App\Servicios\CargaCenso;

use InvalidArgumentException;

/**
 * El texto de una celda no se entiende (por ejemplo, "Cordero" en Sexo o
 * "31/02/2021" en una fecha). El mensaje dice cómo escribirlo bien y se
 * muestra en la columna de esa celda.
 */
final class ValorNoValido extends InvalidArgumentException {}
