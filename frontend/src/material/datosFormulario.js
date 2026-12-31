import { precioParaApi } from '../utilidades/dinero.js'
import {
  errorFechaPrecision,
  fechaPrecisionDesdeApi,
  fechaPrecisionParaApi,
  fechaPrecisionVacia,
} from '../utilidades/fechaPrecision.js'
import { leerPrecio, precioInicial } from './precio.js'

/*
 * Los datos del formulario de material: de la API a los campos de la
 * pantalla, y al revés. En pantalla los textos vacíos son '' y no null, y la
 * fecha y el precio son objetos (ver fechaPrecision.js y precio.js).
 */

const MENSAJES_COMPRA = {
  exacta: 'Indica la fecha de compra.',
  mes: 'Indica el mes y el año de compra.',
  anio: 'Indica el año de compra (4 cifras).',
}

/* Alta: el estado empieza sin elegir, para no guardar uno sin mirarlo. */
export const DATOS_VACIOS = {
  nombre: '',
  categoria: '',
  cantidad: null,
  ubicacion: '',
  estado: '',
  // Es opcional: empieza en "Desconocida", que no pide nada más
  compra: fechaPrecisionVacia('desconocida'),
  precio: precioInicial(),
  notas: '',
}

export function datosDesdeCampos(campos) {
  return {
    nombre: campos.nombre,
    categoria: campos.categoria,
    cantidad: campos.cantidad,
    ubicacion: campos.ubicacion ?? '',
    estado: campos.estado,
    compra: campos.fecha_compra
      ? fechaPrecisionDesdeApi(
          campos.fecha_compra.fecha,
          campos.fecha_compra.precision,
        )
      : fechaPrecisionVacia('desconocida'),
    precio: precioInicial(campos.precio_unitario),
    notas: campos.notas ?? '',
  }
}

/* Los textos no se recortan aquí: lo hace envio.js. */
export function camposDesdeDatos(datos) {
  const fecha = fechaPrecisionParaApi(datos.compra)

  return {
    nombre: datos.nombre,
    categoria: datos.categoria,
    cantidad: datos.cantidad,
    ubicacion: datos.ubicacion,
    estado: datos.estado,
    fecha_compra: fecha && { fecha, precision: datos.compra.precision },
    precio_unitario: precioParaApi(
      leerPrecio(datos.precio, datos.cantidad).precio,
    ),
    notas: datos.notas,
  }
}

/*
 * Comprobación antes de enviar: { campo: mensaje }. Lo demás (una fecha
 * futura…) lo comprueba la API.
 */
export function validarDatos(datos) {
  const errores = {
    nombre: !datos.nombre.trim() && 'Escribe el nombre del material.',
    categoria: !datos.categoria && 'Elige la categoría.',
    cantidad:
      (datos.cantidad === null && 'Escribe la cantidad.') ||
      (datos.cantidad < 1 && 'La cantidad tiene que ser 1 o más.'),
    estado: !datos.estado && 'Elige el estado.',
    fecha_compra: errorFechaPrecision(datos.compra, MENSAJES_COMPRA),
    precio_unitario: leerPrecio(datos.precio, datos.cantidad).error,
  }

  return Object.fromEntries(
    Object.entries(errores).filter(([, mensaje]) => mensaje),
  )
}

/*
 * Errores de la API (422) con los nombres de los campos en pantalla. La API
 * los da como "campos.cantidad", y los de la fecha, por partes.
 */
const NOMBRES_DE_LA_API = {
  'campos.fecha_compra.fecha': 'fecha_compra',
  'campos.fecha_compra.precision': 'precision_compra',
}

export function erroresDesdeApi(error) {
  return Object.fromEntries(
    Object.entries(error.datos?.errors ?? {}).map(([campo, [mensaje]]) => [
      NOMBRES_DE_LA_API[campo] ?? campo.replace(/^campos\./, ''),
      mensaje,
    ]),
  )
}
