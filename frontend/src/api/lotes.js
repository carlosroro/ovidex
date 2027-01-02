import { peticion } from './cliente.js'

/*
 * Llamadas a la API de lotes y de movimientos de animales entre lotes.
 *
 * Igual que en animales.js: las pantallas usan estas funciones y nunca llaman
 * a peticion() directamente, para que en la fase 2 (sin conexión) baste con
 * cambiar lo que hacen por dentro.
 *
 * La API responde dentro de "data"; aquí se quita ese envoltorio.
 * Si algo falla, lanzan el ErrorApi del cliente (con los errores de
 * validación en error.datos.errors cuando es un 422).
 */

const RUTA = '/api/lotes'

// Ruta de un lote concreto (el id se codifica por si acaso)
const rutaDe = (id) => `${RUTA}/${encodeURIComponent(id)}`

/* Todos los lotes (activos y archivados), ordenados por nombre. */
export async function listarLotes() {
  const respuesta = await peticion(RUTA)
  return respuesta.data
}

/* Un lote, con quién lo creó y lo modificó. */
export async function obtenerLote(id) {
  const respuesta = await peticion(rutaDe(id))
  return respuesta.data
}

/* Alta. "datos" incluye el id (UUID) generado en el navegador. */
export async function crearLote(datos) {
  const respuesta = await peticion(RUTA, { metodo: 'POST', cuerpo: datos })
  return respuesta.data
}

/*
 * Edición de nombre, notas y si se cuentan corderos: "datos" lleva solo los
 * campos que han cambiado.
 */
export async function actualizarLote(id, datos) {
  const respuesta = await peticion(rutaDe(id), {
    metodo: 'PATCH',
    cuerpo: datos,
  })
  return respuesta.data
}

/* Archiva un lote. Si tiene animales activos, la API responde 422. */
export async function archivarLote(id) {
  const respuesta = await peticion(`${rutaDe(id)}/archivar`, {
    metodo: 'POST',
  })
  return respuesta.data
}

/* Vuelve a dejar activo un lote archivado. */
export async function reactivarLote(id) {
  const respuesta = await peticion(`${rutaDe(id)}/reactivar`, {
    metodo: 'POST',
  })
  return respuesta.data
}

/*
 * Mueve varios animales a un lote, o los saca de su lote si loteId es null,
 * en una sola operación (se aplica entera o no se aplica).
 * - operacionId: UUID generado en el navegador para esta operación.
 * Devuelve { animales, movidos }: los animales ya actualizados (para
 * sustituirlos en el censo en memoria) y cuántos han cambiado de lote.
 */
export async function moverAnimales({ operacionId, animales, loteId }) {
  const respuesta = await peticion('/api/movimientos-lote', {
    metodo: 'POST',
    cuerpo: { operacion_id: operacionId, animales, lote_id: loteId },
  })
  return { animales: respuesta.data, movidos: respuesta.movidos }
}
