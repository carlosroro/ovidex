import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { fechaIsoConDesfase } from './fechas.js'
import {
  calcularDimensiones,
  ErrorFormatoImagen,
  leerFechaExif,
  prepararFoto,
} from './imagen.js'

/*
 * ---------------------------------------------------------------------------
 * Construcción de JPEG de prueba
 * ---------------------------------------------------------------------------
 * Solo las cabeceras de un JPEG con un bloque EXIF: no es una imagen que se
 * pueda ver, pero es todo lo que necesita el lector de la fecha. Las fechas
 * son inventadas.
 */

const ETIQUETA_FECHA = 0x0132
const ETIQUETA_DIRECTORIO_EXIF = 0x8769
const ETIQUETA_FECHA_ORIGINAL = 0x9003
const TIPO_TEXTO = 2
const TIPO_ENTERO_32 = 4
const LONGITUD_FECHA = 20 // "AAAA:MM:DD HH:MM:SS" y un byte a cero

function escribirTexto(vista, posicion, texto) {
  for (let i = 0; i < texto.length; i++) {
    vista.setUint8(posicion + i, texto.charCodeAt(i))
  }
}

/*
 * Bloque TIFF (el contenido del EXIF) con las fechas indicadas.
 * ordenII: true = "II" (el byte menos significativo primero), false = "MM".
 */
function bloqueTiff({ fecha, fechaOriginal, ordenII }) {
  const entradasIfd0 = (fecha ? 1 : 0) + (fechaOriginal ? 1 : 0)
  const inicioIfd0 = 8
  const inicioExif = inicioIfd0 + 2 + entradasIfd0 * 12 + 4
  const tamanoExif = fechaOriginal ? 2 + 12 + 4 : 0
  let siguienteTexto = inicioExif + tamanoExif
  const tamano = siguienteTexto + 2 * LONGITUD_FECHA

  const vista = new DataView(new ArrayBuffer(tamano))
  const poner16 = (posicion, valor) => vista.setUint16(posicion, valor, ordenII)
  const poner32 = (posicion, valor) => vista.setUint32(posicion, valor, ordenII)

  escribirTexto(vista, 0, ordenII ? 'II' : 'MM') // orden de los bytes
  poner16(2, 42) // número que identifica el formato TIFF
  poner32(4, inicioIfd0) // posición del primer directorio

  // Escribe una entrada de directorio de 12 bytes
  const entrada = (posicion, etiqueta, tipo, cantidad, valor) => {
    poner16(posicion, etiqueta)
    poner16(posicion + 2, tipo)
    poner32(posicion + 4, cantidad)
    poner32(posicion + 8, valor)
  }
  // Escribe una fecha en la zona de textos y devuelve su posición
  const texto = (valor) => {
    const posicion = siguienteTexto
    escribirTexto(vista, posicion, valor)
    siguienteTexto += LONGITUD_FECHA
    return posicion
  }

  poner16(inicioIfd0, entradasIfd0)
  let posicionEntrada = inicioIfd0 + 2
  if (fecha) {
    entrada(
      posicionEntrada,
      ETIQUETA_FECHA,
      TIPO_TEXTO,
      LONGITUD_FECHA,
      texto(fecha),
    )
    posicionEntrada += 12
  }
  if (fechaOriginal) {
    entrada(
      posicionEntrada,
      ETIQUETA_DIRECTORIO_EXIF,
      TIPO_ENTERO_32,
      1,
      inicioExif,
    )
    poner16(inicioExif, 1)
    entrada(
      inicioExif + 2,
      ETIQUETA_FECHA_ORIGINAL,
      TIPO_TEXTO,
      LONGITUD_FECHA,
      texto(fechaOriginal),
    )
  }

  return new Uint8Array(vista.buffer)
}

// Marcadores de un JPEG (2 bytes cada uno)
const INICIO_JPEG = [0xff, 0xd8]
const SEGMENTO_APP0 = [0xff, 0xe0]
const SEGMENTO_APP1 = [0xff, 0xe1]
const INICIO_DATOS_IMAGEN = [0xff, 0xda]

// Número de 2 bytes, el más significativo primero (longitud de un segmento)
const dosBytes = (numero) => [numero >> 8, numero & 0xff]

/*
 * JPEG mínimo: inicio, opcionalmente un segmento APP0 vacío, el segmento
 * APP1 con "Exif", dos ceros y el bloque TIFF, y el comienzo de los datos de
 * la imagen. La longitud de un segmento cuenta sus propios 2 bytes.
 */
function jpegConExif({
  fecha,
  fechaOriginal,
  ordenII = true,
  conApp0 = false,
}) {
  const tiff = bloqueTiff({ fecha, fechaOriginal, ordenII })
  const app0 = conApp0 ? [...SEGMENTO_APP0, ...dosBytes(2)] : []
  const firmaExif = [...'Exif'].map((letra) => letra.charCodeAt(0))
  const contenidoApp1 = [...firmaExif, 0, 0, ...tiff]

  return new Uint8Array([
    ...INICIO_JPEG,
    ...app0,
    ...SEGMENTO_APP1,
    ...dosBytes(contenidoApp1.length + 2),
    ...contenidoApp1,
    ...INICIO_DATOS_IMAGEN,
  ]).buffer
}

// JPEG sin EXIF: solo el inicio y el comienzo de los datos de la imagen
const JPEG_SIN_EXIF = new Uint8Array([...INICIO_JPEG, ...INICIO_DATOS_IMAGEN])
  .buffer

/*
 * ---------------------------------------------------------------------------
 * calcularDimensiones
 * ---------------------------------------------------------------------------
 */
describe('calcularDimensiones', () => {
  it.each([
    ['horizontal grande', 4000, 3000, 1920, { ancho: 1920, alto: 1440 }],
    ['vertical grande', 3000, 4000, 1920, { ancho: 1440, alto: 1920 }],
    ['cuadrada', 3000, 3000, 480, { ancho: 480, alto: 480 }],
    ['pequeña: no se amplía', 1200, 900, 1920, { ancho: 1200, alto: 900 }],
    ['justo en el límite', 1920, 1080, 1920, { ancho: 1920, alto: 1080 }],
    ['panorámica', 8000, 1000, 480, { ancho: 480, alto: 60 }],
  ])('%s', (_, ancho, alto, maximo, esperado) => {
    expect(calcularDimensiones(ancho, alto, maximo)).toEqual(esperado)
  })
})

/*
 * ---------------------------------------------------------------------------
 * leerFechaExif
 * ---------------------------------------------------------------------------
 */
describe('leerFechaExif', () => {
  it('lee la fecha en que se hizo la foto (DateTimeOriginal)', () => {
    const jpeg = jpegConExif({
      fechaOriginal: '2026:05:10 12:34:56',
      fecha: '2026:06:01 08:00:00',
    })

    expect(leerFechaExif(jpeg)).toEqual(new Date(2026, 4, 10, 12, 34, 56))
  })

  it('si no hay DateTimeOriginal, usa DateTime', () => {
    const jpeg = jpegConExif({ fecha: '2026:06:01 08:00:00' })

    expect(leerFechaExif(jpeg)).toEqual(new Date(2026, 5, 1, 8, 0, 0))
  })

  it('funciona con los dos órdenes de bytes', () => {
    const jpeg = jpegConExif({
      fechaOriginal: '2026:05:10 12:34:56',
      ordenII: false,
    })

    expect(leerFechaExif(jpeg)).toEqual(new Date(2026, 4, 10, 12, 34, 56))
  })

  it('salta otros segmentos antes del EXIF', () => {
    const jpeg = jpegConExif({
      fechaOriginal: '2026:05:10 12:34:56',
      conApp0: true,
    })

    expect(leerFechaExif(jpeg)).toEqual(new Date(2026, 4, 10, 12, 34, 56))
  })

  it('un JPEG sin EXIF no tiene fecha', () => {
    expect(leerFechaExif(JPEG_SIN_EXIF)).toBeNull()
  })

  it('un EXIF sin fechas no tiene fecha', () => {
    expect(leerFechaExif(jpegConExif({}))).toBeNull()
  })

  it('una fecha a ceros o imposible no vale', () => {
    expect(
      leerFechaExif(jpegConExif({ fechaOriginal: '0000:00:00 00:00:00' })),
    ).toBeNull()
    expect(
      leerFechaExif(jpegConExif({ fechaOriginal: '2026:02:31 10:00:00' })),
    ).toBeNull()
  })

  it('un archivo que no es JPEG no tiene fecha', () => {
    const png = new Uint8Array([0x89, 0x50, 0x4e, 0x47]).buffer

    expect(leerFechaExif(png)).toBeNull()
  })

  it('un JPEG cortado a mitad del EXIF no da error', () => {
    const jpeg = jpegConExif({ fechaOriginal: '2026:05:10 12:34:56' })

    expect(leerFechaExif(jpeg.slice(0, 30))).toBeNull()
    expect(leerFechaExif(new ArrayBuffer(0))).toBeNull()
  })
})

/*
 * ---------------------------------------------------------------------------
 * prepararFoto
 * ---------------------------------------------------------------------------
 * jsdom no tiene createImageBitmap ni sabe dibujar en un canvas, así que se
 * simulan: la "imagen decodificada" es un objeto con su ancho y alto, y cada
 * canvas apunta con qué tamaño, formato y calidad se exportó.
 */
describe('prepararFoto', () => {
  let exportaciones
  let imagen

  function simularImagen(ancho, alto) {
    imagen = { width: ancho, height: alto, close: vi.fn() }
    vi.stubGlobal('createImageBitmap', vi.fn().mockResolvedValue(imagen))
  }

  beforeEach(() => {
    exportaciones = []
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
      drawImage: vi.fn(),
    })
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(
      function (alTerminar, tipo, calidad) {
        exportaciones.push({
          ancho: this.width,
          alto: this.height,
          tipo,
          calidad,
        })
        alTerminar(new Blob(['jpeg'], { type: tipo }))
      },
    )
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
    vi.useRealTimers()
  })

  const archivo = (contenido, opciones = {}) =>
    new File([contenido], 'foto.jpg', { type: 'image/jpeg', ...opciones })

  it('reduce la foto a 1920 px y la miniatura a 480 px, en JPEG', async () => {
    simularImagen(4000, 3000)

    const resultado = await prepararFoto(archivo(JPEG_SIN_EXIF))

    expect(exportaciones).toEqual([
      { ancho: 1920, alto: 1440, tipo: 'image/jpeg', calidad: 0.82 },
      { ancho: 480, alto: 360, tipo: 'image/jpeg', calidad: 0.75 },
    ])
    expect(resultado.ancho).toBe(1920)
    expect(resultado.alto).toBe(1440)
    expect(resultado.foto.type).toBe('image/jpeg')
    expect(resultado.miniatura.type).toBe('image/jpeg')
  })

  it('no amplía una foto pequeña', async () => {
    simularImagen(1200, 900)

    const resultado = await prepararFoto(archivo(JPEG_SIN_EXIF))

    expect(exportaciones.map(({ ancho, alto }) => [ancho, alto])).toEqual([
      [1200, 900],
      [480, 360],
    ])
    expect([resultado.ancho, resultado.alto]).toEqual([1200, 900])
  })

  it('pide al navegador que respete la orientación y libera la memoria', async () => {
    simularImagen(3000, 4000)
    const original = archivo(JPEG_SIN_EXIF)

    const resultado = await prepararFoto(original)

    expect(createImageBitmap).toHaveBeenCalledWith(original, {
      imageOrientation: 'from-image',
    })
    expect([resultado.ancho, resultado.alto]).toEqual([1440, 1920])
    expect(imagen.close).toHaveBeenCalled()
  })

  it('la fecha sale del EXIF, con el desfase horario del móvil', async () => {
    simularImagen(4000, 3000)
    const conExif = jpegConExif({ fechaOriginal: '2026:05:10 12:34:56' })

    const resultado = await prepararFoto(
      archivo(conExif, { lastModified: new Date(2026, 10, 1).getTime() }),
    )

    expect(resultado.tomadaEl).toBe(
      fechaIsoConDesfase(new Date(2026, 4, 10, 12, 34, 56)),
    )
  })

  it('sin EXIF, la fecha es la de modificación del archivo', async () => {
    simularImagen(4000, 3000)
    const modificado = new Date(2026, 10, 1, 9, 15, 0)

    const resultado = await prepararFoto(
      archivo(JPEG_SIN_EXIF, { lastModified: modificado.getTime() }),
    )

    expect(resultado.tomadaEl).toBe(fechaIsoConDesfase(modificado))
  })

  it('sin EXIF ni fecha de modificación, la fecha es la actual', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 10, 28, 10, 0, 0))
    simularImagen(4000, 3000)

    const resultado = await prepararFoto(
      archivo(JPEG_SIN_EXIF, { lastModified: 0 }),
    )

    expect(resultado.tomadaEl).toBe(
      fechaIsoConDesfase(new Date(2026, 10, 28, 10, 0, 0)),
    )
  })

  it('si el navegador no puede leer la imagen, avisa sin exportar nada', async () => {
    vi.stubGlobal(
      'createImageBitmap',
      vi.fn().mockRejectedValue(new Error('formato desconocido')),
    )

    await expect(prepararFoto(archivo('no es una imagen'))).rejects.toThrow(
      new ErrorFormatoImagen(),
    )
    await expect(prepararFoto(archivo('no es una imagen'))).rejects.toThrow(
      'Este formato de imagen no se puede usar',
    )
    expect(exportaciones).toEqual([])
  })

  it('si el canvas no puede exportar, avisa y libera la memoria', async () => {
    simularImagen(4000, 3000)
    HTMLCanvasElement.prototype.toBlob.mockImplementation((alTerminar) =>
      alTerminar(null),
    )

    await expect(prepararFoto(archivo(JPEG_SIN_EXIF))).rejects.toBeInstanceOf(
      ErrorFormatoImagen,
    )
    expect(imagen.close).toHaveBeenCalled()
  })
})
