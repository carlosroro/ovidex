import { fechaIsoConDesfase } from './fechas.js'

/*
 * Preparación de las fotos en el móvil antes de subirlas.
 *
 * prepararFoto() recibe el archivo elegido (o recién hecho con la cámara) y
 * devuelve la foto y la miniatura listas para subir:
 * - respetando la orientación con la que se hizo la foto;
 * - reducidas a un tamaño máximo;
 * - en JPEG y SIN metadatos (ni ubicación GPS ni nada más): al redibujar la
 *   imagen en un <canvas> solo se conservan los píxeles, y el JPEG que sale
 *   del canvas es un archivo nuevo;
 * - con la fecha en que se hizo la foto, leída de sus metadatos ANTES de
 *   eliminarlos.
 */

export const LADO_MAXIMO_FOTO = 1920
export const LADO_MAXIMO_MINIATURA = 480
export const CALIDAD_FOTO = 0.82
export const CALIDAD_MINIATURA = 0.75

// El bloque EXIF siempre está al principio del JPEG (como mucho 64 KB).
const BYTES_A_LEER_EXIF = 128 * 1024

/* Error cuando el navegador no sabe leer el archivo como imagen. */
export class ErrorFormatoImagen extends Error {
  constructor(causa) {
    super('Este formato de imagen no se puede usar', { cause: causa })
    this.name = 'ErrorFormatoImagen'
  }
}

/*
 * Dimensiones para que el lado mayor no pase de ladoMaximo, manteniendo la
 * proporción. Las imágenes más pequeñas no se amplían.
 *   calcularDimensiones(4000, 3000, 1920) → { ancho: 1920, alto: 1440 }
 */
export function calcularDimensiones(ancho, alto, ladoMaximo) {
  const escala = Math.min(1, ladoMaximo / Math.max(ancho, alto))

  return {
    ancho: Math.max(1, Math.round(ancho * escala)),
    alto: Math.max(1, Math.round(alto * escala)),
  }
}

/*
 * Prepara una foto para subirla. Devuelve:
 *   { foto, miniatura, ancho, alto, tomadaEl }
 * - foto y miniatura: Blob JPEG sin metadatos.
 * - ancho y alto: dimensiones de la foto.
 * - tomadaEl: cuándo se hizo, como "2026-11-28T00:30:00+01:00".
 * Si el navegador no puede leer la imagen, lanza ErrorFormatoImagen.
 */
export async function prepararFoto(archivo) {
  const tomadaEl = fechaIsoConDesfase(await fechaDeLaFoto(archivo))

  let imagen
  try {
    // imageOrientation 'from-image': aplica el giro que indica la propia
    // foto, así una foto hecha con el móvil en vertical se ve derecha.
    imagen = await createImageBitmap(archivo, {
      imageOrientation: 'from-image',
    })
  } catch (error) {
    throw new ErrorFormatoImagen(error)
  }

  try {
    const foto = await redibujarEnJpeg(imagen, LADO_MAXIMO_FOTO, CALIDAD_FOTO)
    const miniatura = await redibujarEnJpeg(
      imagen,
      LADO_MAXIMO_MINIATURA,
      CALIDAD_MINIATURA,
    )

    return {
      foto: foto.blob,
      miniatura: miniatura.blob,
      ancho: foto.ancho,
      alto: foto.alto,
      tomadaEl,
    }
  } finally {
    // Libera la memoria de la imagen decodificada (importante en el móvil)
    imagen.close()
  }
}

/*
 * Cuándo se hizo la foto: la fecha de sus metadatos EXIF; si no tiene, la
 * fecha de modificación del archivo; y si tampoco, ahora.
 */
async function fechaDeLaFoto(archivo) {
  try {
    const inicio = await archivo.slice(0, BYTES_A_LEER_EXIF).arrayBuffer()
    const fechaExif = leerFechaExif(inicio)
    if (fechaExif) return fechaExif
  } catch {
    // Si no se puede leer, se sigue con las otras opciones
  }

  return archivo.lastModified ? new Date(archivo.lastModified) : new Date()
}

/*
 * Dibuja la imagen en un canvas del tamaño calculado y la exporta en JPEG.
 */
async function redibujarEnJpeg(imagen, ladoMaximo, calidad) {
  const { ancho, alto } = calcularDimensiones(
    imagen.width,
    imagen.height,
    ladoMaximo,
  )

  const canvas = document.createElement('canvas')
  canvas.width = ancho
  canvas.height = alto

  const contexto = canvas.getContext('2d')
  contexto.imageSmoothingQuality = 'high'
  contexto.drawImage(imagen, 0, 0, ancho, alto)

  const blob = await new Promise((resolver) =>
    canvas.toBlob(resolver, 'image/jpeg', calidad),
  )
  if (!blob) throw new ErrorFormatoImagen()

  return { blob, ancho, alto }
}

/*
 * ---------------------------------------------------------------------------
 * Lectura de la fecha de los metadatos EXIF
 * ---------------------------------------------------------------------------
 *
 * Cómo es un JPEG por dentro: empieza por el marcador FF D8 y sigue con
 * "segmentos". Cada segmento empieza por FF, un byte que dice qué es y 2
 * bytes con su longitud. El EXIF va en un segmento APP1 (FF E1) que empieza
 * por el texto "Exif" y dos bytes a cero.
 *
 * Dentro, el EXIF usa el formato TIFF:
 * - 2 bytes con el orden de los bytes: "II" (el menos significativo primero)
 *   o "MM" (el más significativo primero);
 * - el número 42;
 * - la posición del primer directorio (IFD0).
 * Un directorio es una lista de entradas de 12 bytes: etiqueta (2), tipo (2),
 * cantidad (4) y valor o posición del valor (4). Las posiciones se cuentan
 * desde el principio de la cabecera TIFF.
 *
 * Etiquetas que interesan:
 * - 0x0132 DateTime (en IFD0): fecha de la última modificación.
 * - 0x8769 (en IFD0): posición del directorio EXIF.
 * - 0x9003 DateTimeOriginal (en el directorio EXIF): cuándo se hizo la foto.
 * Las fechas son texto "AAAA:MM:DD HH:MM:SS", en la hora local del móvil.
 */

const MARCADOR_INICIO = 0xffd8
const MARCADOR_APP1 = 0xe1
const MARCADOR_INICIO_DATOS = 0xda
const MARCADOR_FIN = 0xd9
const ORDEN_II = 0x4949 // "II"
const ORDEN_MM = 0x4d4d // "MM"
const NUMERO_TIFF = 42
const ETIQUETA_FECHA = 0x0132
const ETIQUETA_DIRECTORIO_EXIF = 0x8769
const ETIQUETA_FECHA_ORIGINAL = 0x9003
const TIPO_TEXTO = 2

/*
 * Fecha en que se hizo la foto según su EXIF (DateTimeOriginal o, si no hay,
 * DateTime), como Date en la hora local. null si no es un JPEG, no tiene
 * EXIF, no tiene fecha o la fecha no es válida. Nunca lanza errores.
 */
export function leerFechaExif(buffer) {
  try {
    const vista = new DataView(buffer)
    const tiff = buscarCabeceraTiff(vista)
    if (tiff === null) return null

    const ordenII = vista.getUint16(tiff) === ORDEN_II
    if (!ordenII && vista.getUint16(tiff) !== ORDEN_MM) return null

    // Lee números con el orden de bytes del archivo
    const leer16 = (posicion) => vista.getUint16(posicion, ordenII)
    const leer32 = (posicion) => vista.getUint32(posicion, ordenII)

    if (leer16(tiff + 2) !== NUMERO_TIFF) return null

    const ifd0 = leerDirectorio(
      vista,
      tiff,
      tiff + leer32(tiff + 4),
      leer16,
      leer32,
    )

    const exif = ifd0.get(ETIQUETA_DIRECTORIO_EXIF)
    if (exif) {
      const directorioExif = leerDirectorio(
        vista,
        tiff,
        tiff + exif.valor,
        leer16,
        leer32,
      )
      const original = interpretarFecha(
        leerTexto(vista, tiff, directorioExif.get(ETIQUETA_FECHA_ORIGINAL)),
      )
      if (original) return original
    }

    return interpretarFecha(leerTexto(vista, tiff, ifd0.get(ETIQUETA_FECHA)))
  } catch {
    // Archivo cortado o mal formado: se trata como "sin fecha"
    return null
  }
}

/*
 * Recorre los segmentos del JPEG hasta el APP1 con EXIF y devuelve la
 * posición de la cabecera TIFF, o null si no lo hay.
 */
function buscarCabeceraTiff(vista) {
  if (vista.getUint16(0) !== MARCADOR_INICIO) return null

  let posicion = 2
  while (posicion + 4 <= vista.byteLength) {
    if (vista.getUint8(posicion) !== 0xff) return null

    const marcador = vista.getUint8(posicion + 1)
    if (marcador === MARCADOR_INICIO_DATOS || marcador === MARCADOR_FIN) {
      return null
    }

    const longitud = vista.getUint16(posicion + 2)
    if (marcador === MARCADOR_APP1 && empiezaPorExif(vista, posicion + 4)) {
      // Tras "Exif" y dos bytes a cero empieza la cabecera TIFF
      return posicion + 4 + 6
    }

    posicion += 2 + longitud
  }

  return null
}

// ¿Hay en esa posición el texto "Exif" seguido de dos bytes a cero?
function empiezaPorExif(vista, posicion) {
  const texto = String.fromCharCode(
    vista.getUint8(posicion),
    vista.getUint8(posicion + 1),
    vista.getUint8(posicion + 2),
    vista.getUint8(posicion + 3),
  )

  return (
    texto === 'Exif' &&
    vista.getUint8(posicion + 4) === 0 &&
    vista.getUint8(posicion + 5) === 0
  )
}

/*
 * Lee un directorio y devuelve un Map etiqueta → { tipo, cantidad, valor }.
 * "valor" es el propio valor o, si no cabe en 4 bytes, su posición.
 */
function leerDirectorio(vista, tiff, posicion, leer16, leer32) {
  const entradas = new Map()
  const total = leer16(posicion)

  for (let i = 0; i < total; i++) {
    const entrada = posicion + 2 + i * 12
    entradas.set(leer16(entrada), {
      tipo: leer16(entrada + 2),
      cantidad: leer32(entrada + 4),
      valor: leer32(entrada + 8),
    })
  }

  return entradas
}

// Texto de una entrada (las fechas ocupan 20 bytes, así que van aparte)
function leerTexto(vista, tiff, entrada) {
  if (!entrada || entrada.tipo !== TIPO_TEXTO || entrada.cantidad < 19) {
    return null
  }

  let texto = ''
  for (let i = 0; i < 19; i++) {
    texto += String.fromCharCode(vista.getUint8(tiff + entrada.valor + i))
  }
  return texto
}

/*
 * "2026:05:10 12:34:56" → Date en la hora local. null si no es una fecha
 * válida (algunos móviles escriben "0000:00:00 00:00:00").
 */
function interpretarFecha(texto) {
  const partes = /^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/.exec(
    texto ?? '',
  )
  if (!partes) return null

  const [anio, mes, dia, hora, minuto, segundo] = partes.slice(1).map(Number)
  const fecha = new Date(anio, mes - 1, dia, hora, minuto, segundo)

  // new Date(2026, 1, 31) se convierte en 3 de marzo: se descartan esas fechas
  const coincide =
    fecha.getFullYear() === anio &&
    fecha.getMonth() === mes - 1 &&
    fecha.getDate() === dia
  return anio >= 1900 && coincide ? fecha : null
}
