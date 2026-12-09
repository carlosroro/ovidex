import { afterEach, describe, expect, it } from 'vitest'
import { archivoCsv, archivoXlsx, crotal } from '../pruebas/hojaCalculo.js'
import { celdaATexto, leerArchivo } from './leerArchivo.js'

const UUID_V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

const LIMITE =
  'El archivo tiene 2.345 filas con datos y el máximo por carga es 2000. Divídelo en varios archivos: las filas que ya estén en el censo se omiten, así que puedes cargarlos uno detrás de otro.'

// Fecha de Excel del día indicado (como la da la librería: 00:00 UTC)
const fechaExcel = (anio, mes, dia) => new Date(Date.UTC(anio, mes - 1, dia))

// Cambia la zona horaria de este proceso (cada archivo de pruebas tiene el
// suyo) y la deja como estaba al terminar
const zonaOriginal = process.env.TZ
afterEach(() => {
  if (zonaOriginal === undefined) delete process.env.TZ
  else process.env.TZ = zonaOriginal
})

describe('celdaATexto', () => {
  it('texto: sin espacios al principio ni al final; vacía: ""', () => {
    expect(celdaATexto('  Hembra ')).toBe('Hembra')
    expect(celdaATexto(null)).toBe('')
    expect(celdaATexto(undefined)).toBe('')
  })

  it('fecha de Excel: AAAA-MM-DD', () => {
    expect(celdaATexto(fechaExcel(2021, 3, 14), true)).toBe('2021-03-14')
  })

  it.each(['America/Los_Angeles', 'Europe/Madrid', 'Pacific/Kiritimati'])(
    'fecha de Excel con el navegador en %s: el mismo día',
    (zona) => {
      process.env.TZ = zona
      // La zona se ha aplicado de verdad: en Los Ángeles, las 00:00 UTC del
      // 14 son todavía el día 13 en hora local
      if (zona === 'America/Los_Angeles') {
        expect(fechaExcel(2021, 3, 14).getDate()).toBe(13)
      }

      expect(celdaATexto(fechaExcel(2021, 3, 14), true)).toBe('2021-03-14')
      expect(celdaATexto(fechaExcel(2021, 1, 1))).toBe('2021-01-01')
    },
  )

  it('entero: sin decimales (12, no 12.0)', () => {
    expect(celdaATexto(12)).toBe('12')
    expect(celdaATexto(12.0)).toBe('12')
  })

  it('año en una celda numérica: se deja como está, también en una columna de fecha', () => {
    expect(celdaATexto(2021)).toBe('2021')
    expect(celdaATexto(2021, true)).toBe('2021')
  })

  it('número de 12 dígitos: todos, sin notación científica', () => {
    expect(celdaATexto(100000000001)).toBe('100000000001')
    expect(celdaATexto(999999999999)).toBe('999999999999')
  })

  it('número enorme: sin notación científica', () => {
    expect(String(1e21)).toBe('1e+21') // lo que se evita
    expect(celdaATexto(1e21)).toBe('1000000000000000000000')
  })

  it('número con decimales: tal cual, con punto', () => {
    expect(celdaATexto(12.5)).toBe('12.5')
    expect(celdaATexto(-0.25)).toBe('-0.25')
  })

  it('número de serie de Excel: fecha solo en las columnas de fecha', () => {
    expect(celdaATexto(44269, true)).toBe('2021-03-14')
    expect(celdaATexto(44269, false)).toBe('44269')
  })

  it('verdadero y falso: Sí y No', () => {
    expect(celdaATexto(true)).toBe('Sí')
    expect(celdaATexto(false)).toBe('No')
  })
})

describe('leerArchivo: .xlsx', () => {
  it('títulos en otro orden: cada valor va a su columna, con su número de fila', async () => {
    const archivo = archivoXlsx([
      ['sexo', 'CROTAL', 'Identificador Electronico'],
      ['Hembra', crotal(1), 'Bolo'],
      ['Macho', crotal(2), 'Ninguno'],
      ['Hembra', crotal(3), 'Crotal electrónico'],
    ])

    const { filas, desconocidas, error } = await leerArchivo(archivo)

    expect(error).toBeUndefined()
    expect(desconocidas).toEqual([])
    expect(filas.map(({ fila, celdas }) => ({ fila, celdas }))).toEqual([
      {
        fila: 2,
        celdas: {
          Sexo: 'Hembra',
          Crotal: crotal(1),
          'Identificador electrónico': 'Bolo',
        },
      },
      {
        fila: 3,
        celdas: {
          Sexo: 'Macho',
          Crotal: crotal(2),
          'Identificador electrónico': 'Ninguno',
        },
      },
      {
        fila: 4,
        celdas: {
          Sexo: 'Hembra',
          Crotal: crotal(3),
          'Identificador electrónico': 'Crotal electrónico',
        },
      },
    ])
  })

  it('cada fila recibe un UUID para el animal y otro para su baja', async () => {
    const { filas } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Sexo'],
        [crotal(1), 'Hembra'],
        [crotal(2), 'Hembra'],
      ]),
    )

    const ids = filas.flatMap((fila) => [fila.id, fila.baja_id])
    for (const id of ids) expect(id).toMatch(UUID_V4)
    expect(new Set(ids).size).toBe(4)
  })

  it('celdas de Excel con fecha, número y verdadero: el texto esperado', async () => {
    const { filas } = await leerArchivo(
      archivoXlsx([
        [
          'Crotal',
          'Sexo',
          'Fecha de nacimiento',
          'Fecha de compra',
          'Fecha de baja',
          'Nombre o número',
          'Madre',
          'Reproductor',
        ],
        [
          crotal(1),
          'Macho',
          fechaExcel(2021, 3, 14),
          44269,
          2023,
          12,
          100000000001,
          true,
        ],
      ]),
    )

    expect(filas[0].celdas).toEqual({
      Crotal: crotal(1),
      Sexo: 'Macho',
      'Fecha de nacimiento': '2021-03-14',
      'Fecha de compra': '2021-03-14',
      'Fecha de baja': '2023',
      'Nombre o número': '12',
      Madre: '100000000001',
      Reproductor: 'Sí',
    })
  })

  it('fecha de Excel con el navegador en otra zona horaria: el mismo día', async () => {
    process.env.TZ = 'America/Los_Angeles'

    const { filas } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Sexo', 'Fecha de nacimiento'],
        [crotal(1), 'Hembra', fechaExcel(2021, 3, 14)],
      ]),
    )

    expect(filas[0].celdas['Fecha de nacimiento']).toBe('2021-03-14')
  })

  it('un número más largo de lo que guarda JavaScript: todos sus dígitos', async () => {
    // 20 cifras: como número de JavaScript se redondearía
    const { filas } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Sexo', 'Madre'],
        [crotal(1), 'Hembra', 12345678901234567891n],
      ]),
    )

    expect(filas[0].celdas.Madre).toBe('12345678901234567891')
  })

  it('columna desconocida: se ignora y se avisa', async () => {
    const { filas, desconocidas } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Color', 'Sexo'],
        [crotal(1), 'Blanca', 'Hembra'],
      ]),
    )

    expect(desconocidas).toEqual(['Color'])
    expect(filas[0].celdas).toEqual({ Crotal: crotal(1), Sexo: 'Hembra' })
  })

  it('filas vacías: se saltan y no cambian el número de las demás', async () => {
    const { filas } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Sexo', 'Color'],
        [crotal(1), 'Hembra'],
        [],
        ['', '  '],
        // Solo datos en una columna que no se usa: también vacía
        [null, null, 'Blanca'],
        [crotal(2), 'Macho'],
      ]),
    )

    expect(filas.map((fila) => fila.fila)).toEqual([2, 6])
  })

  it('solo se lee la primera hoja', async () => {
    const { filas } = await leerArchivo(
      archivoXlsx(
        [
          ['Crotal', 'Sexo'],
          [crotal(1), 'Hembra'],
        ],
        {
          otrasHojas: [
            {
              nombre: 'Otra',
              filas: [
                ['Crotal', 'Sexo'],
                [crotal(9), 'Macho'],
              ],
            },
          ],
        },
      ),
    )

    expect(filas).toHaveLength(1)
    expect(filas[0].celdas.Crotal).toBe(crotal(1))
  })

  it('2000 filas con datos y vacías intercaladas: se aceptan', async () => {
    const datos = []
    for (let n = 1; n <= 2000; n++) {
      datos.push([crotal(n), 'Hembra'])
      if (n % 100 === 0) datos.push([])
    }

    const { filas, error } = await leerArchivo(
      archivoXlsx([['Crotal', 'Sexo'], ...datos]),
    )

    expect(error).toBeUndefined()
    expect(filas).toHaveLength(2000)
    // La última, en su fila del archivo: títulos + 2000 datos + las 19
    // vacías que tiene delante
    expect(filas.at(-1).fila).toBe(2020)
  })

  it('2345 filas con datos: el mensaje del límite', async () => {
    const datos = Array.from({ length: 2345 }, (_, i) => [
      crotal(i + 1),
      'Hembra',
    ])

    expect(
      await leerArchivo(archivoXlsx([['Crotal', 'Sexo'], ...datos])),
    ).toEqual({ error: LIMITE })
  })
})

describe('leerArchivo: errores del archivo entero', () => {
  it('falta la columna Crotal', async () => {
    const { error } = await leerArchivo(
      archivoXlsx([['Sexo', 'Raza'], ['Hembra']]),
    )

    expect(error).toMatch(/^Falta la columna Crotal\./)
  })

  it('faltan las dos columnas obligatorias', async () => {
    const { error } = await leerArchivo(archivoXlsx([['Raza'], ['Raza A']]))

    expect(error).toMatch(/^Faltan las columnas Crotal y Sexo\./)
  })

  it('una columna repetida', async () => {
    const { error } = await leerArchivo(
      archivoXlsx([
        ['Crotal', 'Sexo', 'crotal'],
        [crotal(1), 'Hembra', crotal(2)],
      ]),
    )

    expect(error).toBe('La columna Crotal está repetida. Deja solo una.')
  })

  it('solo los títulos: ninguna fila con datos', async () => {
    expect(await leerArchivo(archivoXlsx([['Crotal', 'Sexo']]))).toEqual({
      error: 'El archivo no tiene ninguna fila con datos.',
    })
  })

  it('archivo .xls antiguo: solo se admiten .xlsx y .csv', async () => {
    const archivo = new File(['no importa'], 'censo.xls')

    const { error } = await leerArchivo(archivo)

    expect(error).toMatch(
      /^Solo se admiten archivos \.xlsx \(Excel\) y \.csv\./,
    )
  })

  it('archivo de más de 5 MB', async () => {
    const archivo = new File([new Uint8Array(5 * 1024 * 1024 + 1)], 'a.csv')

    const { error } = await leerArchivo(archivo)

    expect(error).toMatch(/^El archivo ocupa más de 5 MB\./)
  })

  it('un .xlsx que no lo es', async () => {
    const archivo = new File(['esto no es un zip'], 'roto.xlsx')

    const { error } = await leerArchivo(archivo)

    expect(error).toMatch(/^No se puede leer el archivo\./)
  })
})

describe('leerArchivo: .csv', () => {
  it('CSV de Excel en español: UTF-8 con BOM y punto y coma', async () => {
    const archivo = archivoCsv(
      `Crotal;Sexo;Fecha de nacimiento\r\n${crotal(1)};Hembra;03/2021\r\n`,
      { bom: true },
    )

    const { filas, desconocidas, error } = await leerArchivo(archivo)

    expect(error).toBeUndefined()
    // Sin el BOM, "Crotal" se reconoce como título
    expect(desconocidas).toEqual([])
    expect(filas).toEqual([
      expect.objectContaining({
        fila: 2,
        celdas: {
          Crotal: crotal(1),
          Sexo: 'Hembra',
          'Fecha de nacimiento': '03/2021',
        },
      }),
    ])
  })

  it('CSV sin BOM, separado por comas y con tildes', async () => {
    const archivo = archivoCsv(
      `Crotal,Sexo,Identificador electrónico,Raza\n${crotal(1)},Hembra,Crotal electrónico,Raza Señora\n`,
    )

    const { filas } = await leerArchivo(archivo)

    expect(filas[0].celdas).toEqual({
      Crotal: crotal(1),
      Sexo: 'Hembra',
      'Identificador electrónico': 'Crotal electrónico',
      Raza: 'Raza Señora',
    })
  })

  it('CSV con líneas vacías: se saltan y no cambian el número de fila', async () => {
    const archivo = archivoCsv(
      `Crotal;Sexo\n${crotal(1)};Hembra\n\n;\n${crotal(2)};Macho\n`,
    )

    const { filas } = await leerArchivo(archivo)

    expect(filas.map((fila) => fila.fila)).toEqual([2, 5])
  })

  it('CSV con punto y coma y comas dentro de un valor: la coma no separa', async () => {
    const archivo = archivoCsv(
      `Crotal;Sexo;Notas\n${crotal(1)};Hembra;Notas de prueba, con coma\n`,
    )

    const { filas } = await leerArchivo(archivo)

    expect(filas[0].celdas.Notas).toBe('Notas de prueba, con coma')
  })

  it('CSV que no es UTF-8: pide guardarlo como CSV UTF-8', async () => {
    // "Señora" en Windows-1252 (como guarda Excel "CSV delimitado por
    // comas"): la ñ es el byte 0xF1, que no es UTF-8 válido
    const texto = `Crotal;Sexo;Raza\n${crotal(1)};Hembra;Se`
    const bytes = new Uint8Array([
      ...new TextEncoder().encode(texto),
      0xf1,
      ...new TextEncoder().encode('ora\n'),
    ])

    const { error } = await leerArchivo(archivoCsv('', { bytes }))

    expect(error).toMatch(/Guarda el archivo como CSV UTF-8/)
    // Cómo hacerlo en los dos programas
    expect(error).toContain(
      'en LibreOffice: Guardar como → "Texto CSV", y en el juego de caracteres elige "Unicode (UTF-8)"',
    )
    expect(error).toContain('en Excel: Guardar como → "CSV UTF-8')
  })
})
