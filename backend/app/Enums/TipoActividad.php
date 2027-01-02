<?php

namespace App\Enums;

/**
 * Qué hizo el usuario en una entrada de la actividad.
 *
 * Se guarda el tipo y no una frase: el texto, el icono y el enlace de cada uno
 * los pone el frontend, así que se pueden cambiar también en lo ya guardado.
 *
 * Un tipo ya usado no se renombra: su valor está en la base de datos.
 */
enum TipoActividad: string
{
    // Animales
    case AnimalAlta = 'animal_alta';
    case AnimalAltaHistorica = 'animal_alta_historica';
    case AnimalEdicion = 'animal_edicion';
    case CensoCargado = 'censo_cargado';
    case AnimalesMovidos = 'animales_movidos';

    // Bajas
    case Baja = 'baja';
    case BajaCorregida = 'baja_corregida';
    case BajaAnulada = 'baja_anulada';

    // Lotes
    case LoteAlta = 'lote_alta';
    case LoteEdicion = 'lote_edicion';
    case LoteArchivado = 'lote_archivado';
    case LoteReactivado = 'lote_reactivado';

    // Conteo diario
    case Conteo = 'conteo';

    // Fotos de animales y de material
    case FotosAnadidas = 'fotos_anadidas';
    case FotoBorrada = 'foto_borrada';

    // Material
    case MaterialAlta = 'material_alta';
    case MaterialEdicion = 'material_edicion';
}
