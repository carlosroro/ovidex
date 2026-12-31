/*
 * Comparar y ordenar textos como en castellano.
 */

/*
 * Orden por nombre: sin distinguir mayúsculas ni tildes ("sensitivity: base")
 * y con los números en su orden natural ("Lote 2" antes que "Lote 10").
 */
const paraOrdenar = new Intl.Collator('es', {
  sensitivity: 'base',
  numeric: true,
})

export const compararTextos = (a, b) => paraOrdenar.compare(a, b)
export const porNombre = (a, b) => compararTextos(a.nombre, b.nombre)

// Sin "numeric": para ordenar, "Nave 1" y "Nave 01" valen lo mismo, pero no
// son el mismo nombre
const paraIgualar = new Intl.Collator('es', { sensitivity: 'base' })

/*
 * ¿Es el mismo texto, salvo mayúsculas, tildes y espacios de más? La ñ sí
 * cuenta: "Peña" y "Pena" son distintos.
 */
export function mismoTexto(a, b) {
  return paraIgualar.compare(sinEspacios(a), sinEspacios(b)) === 0
}

/* "  Nave   1 " → "Nave 1". Igual que lo guarda el backend. */
export function sinEspacios(texto) {
  return texto.replace(/\s+/g, ' ').trim()
}

/*
 * Minúsculas y sin tildes, para BUSCAR: "Lucía" → "lucia". normalize('NFD')
 * separa cada letra de su tilde y la expresión borra las tildes sueltas.
 * También convierte la ñ en n, que al buscar viene bien.
 */
export function sinTildes(texto) {
  return (texto ?? '')
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
}
