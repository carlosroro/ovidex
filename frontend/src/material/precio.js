import {
  calcularValor,
  DECIMALES_POR_EL_TOTAL,
  DECIMALES_POR_UNIDAD,
  formatearPrecio,
  formatearValor,
  leerImporte,
  precioDesdeApi,
  precioDesdeTotal,
  precioParaCampo,
  superaElMaximo,
  totalParaCampo,
} from '../utilidades/dinero.js'

/*
 * El precio en el formulario. Se puede escribir por unidad o por el total,
 * pero se guarda siempre por unidad. En pantalla es un objeto:
 *   { modo, escrito, exacto }
 * - modo: 'unidad' | 'total', lo que se ve ahora en el campo.
 * - escrito: { modo, texto }, lo último que ha escrito el usuario y en qué
 *   modo lo escribió, o null si no ha tocado el precio.
 * - exacto: el precio por unidad guardado (millonésimas de euro, o null), que
 *   vale mientras no se escriba otro.
 *
 * Manda siempre lo que se ESCRIBIÓ; cambiar de modo solo cambia cómo se ve:
 * - Si se escribió un total de 100 €, sigue siendo 100 € aunque después cambie
 *   la cantidad, y se recalcula el precio por unidad.
 * - Si se escribió por unidad, o no se ha tocado el precio de un material ya
 *   guardado, se mantiene el precio por unidad y se recalcula el total.
 */

/*
 * Precio de una ficha ("33.333333" o null). Con más de dos decimales se abre
 * "Por el total": es lo que se escribió, y se lee mejor que 33,333333.
 */
export function precioInicial(precioUnitario = null) {
  const conCentimos =
    !precioUnitario || /^\d+(\.\d{1,2}0*)?$/.test(precioUnitario)

  return {
    modo: conCentimos ? 'unidad' : 'total',
    escrito: null,
    exacto: precioDesdeApi(precioUnitario),
  }
}

/* Texto que se ve en el campo: lo escrito o, en el otro modo, convertido. */
export function textoDelPrecio(valor, cantidad) {
  const { modo, escrito } = valor
  if (escrito?.modo === modo) return escrito.texto

  const { precio } = leerPrecio(valor, cantidad)
  return modo === 'unidad'
    ? precioParaCampo(precio)
    : totalParaCampo(calcularValor(precio, cantidad))
}

/*
 * Lee el precio. Devuelve { precio, importe, error }:
 * - precio: por unidad, en millonésimas. Null si no hay, si no se entiende o
 *   si es un total y todavía falta la cantidad.
 * - importe: lo que hay escrito (el precio o el total), también en
 *   millonésimas, o null.
 * - error: mensaje para el campo, o null.
 */
export function leerPrecio({ escrito, exacto }, cantidad) {
  if (escrito === null) return { precio: exacto, importe: null, error: null }

  const { modo, texto } = escrito
  const { importe, error } = leerImporte(
    texto,
    modo === 'unidad' ? DECIMALES_POR_UNIDAD : DECIMALES_POR_EL_TOTAL,
  )
  const precio =
    modo === 'unidad' ? importe : precioDesdeTotal(importe, cantidad)

  if (superaElMaximo(precio)) {
    return { precio: null, importe, error: 'El precio es demasiado alto' }
  }

  return { precio, importe, error }
}

/*
 * Cambia de "Por unidad" a "Por el total", o al revés, sin cambiar el precio:
 * lo que se ve se convierte. Si no se puede convertir (no hay nada, no se
 * entiende o falta la cantidad), se deja el texto como está y pasa a ser del
 * otro modo.
 */
export function cambiarModo(valor, modo, cantidad) {
  const { escrito } = valor
  const aLaVista = escrito?.modo === valor.modo
  const sePuede = leerPrecio(valor, cantidad).precio !== null && cantidad

  return aLaVista && !sePuede
    ? { ...valor, modo, escrito: { ...escrito, modo } }
    : { ...valor, modo }
}

/*
 * Lo que resulta de lo escrito: { destacado, detalle }, o null si no hay nada
 * que mostrar. Lo destacado es lo que NO se ha escrito; el detalle repite lo
 * escrito tal como se ha entendido ("1.234" son 1.234,00 €).
 */
export function resultadoDelPrecio(valor, cantidad) {
  const { precio, importe, error } = leerPrecio(valor, cantidad)
  if (error) return null

  const total = calcularValor(precio, cantidad)

  if (total === null) {
    // Falta la cantidad (o no hay nada escrito): se muestra lo que se sabe
    if (precio !== null) {
      return {
        destacado: `${formatearPrecio(precio)} por unidad`,
        detalle: 'Escribe la cantidad para ver el valor total',
      }
    }
    return importe === null
      ? null
      : {
          destacado: `Total: ${formatearPrecio(importe)}`,
          detalle: 'Escribe la cantidad para ver el precio por unidad',
        }
  }

  const porUnidad = `${formatearPrecio(precio)} por unidad`
  return valor.modo === 'unidad'
    ? { destacado: `Valor total: ${formatearValor(total)}`, detalle: porUnidad }
    : { destacado: porUnidad, detalle: `Total: ${formatearValor(total)}` }
}
