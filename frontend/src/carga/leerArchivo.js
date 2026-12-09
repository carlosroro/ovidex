import Papa from 'papaparse'
import { readSheet } from 'read-excel-file/universal'
import { nuevoUuid } from '../utilidades/uuid.js'
import {
  MAX_BYTES,
  MAX_FILAS,
  OBLIGATORIAS,
  reconocerColumna,
} from './columnas.js'

/*
 * Lectura de la hoja de cálculo en el navegador. El archivo no se sube: de
 * aquí sale solo una lista de filas con el texto de sus celdas, que se envía
 * a la API para validarla e importarla.
 *
 * leerArchivo(archivo) devuelve:
 * - { error }: un problema del archivo entero (formato, tamaño, codificación,
 *   columnas, número de filas), con el mensaje que se muestra.
 * - { filas, desconocidas }: las filas con datos, cada una
 *   { fila, id, baja_id, celdas: { "Título": "texto" } }, y los títulos de
 *   las columnas que no se usan.
 */

/*
 * Número tal como está escrito en el .xlsx ("100000000001", "12.5",
 * "1E+21"). read-excel-file lo da así con la opción parseNumber, en vez de
 * convertirlo en un número de JavaScript, que pierde dígitos a partir de
 * unos 16.
 */
class NumeroExcel {
  constructor(texto) {
    this.texto = texto
  }
}

const MS_POR_DIA = 24 * 60 * 60 * 1000
const ORIGEN_EXCEL = Date.UTC(1899, 11, 30)

const dosCifras = (n) => String(n).padStart(2, '0')

/* "AAAA-MM-DD" de una fecha, con el día en UTC (ver celdaATexto). */
function fechaUtc(fecha) {
  if (Number.isNaN(fecha.getTime())) return ''
  return `${fecha.getUTCFullYear()}-${dosCifras(fecha.getUTCMonth() + 1)}-${dosCifras(fecha.getUTCDate())}`
}

/*
 * Número escrito en notación científica ("1.5E+3") en notación normal
 * ("1500"), moviendo la coma en el texto: sin pasar por un número de
 * JavaScript, para no perder dígitos.
 */
function sinNotacionCientifica(texto) {
  const partes = /^(-?)(\d+)(?:\.(\d+))?[eE]([+-]?\d+)$/.exec(texto)
  if (!partes) return texto

  const [, signo, entera, decimales = '', exponente] = partes
  const cifras = entera + decimales
  const coma = entera.length + Number(exponente)

  let resultado
  if (coma <= 0) resultado = `0.${'0'.repeat(-coma)}${cifras}`
  else if (coma >= cifras.length)
    resultado = cifras + '0'.repeat(coma - cifras.length)
  else resultado = `${cifras.slice(0, coma)}.${cifras.slice(coma)}`

  // Sin ceros sobrantes: a la izquierda en la parte entera, a la derecha
  // en los decimales
  resultado = resultado.replace(/^0+(?=\d)/, '')
  if (resultado.includes('.')) resultado = resultado.replace(/\.?0+$/, '')
  return signo + resultado
}

/*
 * Texto de un número, sin decimales si es entero ("12", no "12.0") y nunca
 * en notación científica.
 */
function numeroATexto(numero) {
  if (numero instanceof NumeroExcel) {
    const texto = sinNotacionCientifica(numero.texto.trim())
    // "12.0" → "12"
    return texto.replace(/^(-?\d+)\.0+$/, '$1')
  }
  // Un entero con BigInt: String(1e21) daría "1e+21"
  if (Number.isInteger(numero)) return BigInt(numero).toString()
  return sinNotacionCientifica(String(numero))
}

/*
 * Texto que se envía de una celda, según lo que contenga:
 * - texto: sin espacios al principio ni al final;
 * - fecha de Excel: "AAAA-MM-DD". Se leen el año, el mes y el día en UTC:
 *   la librería da la fecha a las 00:00 UTC, y con los métodos locales, en
 *   una zona horaria con desfase, podría salir el día anterior;
 * - número: entero sin decimales y nunca en notación científica, para no
 *   perder dígitos (un crotal escrito como número);
 * - en las columnas de fecha, un entero de 5 cifras es un número de serie de
 *   Excel (días desde el 30/12/1899): la fecha que representa. Uno de 4
 *   cifras es un año y se deja como está;
 * - verdadero/falso: "Sí" o "No";
 * - vacía: "".
 * - esFecha: si la celda es de una columna de fecha.
 */
export function celdaATexto(valor, esFecha = false) {
  if (valor === null || valor === undefined) return ''
  if (typeof valor === 'string') return valor.trim()
  if (typeof valor === 'boolean') return valor ? 'Sí' : 'No'
  if (valor instanceof Date) return fechaUtc(valor)

  if (typeof valor === 'number' || valor instanceof NumeroExcel) {
    const texto = numeroATexto(valor)
    if (esFecha && /^\d{5}$/.test(texto)) {
      return fechaUtc(new Date(ORIGEN_EXCEL + Number(texto) * MS_POR_DIA))
    }
    return texto
  }

  return String(valor).trim()
}

/* 2345 → "2.345" (con el punto también en los números de 4 cifras). */
const conMiles = (n) => String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '.')

/* Lista de títulos para un mensaje: "Crotal", "Crotal y Sexo". */
const enumerar = (titulos) =>
  titulos.length === 1
    ? titulos[0]
    : `${titulos.slice(0, -1).join(', ')} y ${titulos.at(-1)}`

/* Filas (listas de valores) de la primera hoja de un .xlsx. */
async function filasDeXlsx(archivo) {
  try {
    return await readSheet(await archivo.arrayBuffer(), {
      parseNumber: (texto) => new NumeroExcel(texto),
    })
  } catch {
    throw new ErrorArchivo(
      'No se puede leer el archivo. Comprueba que es un .xlsx guardado con Excel o con otra hoja de cálculo.',
    )
  }
}

/*
 * Filas de un .csv en UTF-8 (con o sin BOM), separado por punto y coma (lo
 * normal en Excel en español) o por comas.
 */
async function filasDeCsv(archivo) {
  let texto
  try {
    // fatal: si no es UTF-8 válido, error en vez de sustituir los
    // caracteres. El BOM, si lo hay, lo quita el propio TextDecoder.
    texto = new TextDecoder('utf-8', { fatal: true }).decode(
      await archivo.arrayBuffer(),
    )
  } catch {
    throw new ErrorArchivo(
      'El archivo no está en UTF-8. Guarda el archivo como CSV UTF-8 (en LibreOffice: Guardar como → "Texto CSV", y en el juego de caracteres elige "Unicode (UTF-8)"; en Excel: Guardar como → "CSV UTF-8 (delimitado por comas)") o usa la plantilla .xlsx.',
    )
  }

  const { data } = Papa.parse(texto, {
    delimiter: separadorCsv(texto),
    skipEmptyLines: false,
  })
  return data
}

/*
 * Separador de un CSV: el que más aparece en la primera línea, la de los
 * títulos (que no llevan ni punto y coma ni comas). La detección automática
 * de papaparse no sirve: con pocas filas o con líneas vacías elige la coma
 * aunque el archivo vaya separado por punto y coma.
 */
function separadorCsv(texto) {
  const primeraLinea = texto.split(/\r?\n/, 1)[0]
  const cuenta = (caracter) => primeraLinea.split(caracter).length - 1
  return cuenta(',') > cuenta(';') ? ',' : ';'
}

class ErrorArchivo extends Error {}

export async function leerArchivo(archivo) {
  try {
    return await leer(archivo)
  } catch (error) {
    if (error instanceof ErrorArchivo) return { error: error.message }
    throw error
  }
}

async function leer(archivo) {
  const nombre = archivo.name.toLowerCase()
  const esXlsx = nombre.endsWith('.xlsx')
  if (!esXlsx && !nombre.endsWith('.csv')) {
    throw new ErrorArchivo(
      'Solo se admiten archivos .xlsx (Excel) y .csv. Si tienes un .xls antiguo, ábrelo con Excel y guárdalo como .xlsx.',
    )
  }
  if (archivo.size > MAX_BYTES) {
    throw new ErrorArchivo(
      'El archivo ocupa más de 5 MB. Divídelo en varios archivos más pequeños.',
    )
  }

  const filas = esXlsx ? await filasDeXlsx(archivo) : await filasDeCsv(archivo)
  const [titulos = [], ...datos] = filas

  // Columnas: posición en el archivo → columna conocida. Las desconocidas
  // se apuntan para avisar; una conocida repetida es un error, porque no se
  // sabría cuál usar.
  const columnas = []
  const desconocidas = []
  const vistas = new Set()
  titulos.forEach((valor, posicion) => {
    const titulo = celdaATexto(valor)
    if (!titulo) return
    const columna = reconocerColumna(titulo)
    if (!columna) {
      desconocidas.push(titulo)
      return
    }
    if (vistas.has(columna.titulo)) {
      throw new ErrorArchivo(
        `La columna ${columna.titulo} está repetida. Deja solo una.`,
      )
    }
    vistas.add(columna.titulo)
    columnas.push({ posicion, columna })
  })

  const faltan = OBLIGATORIAS.filter((titulo) => !vistas.has(titulo))
  if (faltan.length > 0) {
    throw new ErrorArchivo(
      `${faltan.length === 1 ? 'Falta la columna' : 'Faltan las columnas'} ${enumerar(faltan)}. La primera fila del archivo tiene que tener los títulos de las columnas, como en la plantilla.`,
    )
  }

  // Filas con algún dato en las columnas conocidas. El número de fila es el
  // del archivo: los títulos son la fila 1.
  const leidas = []
  datos.forEach((valores, i) => {
    const celdas = {}
    for (const { posicion, columna } of columnas) {
      const texto = celdaATexto(valores[posicion], columna.tipo === 'fecha')
      if (texto !== '') celdas[columna.titulo] = texto
    }
    if (Object.keys(celdas).length > 0) {
      leidas.push({ fila: i + 2, celdas })
    }
  })

  if (leidas.length === 0) {
    throw new ErrorArchivo('El archivo no tiene ninguna fila con datos.')
  }
  if (leidas.length > MAX_FILAS) {
    throw new ErrorArchivo(
      `El archivo tiene ${conMiles(leidas.length)} filas con datos y el máximo por carga es ${MAX_FILAS}. Divídelo en varios archivos: las filas que ya estén en el censo se omiten, así que puedes cargarlos uno detrás de otro.`,
    )
  }

  // Un UUID para el animal y otro para su baja (si es un alta histórica).
  // Se generan una sola vez por lectura: confirmar dos veces envía los
  // mismos y no repite animales
  return {
    filas: leidas.map(({ fila, celdas }) => ({
      fila,
      id: nuevoUuid(),
      baja_id: nuevoUuid(),
      celdas,
    })),
    desconocidas,
  }
}
