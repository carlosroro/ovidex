import { recuentoDe } from '../lotes/recuentos.js'

/*
 * Reparte los lotes activos para la pantalla de conteo:
 * - previstos: los que hay que contar. Tienen animales activos, cuentan
 *   corderos o ya se han contado hoy (aunque estén vacíos).
 * - vacios: los demás. Se pueden contar, pero no hacen falta.
 * Se mantiene el orden de la lista (por nombre).
 *
 * - recuentos: el Map de recuentosPorLote().
 * - contados: los lotes ya contados hoy, un Map o un Set con sus id.
 */
export function separarLotes(lotes, recuentos, contados) {
  const previstos = []
  const vacios = []

  for (const lote of lotes) {
    if (lote.estado !== 'activo') continue

    const hayQueContarlo =
      recuentoDe(recuentos, lote.id).total > 0 ||
      lote.cuenta_corderos ||
      contados.has(lote.id)

    if (hayQueContarlo) previstos.push(lote)
    else vacios.push(lote)
  }

  return { previstos, vacios }
}

/*
 * Número de lotes previstos que se guarda con cada conteo: los previstos y
 * cualquier otro que se haya contado (uno vacío, o uno archivado después de
 * contarlo). Sin repetir.
 */
export function numeroDeLotesPrevistos(previstos, idsContados) {
  return new Set([...previstos.map((lote) => lote.id), ...idsContados]).size
}
