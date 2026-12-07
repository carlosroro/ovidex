/*
 * Textos de la anulación de una baja, en la ficha.
 *
 * - explicacionAnular(animal): qué va a pasar, para el diálogo de
 *   confirmación, según el lote que tiene ahora la ficha.
 * - resultadoAnulacion(antes, despues): qué ha pasado de verdad, según el
 *   animal que devuelve la API. Puede no coincidir con lo anunciado: otra
 *   persona podría haber archivado el lote mientras el diálogo estaba
 *   abierto. Por eso se compara el lote de antes con el de después.
 *
 * Los animales son los de la API: lote_id y lote { id, nombre, estado }.
 */

const VUELVE = 'El animal volverá al rebaño como activo.'

export function explicacionAnular(animal) {
  const lote = animal.lote

  if (!animal.lote_id) return `${VUELVE} Seguirá sin lote.`

  if (lote?.estado === 'archivado') {
    return `${VUELVE} Su lote, «${lote.nombre}», está archivado, así que volverá sin lote.`
  }

  return lote
    ? `${VUELVE} Seguirá en el lote «${lote.nombre}».`
    : `${VUELVE} Seguirá en su lote.`
}

export function resultadoAnulacion(antes, despues) {
  // El aviso ya lleva el título "Baja anulada"
  const base = 'El animal vuelve a estar activo'

  // Tenía lote y ya no: su lote estaba archivado y ha salido de él
  if (antes.lote_id && !despues.lote_id) {
    const nombre = antes.lote?.nombre
    return nombre
      ? `${base} y se ha quedado sin lote, porque su lote «${nombre}» está archivado.`
      : `${base} y se ha quedado sin lote, porque su lote está archivado.`
  }

  if (despues.lote_id) {
    const nombre = despues.lote?.nombre
    return nombre ? `${base} en el lote «${nombre}».` : `${base} en su lote.`
  }

  return `${base}, sin lote.`
}
