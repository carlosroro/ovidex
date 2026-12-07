/*
 * Recuentos de animales por lote, calculados en el navegador a partir del
 * censo completo. Así cambian en cuanto se mueve un animal, sin volver a
 * pedir nada al servidor (y el conteo diario podrá compararlos igual).
 *
 * Solo cuentan los animales ACTIVOS. Las hembras se muestran como "ovejas"
 * y los machos como "carneros".
 */

// Recuento de un lote sin animales
export const RECUENTO_VACIO = Object.freeze({
  ovejas: 0,
  carneros: 0,
  total: 0,
})

/*
 * Devuelve un Map: id del lote → { ovejas, carneros, total }. Los animales
 * sin lote van con la clave null. Los lotes sin animales activos no
 * aparecen: usa recuentoDe() para leerlo, que devuelve ceros.
 */
export function recuentosPorLote(animales) {
  const recuentos = new Map()

  for (const animal of animales) {
    if (animal.estado !== 'activa') continue

    const clave = animal.lote_id ?? null
    const actual = recuentos.get(clave) ?? { ...RECUENTO_VACIO }

    if (animal.sexo === 'macho') actual.carneros++
    else actual.ovejas++
    actual.total++

    recuentos.set(clave, actual)
  }

  return recuentos
}

/*
 * Recuento de un lote (o de los animales sin lote, con loteId null).
 */
export function recuentoDe(recuentos, loteId) {
  return recuentos.get(loteId ?? null) ?? RECUENTO_VACIO
}

/*
 * "12 ovejas · 1 carnero", "1 oveja · 0 carneros"…
 */
export function textoRecuento({ ovejas, carneros }) {
  const textoOvejas = `${ovejas} ${ovejas === 1 ? 'oveja' : 'ovejas'}`
  const textoCarneros = `${carneros} ${carneros === 1 ? 'carnero' : 'carneros'}`

  return `${textoOvejas} · ${textoCarneros}`
}
