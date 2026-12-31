import { peticion } from './cliente.js'
import { enviarFoto } from './fotos.js'

/*
 * Llamadas a la API del material. Como en lotes.js, las pantallas usan estas
 * funciones y nunca peticion() directamente, y si algo falla lanzan el
 * ErrorApi del cliente.
 *
 * El alta y los cambios se envían igual: { id, cambiado_el, campos }. Ese
 * "envío" lo prepara material/envio.js; volver a mandar el mismo es seguro.
 */

const RUTA = '/api/materiales'

const rutaDe = (id) => `${RUTA}/${encodeURIComponent(id)}`

/* Todos los materiales, también los archivados, sin fotos ni historial. */
export async function listarMateriales() {
  const respuesta = await peticion(RUTA)
  return respuesta.data
}

/*
 * Categorías y estados: { categorias, estados }, cada uno una lista de
 * { valor, texto } en el orden en que se muestran.
 */
export async function obtenerOpcionesMaterial() {
  const respuesta = await peticion(`${RUTA}/opciones`)
  return respuesta.data
}

/* Ficha de un material, con sus fotos y su historial. */
export async function obtenerMaterial(id) {
  const respuesta = await peticion(rutaDe(id))
  return respuesta.data
}

/* Alta. El id del envío es el del material. Devuelve su ficha. */
export async function crearMaterial(envio) {
  const respuesta = await peticion(RUTA, { metodo: 'POST', cuerpo: envio })
  return respuesta.data
}

/*
 * Edita, archiva, reactiva o elige la foto principal: "campos" lleva solo lo
 * que cambia. Devuelve { material, sinAplicar }: la ficha como queda y los
 * nombres de los campos que no se han aplicado porque otra persona los cambió
 * después.
 */
export async function cambiarMaterial(id, envio) {
  const respuesta = await peticion(`${rutaDe(id)}/cambios`, {
    metodo: 'POST',
    cuerpo: envio,
  })
  return { material: respuesta.data, sinAplicar: respuesta.sin_aplicar }
}

/* Sube una foto preparada (con prepararFoto). Siempre van a la galería. */
export function subirFotoMaterial(id, foto) {
  return enviarFoto(`${rutaDe(id)}/fotos`, { ...foto, tipo: 'galeria' })
}
