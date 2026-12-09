import { crearLibro, TIPO_XLSX } from '../carga/plantillaXlsx.js'

/*
 * Archivos de hoja de cálculo para las pruebas, fabricados en memoria con
 * datos inventados (crotales ES 0000 0000 000N). No se guarda ningún archivo
 * en el disco ni en el repositorio.
 */

/* Crotal de prueba: 7 → "ES 0000 0000 0007". */
export const crotal = (numero) =>
  `ES 0000 0000 ${String(numero).padStart(4, '0')}`

/*
 * Archivo .xlsx con una hoja (la primera es la que se lee). filas: lista de
 * filas, cada una una lista de valores: texto, número, verdadero/falso o
 * Date (se guarda como fecha de Excel). La primera fila son los títulos.
 * - otrasHojas: hojas que van detrás, para comprobar que no se leen.
 */
export function archivoXlsx(
  filas,
  { nombre = 'prueba.xlsx', otrasHojas = [] } = {},
) {
  const bytes = crearLibro([{ nombre: 'Animales', filas }, ...otrasHojas])
  return new File([bytes], nombre, { type: TIPO_XLSX })
}

/*
 * Archivo .csv a partir de su texto. Por defecto en UTF-8; con bom, con la
 * marca que pone Excel al guardar "CSV UTF-8". bytes: el contenido exacto
 * (para probar otras codificaciones).
 */
export function archivoCsv(
  texto,
  { nombre = 'prueba.csv', bom = false, bytes } = {},
) {
  const contenido = bytes ?? new TextEncoder().encode(texto)
  const partes = bom
    ? [new Uint8Array([0xef, 0xbb, 0xbf]), contenido]
    : [contenido]
  return new File(partes, nombre, { type: 'text/csv' })
}
