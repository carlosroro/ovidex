/*
 * Comprobación de la conexión con el servidor (GET /api/estado). La usan la
 * pantalla "Estado de la conexión" y la carga desde Excel, que necesita el
 * servidor para comprobar las filas.
 *
 * No usa peticion(): es una ruta pública y se llama a menudo sin sesión
 * que comprobar ni token CSRF que pedir.
 */

// Tiempo máximo de espera de la API antes de darla por caída
const ESPERA_MAXIMA_MS = 8000

/*
 * Devuelve 'ok', 'sin-api' (no responde: sin conexión, servidor apagado o
 * tiempo agotado) o 'sin-base-datos' (la API responde, pero no llega a la
 * base de datos).
 * - signal: para cancelar la consulta (por ejemplo, al salir de la pantalla).
 */
export async function consultarEstado(signal) {
  try {
    const respuesta = await fetch('/api/estado', {
      headers: { Accept: 'application/json' },
      signal: AbortSignal.any([signal, AbortSignal.timeout(ESPERA_MAXIMA_MS)]),
    })
    const datos = await respuesta.json()

    if (datos.api === 'ok' && datos.base_datos === 'ok') return 'ok'
    if (datos.api === 'ok' && datos.base_datos === 'error') {
      return 'sin-base-datos'
    }
    return 'sin-api'
  } catch {
    // Error de red, tiempo agotado o respuesta que no es JSON
    return 'sin-api'
  }
}
