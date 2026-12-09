import { strToU8, zipSync } from 'fflate'
import { COLUMNAS, MAX_FILAS } from './columnas.js'

/*
 * Generación de archivos .xlsx en el navegador, sin librerías de Excel.
 *
 * Un .xlsx es un ZIP con unos pocos archivos XML dentro: la lista de hojas
 * (workbook.xml), una por hoja (worksheets/sheetN.xml), los estilos
 * (styles.xml) y los índices que los relacionan. Aquí se escriben esos XML
 * y fflate los comprime.
 *
 * - crearLibro(): un libro cualquiera. Lo usa la plantilla y también las
 *   pruebas, para fabricar archivos con datos inventados.
 * - generarPlantilla(): la plantilla de la carga del censo.
 */

export const NOMBRE_PLANTILLA = 'plantilla-carga-ovidex.xlsx'

export const TIPO_XLSX =
  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'

const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'
const NS_R =
  'http://schemas.openxmlformats.org/officeDocument/2006/relationships'
const NS_REL = 'http://schemas.openxmlformats.org/package/2006/relationships'
const CABECERA = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n'

// Estilos (posición en cellXfs de styles.xml)
const ESTILO = { normal: 0, negrita: 1, texto: 2, fecha: 3, ajustado: 4 }

const MS_POR_DIA = 24 * 60 * 60 * 1000
// Día 0 de las fechas de Excel (con su famoso 29/02/1900 que no existió,
// las fechas desde marzo de 1900 cuentan desde el 30/12/1899)
const ORIGEN_EXCEL = Date.UTC(1899, 11, 30)

/*
 * ¿Admite XML este carácter? No admite los de control (códigos por debajo
 * del espacio), salvo el tabulador y los saltos de línea.
 */
function admitidoEnXml(caracter) {
  const codigo = caracter.codePointAt(0)
  return codigo >= 0x20 || codigo === 0x09 || codigo === 0x0a || codigo === 0x0d
}

/* Texto seguro dentro de XML (sin los caracteres que no admite). */
function xml(texto) {
  return Array.from(String(texto))
    .filter(admitidoEnXml)
    .join('')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
}

/* Letra de una columna a partir de su posición (0 → A, 25 → Z, 26 → AA). */
export function letraColumna(posicion) {
  let letra = ''
  for (let n = posicion + 1; n > 0; n = Math.floor((n - 1) / 26)) {
    letra = String.fromCharCode(65 + ((n - 1) % 26)) + letra
  }
  return letra
}

/*
 * Una celda. El tipo sale del valor: texto, número, verdadero/falso o fecha
 * (que Excel guarda como número de días, con formato de fecha). Las vacías no
 * se escriben.
 */
function celda(referencia, valor, estilo) {
  if (valor === null || valor === undefined || valor === '') return ''
  const s = estilo ? ` s="${estilo}"` : ''

  if (valor instanceof Date) {
    const dias = (valor.getTime() - ORIGEN_EXCEL) / MS_POR_DIA
    return `<c r="${referencia}" s="${ESTILO.fecha}"><v>${dias}</v></c>`
  }
  // bigint: para las pruebas, un número con más cifras de las que guarda un
  // número de JavaScript
  if (typeof valor === 'number' || typeof valor === 'bigint') {
    return `<c r="${referencia}"${s}><v>${valor}</v></c>`
  }
  if (typeof valor === 'boolean') {
    return `<c r="${referencia}"${s} t="b"><v>${valor ? 1 : 0}</v></c>`
  }
  return `<c r="${referencia}"${s} t="inlineStr"><is><t xml:space="preserve">${xml(valor)}</t></is></c>`
}

/*
 * XML de una hoja.
 * - filas: lista de filas, cada una una lista de valores.
 * - columnas: [{ ancho, texto }] por posición; texto: formato de texto en
 *   toda la columna (también en las celdas que se escriban después en Excel).
 * - titulos: la primera fila en negrita e inmovilizada.
 * - negritas: números de fila (desde 1) en negrita.
 * - desplegables: [{ columna, lista }]: lista de valores (nombre definido) en
 *   esa columna, desde la fila 2 hasta la última admitida.
 */
function xmlHoja(hoja, seleccionada) {
  const columnas = hoja.columnas ?? []
  const negritas = new Set(hoja.negritas ?? (hoja.titulos ? [1] : []))

  const vista = hoja.titulos
    ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/>'
    : ''
  const anchos = columnas
    .map((columna, i) =>
      columna
        ? `<col min="${i + 1}" max="${i + 1}" width="${columna.ancho ?? 14}" customWidth="1"${
            columna.texto
              ? ` style="${ESTILO.texto}"`
              : columna.ajustado
                ? ` style="${ESTILO.ajustado}"`
                : ''
          }/>`
        : '',
    )
    .join('')

  const filas = hoja.filas
    .map((valores, i) => {
      const numero = i + 1
      const celdas = valores
        .map((valor, c) => {
          const estilo = negritas.has(numero)
            ? ESTILO.negrita
            : columnas[c]?.texto
              ? ESTILO.texto
              : columnas[c]?.ajustado
                ? ESTILO.ajustado
                : 0
          return celda(`${letraColumna(c)}${numero}`, valor, estilo)
        })
        .join('')
      return `<row r="${numero}">${celdas}</row>`
    })
    .join('')

  const desplegables = (hoja.desplegables ?? []).map(({ columna, lista }) => {
    const letra = letraColumna(columna)
    return `<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Valor no admitido" error="Elige un valor de la lista." sqref="${letra}2:${letra}${MAX_FILAS + 1}"><formula1>${lista}</formula1></dataValidation>`
  })

  return (
    CABECERA +
    `<worksheet xmlns="${NS}" xmlns:r="${NS_R}">` +
    `<sheetViews><sheetView workbookViewId="0"${seleccionada ? ' tabSelected="1"' : ''}>${vista}</sheetView></sheetViews>` +
    '<sheetFormatPr defaultRowHeight="15"/>' +
    (anchos ? `<cols>${anchos}</cols>` : '') +
    `<sheetData>${filas}</sheetData>` +
    (desplegables.length > 0
      ? `<dataValidations count="${desplegables.length}">${desplegables.join('')}</dataValidations>`
      : '') +
    '<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>' +
    '</worksheet>'
  )
}

const ESTILOS =
  CABECERA +
  `<styleSheet xmlns="${NS}">` +
  '<fonts count="2">' +
  '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>' +
  '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>' +
  '</fonts>' +
  '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' +
  '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' +
  '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
  '<cellXfs count="5">' +
  // 0 normal · 1 negrita · 2 texto (formato "@", id 49) · 3 fecha (id 14) ·
  // 4 texto ajustado a la celda
  '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
  '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' +
  '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
  '<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
  '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>' +
  '</cellXfs>' +
  '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' +
  '</styleSheet>'

/*
 * Libro .xlsx (Uint8Array) con las hojas indicadas, en ese orden (ver
 * xmlHoja). Además:
 * - hoja.oculta: la hoja no se ve en Excel.
 * - listas: [{ nombre, referencia }]: nombres definidos para los
 *   desplegables ("Lista_1" → "Listas!$A$1:$A$3").
 */
export function crearLibro(hojas, { listas = [] } = {}) {
  const archivos = {
    '[Content_Types].xml':
      CABECERA +
      '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
      '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
      '<Default Extension="xml" ContentType="application/xml"/>' +
      '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' +
      hojas
        .map(
          (_, i) =>
            `<Override PartName="/xl/worksheets/sheet${i + 1}.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>`,
        )
        .join('') +
      '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' +
      '</Types>',
    '_rels/.rels':
      CABECERA +
      `<Relationships xmlns="${NS_REL}">` +
      `<Relationship Id="rId1" Type="${NS_R}/officeDocument" Target="xl/workbook.xml"/>` +
      '</Relationships>',
    'xl/workbook.xml':
      CABECERA +
      `<workbook xmlns="${NS}" xmlns:r="${NS_R}">` +
      '<bookViews><workbookView activeTab="0"/></bookViews>' +
      '<sheets>' +
      hojas
        .map(
          (hoja, i) =>
            `<sheet name="${xml(hoja.nombre)}" sheetId="${i + 1}"${hoja.oculta ? ' state="hidden"' : ''} r:id="rId${i + 1}"/>`,
        )
        .join('') +
      '</sheets>' +
      (listas.length > 0
        ? `<definedNames>${listas
            .map(
              ({ nombre, referencia }) =>
                `<definedName name="${nombre}">${xml(referencia)}</definedName>`,
            )
            .join('')}</definedNames>`
        : '') +
      '</workbook>',
    'xl/_rels/workbook.xml.rels':
      CABECERA +
      `<Relationships xmlns="${NS_REL}">` +
      hojas
        .map(
          (_, i) =>
            `<Relationship Id="rId${i + 1}" Type="${NS_R}/worksheet" Target="worksheets/sheet${i + 1}.xml"/>`,
        )
        .join('') +
      `<Relationship Id="rId${hojas.length + 1}" Type="${NS_R}/styles" Target="styles.xml"/>` +
      '</Relationships>',
    'xl/styles.xml': ESTILOS,
  }

  hojas.forEach((hoja, i) => {
    archivos[`xl/worksheets/sheet${i + 1}.xml`] = xmlHoja(hoja, i === 0)
  })

  return zipSync(
    Object.fromEntries(
      Object.entries(archivos).map(([ruta, contenido]) => [
        ruta,
        strToU8(contenido),
      ]),
    ),
  )
}

/* Ejemplo de la hoja "Ayuda", con datos inventados. */
const EJEMPLO = {
  Crotal: 'ES 0000 0000 0001',
  'Identificador electrónico': 'Bolo',
  'Nombre o número': 'Ejemplo 1',
  Sexo: 'Hembra',
  Raza: 'Raza de ejemplo',
  'Fecha de nacimiento': '03/2021',
  Origen: 'Comprada',
  'Fecha de compra': '2022',
  Procedencia: 'Procedencia de ejemplo',
  Notas: 'Fila de ejemplo: no se carga',
}

const FORMATOS_FECHA = '14/03/2021 (exacta) · 03/2021 (mes y año) · 2021 (año)'

/*
 * Plantilla de la carga del censo (Uint8Array):
 * - "Animales": solo los títulos, en negrita e inmovilizados; columnas de
 *   códigos, nombres y fechas en formato de texto, y desplegables en las de
 *   valores fijos (hasta la fila del límite).
 * - "Ayuda": qué poner en cada columna y una fila de ejemplo inventada (no
 *   se carga: la app solo lee la primera hoja).
 * - "Listas" (oculta): los valores de los desplegables. Van en una hoja
 *   porque una lista escrita dentro del desplegable no puede pasar de 255
 *   caracteres, y los nombres de los lotes podrían superarlos.
 * - lotes: los lotes de la app ({ nombre, estado }); se ofrecen solo los
 *   activos, ordenados por nombre.
 */
export function generarPlantilla(lotes = []) {
  const nombresLotes = lotes
    .filter((lote) => lote.estado === 'activo')
    .map((lote) => lote.nombre)
    .sort((a, b) => a.localeCompare(b, 'es'))

  // Columnas con desplegable y sus valores (sin listas vacías: sin lotes
  // activos, el Lote no tiene desplegable)
  const conLista = COLUMNAS.map((columna, posicion) => ({
    posicion,
    valores: columna.titulo === 'Lote' ? nombresLotes : (columna.valores ?? []),
  })).filter(
    ({ posicion, valores }) =>
      COLUMNAS[posicion].tipo === 'lista' && valores.length > 0,
  )

  const listas = conLista.map(({ valores }, i) => {
    const letra = letraColumna(i)
    return {
      nombre: `Lista_${i + 1}`,
      referencia: `Listas!$${letra}$1:$${letra}$${valores.length}`,
    }
  })

  const filasListas = Array.from(
    { length: Math.max(...conLista.map(({ valores }) => valores.length)) },
    (_, fila) => conLista.map(({ valores }) => valores[fila] ?? null),
  )

  const animales = {
    nombre: 'Animales',
    titulos: true,
    filas: [COLUMNAS.map((columna) => columna.titulo)],
    columnas: COLUMNAS.map((columna) => ({
      ancho: Math.max(12, columna.titulo.length + 4),
      texto: columna.formatoTexto,
    })),
    desplegables: conLista.map(({ posicion }, i) => ({
      columna: posicion,
      lista: listas[i].nombre,
    })),
  }

  const textoValores = (columna) =>
    columna.tipo === 'fecha'
      ? FORMATOS_FECHA
      : columna.titulo === 'Lote'
        ? 'Los lotes activos de la app'
        : (columna.valores ?? []).join(' · ')

  // Hoja "Ayuda": se va construyendo y se apuntan las filas en negrita
  const filasAyuda = []
  const negritas = []
  const titulo = (texto) => {
    filasAyuda.push(Array.isArray(texto) ? texto : [texto])
    negritas.push(filasAyuda.length)
  }
  const nota = (texto) => filasAyuda.push(['', texto])

  titulo('Cómo rellenar la hoja "Animales"')
  filasAyuda.push([])
  titulo(['Columna', 'Qué poner', 'Valores admitidos'])
  for (const columna of COLUMNAS) {
    filasAyuda.push([columna.titulo, columna.ayuda, textoValores(columna)])
  }
  filasAyuda.push([])
  titulo('Para tener en cuenta')
  nota(
    `Una fila por animal. Las filas vacías no cuentan. Como mucho, ${MAX_FILAS} filas con datos por archivo.`,
  )
  nota(
    'Fechas aproximadas: si solo sabes el mes, escribe mm/aaaa (03/2021); si solo sabes el año, aaaa (2021). Una celda con formato de fecha de Excel o LibreOffice se toma como fecha exacta.',
  )
  nota(
    'Si una fila tiene algún dato de baja (motivo, fecha, causa o detalle), el animal ya no está en el rebaño y se registra con su baja.',
  )
  nota(
    'Las filas cuyo crotal ya está en el censo se omiten: puedes volver a cargar el mismo archivo sin repetir animales.',
  )
  filasAyuda.push([])
  // El ejemplo va en vertical (una columna por fila), para que se lean bien
  // los títulos y los valores sin ensanchar la hoja
  titulo('Ejemplo de un animal (inventado: solo se lee la hoja "Animales")')
  titulo(['Columna', 'Valor de ejemplo'])
  for (const columna of COLUMNAS) {
    filasAyuda.push([columna.titulo, EJEMPLO[columna.titulo] ?? ''])
  }

  const ayuda = {
    nombre: 'Ayuda',
    columnas: [
      { ancho: 28 },
      { ancho: 60, ajustado: true },
      { ancho: 45, ajustado: true },
    ],
    negritas,
    filas: filasAyuda,
  }

  const hojaListas = { nombre: 'Listas', oculta: true, filas: filasListas }

  return crearLibro([animales, ayuda, hojaListas], { listas })
}
