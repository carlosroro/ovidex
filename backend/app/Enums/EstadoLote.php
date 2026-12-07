<?php

namespace App\Enums;

/**
 * Estado de un lote. Los lotes no se borran: se archivan. A un lote archivado
 * no se pueden asignar animales, pero se puede reactivar.
 */
enum EstadoLote: string
{
    case Activo = 'activo';
    case Archivado = 'archivado';
}
