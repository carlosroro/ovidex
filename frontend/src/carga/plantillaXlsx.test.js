import { strFromU8, unzipSync } from 'fflate'
import { readSheet } from 'read-excel-file/universal'
import { describe, expect, it } from 'vitest'
import { COLUMNAS } from './columnas.js'
import { leerArchivo } from './leerArchivo.js'
import {
  generarPlantilla,
  letraColumna,
  NOMBRE_PLANTILLA,
  TIPO_XLSX,
} from './plantillaXlsx.js'

const LOTES = [
  { id: 'l1', nombre: 'Lote de prueba B', estado: 'activo' },
  { id: 'l2', nombre: 'Lote de prueba archivado', estado: 'archivado' },
  { id: 'l3', nombre: 'Lote de prueba A', estado: 'activo' },
]

// Los XML de dentro de la plantilla, por su ruta
function contenido(bytes) {
  return Object.fromEntries(
    Object.entries(unzipSync(bytes)).map(([ruta, datos]) => [
      ruta,
      strFromU8(datos),
    ]),
  )
}

// Columna de la hoja "Animales" (letra) a partir de su título
const letraDe = (titulo) =>
  letraColumna(COLUMNAS.findIndex((columna) => columna.titulo === titulo))

// Valores que ofrece el desplegable de una columna: busca su lista en el
// libro y la lee de la hoja "Listas"
async function desplegable(bytes, titulo) {
  const xml = contenido(bytes)
  const letra = letraDe(titulo)
  const validacion = new RegExp(
    `sqref="${letra}2:${letra}2001"><formula1>([^<]+)</formula1>`,
  ).exec(xml['xl/worksheets/sheet1.xml'])
  if (!validacion) return null

  const referencia = new RegExp(
    `<definedName name="${validacion[1]}">Listas!\\$([A-Z]+)\\$1:\\$[A-Z]+\\$(\\d+)</definedName>`,
  ).exec(xml['xl/workbook.xml'])
  const [, columnaLista, ultima] = referencia

  const listas = await readSheet(bytes, 'Listas')
  const posicion = columnaLista.charCodeAt(0) - 65
  return listas.slice(0, Number(ultima)).map((fila) => fila[posicion])
}

describe('Plantilla', () => {
  it('nombre y tipo del archivo', () => {
    expect(NOMBRE_PLANTILLA).toBe('plantilla-carga-ovidex.xlsx')
    expect(TIPO_XLSX).toBe(
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    )
  })

  it('hojas: "Animales" primero, "Ayuda" y "Listas" oculta', () => {
    const libro = contenido(generarPlantilla(LOTES))['xl/workbook.xml']

    expect(
      [...libro.matchAll(/<sheet name="([^"]+)"[^>]*\/>/g)].map(
        ([etiqueta, nombre]) =>
          etiqueta.includes('state="hidden"') ? `${nombre} (oculta)` : nombre,
      ),
    ).toEqual(['Animales', 'Ayuda', 'Listas (oculta)'])
  })

  it('la hoja "Animales" tiene solo los títulos, en negrita e inmovilizados', async () => {
    const bytes = generarPlantilla(LOTES)
    const hoja = contenido(bytes)['xl/worksheets/sheet1.xml']

    expect(await readSheet(bytes)).toEqual([
      COLUMNAS.map((columna) => columna.titulo),
    ])
    expect(hoja).toContain('state="frozen"')
    expect(hoja.match(/<c r="[A-Z]+1" s="1"/g)).toHaveLength(COLUMNAS.length)
  })

  it('formato de texto en Crotal, Madre, Padre, Nombre o número y las fechas', () => {
    const hoja = contenido(generarPlantilla(LOTES))['xl/worksheets/sheet1.xml']
    // Columnas con el estilo de texto (2, formato "@")
    const deTexto = [
      ...hoja.matchAll(/<col min="(\d+)" max="\d+" [^>]*style="2"\/>/g),
    ].map(([, n]) => COLUMNAS[Number(n) - 1].titulo)

    expect(deTexto).toEqual([
      'Crotal',
      'Nombre o número',
      'Fecha de nacimiento',
      'Fecha de compra',
      'Madre',
      'Padre',
      'Fecha de baja',
    ])
    expect(contenido(generarPlantilla(LOTES))['xl/styles.xml']).toContain(
      '<xf numFmtId="49"',
    )
  })

  it('desplegables con los valores admitidos', async () => {
    const bytes = generarPlantilla(LOTES)

    expect(await desplegable(bytes, 'Sexo')).toEqual(['Hembra', 'Macho'])
    expect(await desplegable(bytes, 'Identificador electrónico')).toEqual([
      'Bolo',
      'Crotal electrónico',
      'Ninguno',
    ])
    expect(await desplegable(bytes, 'Reproductor')).toEqual(['Sí', 'No'])
    expect(await desplegable(bytes, 'Origen')).toEqual(['Nacida', 'Comprada'])
    expect(await desplegable(bytes, 'Motivo de baja')).toEqual([
      'Venta',
      'Muerte',
      'Sacrificio',
    ])
    expect(await desplegable(bytes, 'Causa de la muerte')).toHaveLength(7)
    // Las columnas de texto no tienen desplegable
    expect(await desplegable(bytes, 'Crotal')).toBeNull()
  })

  it('el Lote ofrece solo los lotes activos, por orden alfabético', async () => {
    expect(await desplegable(generarPlantilla(LOTES), 'Lote')).toEqual([
      'Lote de prueba A',
      'Lote de prueba B',
    ])
  })

  it('sin lotes activos, el Lote no tiene desplegable', async () => {
    const bytes = generarPlantilla([LOTES[1]])

    expect(await desplegable(bytes, 'Lote')).toBeNull()
    expect(await desplegable(bytes, 'Sexo')).toEqual(['Hembra', 'Macho'])
  })

  it('un nombre de lote con caracteres especiales no estropea el XML', async () => {
    // Con un carácter de control (que XML no admite) en medio
    const lotes = [{ nombre: 'Lote <prueba> & "A"\u0007', estado: 'activo' }]

    expect(await desplegable(generarPlantilla(lotes), 'Lote')).toEqual([
      'Lote <prueba> & "A"',
    ])
  })

  it('la hoja "Ayuda" explica cada columna y tiene un ejemplo inventado en vertical', async () => {
    const ayuda = await readSheet(generarPlantilla(LOTES), 'Ayuda')
    const titulos = COLUMNAS.map((columna) => columna.titulo)

    for (const titulo of titulos) {
      expect(ayuda.some((fila) => fila[0] === titulo)).toBe(true)
    }
    // El ejemplo: "Columna | Valor de ejemplo" y debajo una fila por columna
    const inicio = ayuda.findIndex(
      (fila) => fila[0] === 'Columna' && fila[1] === 'Valor de ejemplo',
    )
    const ejemplo = ayuda.slice(inicio + 1, inicio + 1 + titulos.length)
    expect(ejemplo.map((fila) => fila[0])).toEqual(titulos)
    expect(ejemplo[0]).toEqual(['Crotal', 'ES 0000 0000 0001', null])
    expect(ejemplo.find((fila) => fila[0] === 'Fecha de nacimiento')[1]).toBe(
      '03/2021',
    )
  })

  it('al leer la plantilla sin rellenar: ninguna fila con datos', async () => {
    const archivo = new File([generarPlantilla(LOTES)], NOMBRE_PLANTILLA, {
      type: TIPO_XLSX,
    })

    expect(await leerArchivo(archivo)).toEqual({
      error: 'El archivo no tiene ninguna fila con datos.',
    })
  })
})
