/*
 * Cálculos sobre los conteos: diferencias con el censo y totales. Son
 * funciones puras (no piden nada al servidor), así que en la fase 2 servirán
 * igual con los datos guardados en el móvil.
 */

/*
 * Diferencia de adultos con lo que esperaba el censo al contar: negativa si
 * faltan, positiva si sobran. Los corderos no se comparan.
 */
export const diferenciaDe = (conteo) =>
  conteo.adultos - conteo.adultos_esperados

export const textoFaltan = (n) => (n === 1 ? 'Falta 1' : `Faltan ${n}`)
export const textoSobran = (n) => (n === 1 ? 'Sobra 1' : `Sobran ${n}`)

/* "Cuadra", "Falta 1", "Faltan 2", "Sobra 1"… */
export function textoDiferencia(diferencia) {
  if (diferencia === 0) return 'Cuadra'

  return diferencia < 0 ? textoFaltan(-diferencia) : textoSobran(diferencia)
}

/*
 * Totales de unos conteos (o de lo escrito en pantalla): { adultos, corderos,
 * total, corderosContados }. Lo que está sin contar (null) no suma;
 * corderosContados distingue "0 corderos" de "no se contó ninguno".
 */
export function totalesDe(conteos) {
  let adultos = 0
  let corderos = 0
  let corderosContados = false

  for (const conteo of conteos) {
    adultos += conteo.adultos ?? 0
    if (conteo.corderos !== null) {
      corderos += conteo.corderos
      corderosContados = true
    }
  }

  return { adultos, corderos, total: adultos + corderos, corderosContados }
}

/*
 * Resumen de un día a partir de los conteos que valen (uno por lote):
 * los totales y, además,
 * - faltan y sobran: sumados por separado. Lo que falta en un lote no se
 *   compensa con lo que sobra en otro: puede haber animales cambiados de lote.
 * - contados y previstos: lotes contados y los que había que contar.
 * - incompleto: true si quedó algún lote por contar.
 */
export function resumenDelDia(vigentes) {
  let faltan = 0
  let sobran = 0

  for (const conteo of vigentes) {
    const diferencia = diferenciaDe(conteo)
    if (diferencia < 0) faltan -= diferencia
    else sobran += diferencia
  }

  const contados = vigentes.length
  // El mayor: si a media tarde se añadió un lote, cuenta el último número
  const previstos = Math.max(0, ...vigentes.map((c) => c.lotes_previstos))

  return {
    ...totalesDe(vigentes),
    faltan,
    sobran,
    contados,
    previstos,
    incompleto: contados < previstos,
  }
}

/*
 * Resultado de un día en texto: "Cuadra", "Faltan 2 · Sobran 2",
 * "Incompleto: 2 de 3 lotes"… Un día incompleto nunca dice "Cuadra".
 */
export function textoDelDia({
  faltan,
  sobran,
  contados,
  previstos,
  incompleto,
}) {
  const partes = []
  if (faltan > 0) partes.push(textoFaltan(faltan))
  if (sobran > 0) partes.push(textoSobran(sobran))
  if (incompleto) {
    partes.push(`Incompleto: ${contados} de ${previstos} lotes`)
  }

  return partes.length > 0 ? partes.join(' · ') : 'Cuadra'
}
