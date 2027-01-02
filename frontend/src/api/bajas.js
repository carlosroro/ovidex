import { peticion } from './cliente.js'

/*
 * Llamadas a la API de bajas: dar de baja, corregir y anular.
 *
 * Igual que en animales.js: las pantallas usan estas funciones y nunca llaman
 * a peticion() directamente, para que en la fase 2 (sin conexión) baste con
 * cambiar lo que hacen por dentro.
 *
 * Las tres devuelven el ANIMAL (con su baja vigente en "baja", o null si se
 * ha anulado), en el mismo formato que al verlo: así la pantalla puede
 * guardarlo en el censo en memoria y abrir su ficha sin otra petición.
 *
 * La API responde dentro de "data"; aquí se quita ese envoltorio.
 * Si algo falla, lanzan el ErrorApi del cliente (con los errores de
 * validación en error.datos.errors cuando es un 422).
 */

const RUTA = '/api/bajas'

// Ruta de una baja concreta (el id se codifica por si acaso)
const rutaDe = (id) => `${RUTA}/${encodeURIComponent(id)}`

/*
 * Da de baja un animal activo. "datos" lleva el id de la baja (UUID generado
 * en el navegador), animal_id, motivo, fecha, precision_fecha, causa y
 * detalle.
 */
export async function darDeBaja(datos) {
  const respuesta = await peticion(RUTA, { metodo: 'POST', cuerpo: datos })
  return respuesta.data
}

/*
 * Corrige motivo, fecha, precisión, causa y detalle de una baja vigente:
 * "datos" lleva solo los campos que han cambiado.
 */
export async function corregirBaja(id, datos) {
  const respuesta = await peticion(rutaDe(id), {
    metodo: 'PATCH',
    cuerpo: datos,
  })
  return respuesta.data
}

/*
 * Anula una baja: el animal vuelve a estar activo. Si su lote estaba
 * archivado, sale de él (el animal devuelto ya no tiene lote).
 */
export async function anularBaja(id) {
  const respuesta = await peticion(`${rutaDe(id)}/anular`, { metodo: 'POST' })
  return respuesta.data
}
