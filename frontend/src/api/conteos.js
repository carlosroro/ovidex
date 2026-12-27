import { peticion } from './cliente.js'

/*
 * Llamadas a la API del conteo diario. Como en lotes.js, las pantallas usan
 * estas funciones y nunca peticion() directamente, y si algo falla lanzan el
 * ErrorApi del cliente.
 */

const RUTA = '/api/conteos'

/*
 * Guarda uno o varios conteos (todos o ninguno). Cada uno lleva su id (UUID)
 * generado en el navegador: volver a enviarlos no los duplica.
 * Devuelve el conteo que vale en cada lote, que puede ser el de otra persona.
 */
export async function guardarConteos(conteos) {
  const respuesta = await peticion(RUTA, {
    metodo: 'POST',
    cuerpo: { conteos },
  })
  return respuesta.data
}

/* Conteos que valen entre dos días ("AAAA-MM-DD", incluidos). */
export async function listarConteos(desde, hasta) {
  const parametros = new URLSearchParams({ desde, hasta })
  const respuesta = await peticion(`${RUTA}?${parametros}`)
  return respuesta.data
}

/* Todos los conteos de un día, también los sustituidos. */
export async function obtenerConteosDelDia(fecha) {
  const respuesta = await peticion(`${RUTA}/${encodeURIComponent(fecha)}`)
  return respuesta.data
}
