/* Textos del conteo que se usan en varios sitios. */

export const textoAdultos = (n) => `${n} ${n === 1 ? 'adulto' : 'adultos'}`
export const textoCorderos = (n) => `${n} ${n === 1 ? 'cordero' : 'corderos'}`
export const textoLotes = (n) => `${n} ${n === 1 ? 'lote' : 'lotes'}`

/* "10 adultos" o "8 adultos y 5 corderos" (si se contaron). */
export function textoContado({ adultos, corderos }) {
  return corderos === null
    ? textoAdultos(adultos)
    : `${textoAdultos(adultos)} y ${textoCorderos(corderos)}`
}
