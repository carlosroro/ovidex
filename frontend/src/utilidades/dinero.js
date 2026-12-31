/*
 * Importes en euros: leer lo que se escribe, calcular y mostrar. Es el ÚNICO
 * sitio donde se hacen cuentas con dinero.
 *
 * Los números normales de JavaScript guardan los decimales de forma
 * aproximada (0.1 + 0.2 da 0.30000000000000004). Aquí se usan enteros BigInt
 * (los que llevan una "n" detrás), que son exactos y no tienen tamaño máximo:
 * - millonésimas de euro para los importes que se escriben y para el precio
 *   por unidad: 33,333333 € → 33333333n
 * - céntimos para los valores ya redondeados: 100,00 € → 10000n
 *
 * Con la API, el precio por unidad viaja como texto: "33.333333".
 *
 * Se redondea solo al final, al más cercano y con la mitad hacia arriba. Por
 * qué 6 decimales bastan para que un total repartido entre las unidades
 * vuelva siempre exacto: decisión 2 del diseño del cambio "material".
 */

const DECIMALES = 6
const MILLONESIMAS_POR_EURO = 1_000_000n
const MILLONESIMAS_POR_CENTIMO = 10_000n

// El máximo que admite la API: 9.999.999,999999 € por unidad
const PRECIO_MAXIMO = 9_999_999_999_999n

export const DECIMALES_POR_UNIDAD = 6
export const DECIMALES_POR_EL_TOTAL = 2

// Espacio que no se parte: el € nunca queda solo en la línea siguiente
const ESPACIO_FIJO = '\u00a0'

/* --- Leer ---------------------------------------------------------------- */

// Miles bien agrupados: 1.234 y 12.345.678, pero no 0.125 ni 1.23.456
const MILES = '[1-9]\\d{0,2}(?:\\.\\d{3})+'

// Los decimales pueden faltar ("12,"), porque se lee mientras se escribe
const CON_COMA = new RegExp(`^(\\d+|${MILES}),(\\d*)$`)
const SIN_DECIMALES = new RegExp(`^(\\d+|${MILES})$`)
// Con una o dos cifras detrás, el punto es decimal: algunos teclados de móvil
// no ofrecen la coma
const PUNTO_DECIMAL = /^(\d+)\.(\d{0,2})$/

/*
 * Lee un importe escrito por el usuario. Devuelve { importe, error }:
 * - importe: millonésimas de euro, o null si está vacío o tiene un error.
 * - error: mensaje para mostrar en el campo, o null.
 *
 *   leerImporte('1.234,50', 2) → { importe: 1234500000n, error: null }
 *   leerImporte('12.50', 2)    → { importe: 12500000n, error: null }
 *   leerImporte('', 2)         → { importe: null, error: null }
 *
 * Un importe con más decimales de la cuenta no se redondea en silencio: da
 * error.
 */
export function leerImporte(texto, decimalesMaximos) {
  const escrito = texto.trim()
  if (escrito === '') return { importe: null, error: null }

  // Se admite pegar "12,50 €"
  const numero = escrito.replace(/\s*€$/, '')
  const partes =
    numero.match(CON_COMA) ??
    numero.match(SIN_DECIMALES) ??
    numero.match(PUNTO_DECIMAL)

  if (!partes) {
    return { importe: null, error: 'Escribe un importe como 1.234,50' }
  }

  const [, enteros, decimales = ''] = partes
  if (decimales.length > decimalesMaximos) {
    return {
      importe: null,
      error: `Como máximo, ${decimalesMaximos} decimales`,
    }
  }

  return { importe: unir(enteros.replaceAll('.', ''), decimales), error: null }
}

/* Cifras de los euros y de los decimales → millonésimas. */
function unir(enteros, decimales) {
  return BigInt(enteros + decimales.padEnd(DECIMALES, '0'))
}

/* --- Precio por unidad ---------------------------------------------------- */

/* "33.333333" (o null) de la API → 33333333n (o null). */
export function precioDesdeApi(precio) {
  if (precio === null) return null

  const [enteros, decimales = ''] = precio.split('.')

  return unir(enteros, decimales)
}

/* 308625000n → "308.625000", como lo pide la API. Null si no hay precio. */
export function precioParaApi(precio) {
  if (precio === null) return null

  const { euros, resto } = separar(precio)

  return `${euros}.${resto}`
}

/*
 * Precio por unidad al repartir un total entre las unidades. Null si falta el
 * total o la cantidad.
 *   100 € entre 3 → 33333333n (33,333333 €)
 */
export function precioDesdeTotal(total, cantidad) {
  if (total === null || !cantidad) return null

  return dividir(total, BigInt(cantidad))
}

/* ¿Es más de lo que admite la API? */
export function superaElMaximo(precio) {
  return precio !== null && precio > PRECIO_MAXIMO
}

/* --- Valor ---------------------------------------------------------------- */

/*
 * Valor total en céntimos: precio por unidad × cantidad, y DESPUÉS se
 * redondea. Null si no hay precio o cantidad: no saberlo no es valer 0.
 *   33,333333 € × 3 = 99,999999 € → 10000n (100,00 €)
 */
export function calcularValor(precio, cantidad) {
  if (precio === null || !cantidad) return null

  return dividir(precio * BigInt(cantidad), MILLONESIMAS_POR_CENTIMO)
}

/*
 * Suma valores en céntimos, ya redondeados: así el total coincide siempre con
 * la suma de lo que se ve en pantalla. Los null (sin precio) no suman; se
 * cuentan aparte para poder avisar.
 *   sumarValores([10000n, null, 5050n]) → { total: 15050n, sinPrecio: 1 }
 */
export function sumarValores(valores) {
  const conPrecio = valores.filter((valor) => valor !== null)

  return {
    total: conPrecio.reduce((suma, valor) => suma + valor, 0n),
    sinPrecio: valores.length - conPrecio.length,
  }
}

/*
 * División redondeada al entero más cercano, con la mitad hacia arriba. (La
 * división de BigInt descarta los decimales.)
 */
function dividir(dividendo, divisor) {
  return (dividendo * 2n + divisor) / (divisor * 2n)
}

/* --- Mostrar -------------------------------------------------------------- */

/* Valor en céntimos → "1.234,50 €". */
export function formatearValor(centimos) {
  return `${escribir(centimos * MILLONESIMAS_POR_CENTIMO)}${ESPACIO_FIJO}€`
}

/*
 * Precio por unidad → "12,50 €", o "≈ 33,33 €" si tiene más de dos decimales:
 * el "≈" avisa de que, multiplicando lo que se ve, no sale el valor exacto.
 */
export function formatearPrecio(precio) {
  const centimos = dividir(precio, MILLONESIMAS_POR_CENTIMO)
  const exacto = centimos * MILLONESIMAS_POR_CENTIMO === precio

  return `${exacto ? '' : `≈${ESPACIO_FIJO}`}${formatearValor(centimos)}`
}

/*
 * Precio por unidad → texto para el campo "Por unidad", con todos sus
 * decimales y sin €. Leerlo con leerImporte() devuelve el mismo importe.
 *   12500000n → "12,50"      33333333n → "33,333333"
 */
export function precioParaCampo(precio) {
  return precio === null ? '' : escribir(precio)
}

/* Valor en céntimos → texto para el campo "Por el total": "1.234,50". */
export function totalParaCampo(centimos) {
  return centimos === null ? '' : escribir(centimos * MILLONESIMAS_POR_CENTIMO)
}

/*
 * Millonésimas → "1.234,50": coma, punto de millares y dos decimales, o más
 * si hacen falta. No se usa Intl porque, en español, escribe los números de
 * cuatro cifras sin punto ("1234,50").
 */
function escribir(importe) {
  const { euros, resto } = separar(importe)
  const conMiles = euros.replace(/\B(?=(\d{3})+$)/g, '.')
  const decimales = resto.replace(/0+$/, '').padEnd(2, '0')

  return `${conMiles},${decimales}`
}

/* Millonésimas → cifras de los euros y las seis de los decimales. */
function separar(importe) {
  return {
    euros: String(importe / MILLONESIMAS_POR_EURO),
    resto: String(importe % MILLONESIMAS_POR_EURO).padStart(DECIMALES, '0'),
  }
}
