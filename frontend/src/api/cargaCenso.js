import { ErrorApi, peticion } from './cliente.js'

/*
 * Llamadas a la API de la carga del censo desde una hoja de cálculo.
 *
 * Las dos reciben las filas que devuelve leerArchivo():
 * [{ fila, id, baja_id, celdas: { "Título": "texto" } }, …].
 *
 * Con 2000 filas, comprobar y guardar puede tardar más que una petición
 * normal: se espera hasta un minuto.
 */

const RUTA = '/api/carga-censo'
const ESPERA_MS = 60000

/*
 * Comprueba las filas sin guardar nada. Devuelve el resultado de la vista
 * previa: { resumen, filas: [{ fila, codigo_oficial, resultado, tipo,
 * errores }] }. Si falla (sin conexión, 422 por un archivo mal leído…),
 * lanza el ErrorApi del cliente.
 */
export async function validarCarga(filas) {
  return peticion(`${RUTA}/validar`, {
    metodo: 'POST',
    cuerpo: { filas },
    esperaMs: ESPERA_MS,
  })
}

/*
 * Guarda los animales nuevos (todo o nada). Devuelve lo que ha pasado:
 * - { tipo: 'hecho', resumen: { creados, activos, bajas, omitidos } };
 * - { tipo: 'errores', resultado: { resumen, filas } }: alguna fila tiene
 *   ahora errores (el censo cambió desde la vista previa). No se ha
 *   guardado nada;
 * - { tipo: 'censo-cambiado', mensaje }: otra carga u otra persona guardó
 *   a la vez un crotal del archivo (409). No se ha guardado nada.
 * Lo demás (sin conexión, error del servidor, 422 sin filas) lanza el
 * ErrorApi del cliente.
 *
 * Repetir la misma importación es seguro: los animales llevan los mismos
 * UUID y crotales, así que los ya guardados se omiten.
 */
export async function importarCarga(filas) {
  try {
    const resumen = await peticion(`${RUTA}/importar`, {
      metodo: 'POST',
      cuerpo: { filas },
      esperaMs: ESPERA_MS,
    })
    return { tipo: 'hecho', resumen }
  } catch (error) {
    if (
      error instanceof ErrorApi &&
      error.estado === 422 &&
      error.datos?.filas
    ) {
      const { resumen, filas: resultadoFilas } = error.datos
      return { tipo: 'errores', resultado: { resumen, filas: resultadoFilas } }
    }
    if (error instanceof ErrorApi && error.estado === 409) {
      return { tipo: 'censo-cambiado', mensaje: error.message }
    }
    throw error
  }
}
