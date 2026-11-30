import { formatearFecha } from '../utilidades/fechas.js'

/*
 * Utilidades para las fotos de una ficha, tal como llegan de la API
 * (animal.fotos: todas sus fotos, de la más reciente a la más antigua).
 */

export const TEXTOS_TIPO_FOTO = {
  cara: 'Cara',
  costado: 'Costado',
  galeria: 'Galería',
}

/* Foto actual de un tipo ('cara' o 'costado'), o null si no tiene. */
export function fotoDeTipo(fotos, tipo) {
  return fotos.find((foto) => foto.tipo === tipo) ?? null
}

/* Fotos de la galería, en el orden de la API (la más reciente primero). */
export function fotosDeGaleria(fotos) {
  return fotos.filter((foto) => foto.tipo === 'galeria')
}

/* Orden del visor: cara, costado y después la galería. */
export function fotosParaVisor(fotos) {
  return [
    fotoDeTipo(fotos, 'cara'),
    fotoDeTipo(fotos, 'costado'),
    ...fotosDeGaleria(fotos),
  ].filter(Boolean)
}

/* Texto para describir una foto: "Foto de cara del 10/05/2026". */
export function descripcionFoto(foto) {
  const fecha = formatearFecha(foto.tomada_el)
  return foto.tipo === 'galeria'
    ? `Foto de galería del ${fecha}`
    : `Foto de ${TEXTOS_TIPO_FOTO[foto.tipo].toLowerCase()} del ${fecha}`
}
