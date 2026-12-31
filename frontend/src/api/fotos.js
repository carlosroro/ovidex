import { peticion } from './cliente.js'

/*
 * Llamadas a la API de fotos.
 *
 * Como en animales.js, las pantallas usan estas funciones y nunca llaman a
 * peticion() directamente: en la fase 2 (sin conexión), subirFoto() podrá
 * dejar la foto como pendiente en el móvil sin cambiar las pantallas.
 *
 * Las fotos se ven con <img src={foto.url_miniatura}>: el navegador las pide
 * directamente, con la cookie de sesión, sin pasar por aquí.
 */

// Subir una foto puede tardar más que una petición normal
export const ESPERA_SUBIDA_MS = 60000

/*
 * Sube una foto ya preparada (con prepararFoto) a un animal.
 * - id: UUID generado en el navegador.
 * - tipo: 'cara', 'costado' o 'galeria'.
 * - tomadaEl: "2026-11-28T00:30:00+01:00".
 * - foto y miniatura: Blob JPEG.
 * Devuelve la foto creada, tal como la guarda el servidor.
 */
export function subirFoto(animalId, foto) {
  return enviarFoto(`/api/animales/${encodeURIComponent(animalId)}/fotos`, foto)
}

/*
 * Envía una foto preparada a la ruta de su ficha. La usan subirFoto() y
 * subirFotoMaterial() (en materiales.js); las pantallas, no.
 */
export async function enviarFoto(
  ruta,
  { id, tipo, tomadaEl, foto, miniatura },
) {
  // Formulario multipart, como el de una página web con archivos. Los
  // archivos llevan nombre: sin él, Laravel no los reconoce como archivos.
  const formulario = new FormData()
  formulario.append('id', id)
  formulario.append('tipo', tipo)
  formulario.append('tomada_el', tomadaEl)
  formulario.append('foto', foto, 'foto.jpg')
  formulario.append('miniatura', miniatura, 'miniatura.jpg')

  const respuesta = await peticion(ruta, {
    metodo: 'POST',
    cuerpo: formulario,
    esperaMs: ESPERA_SUBIDA_MS,
  })
  return respuesta.data
}

/* Borra una foto de la galería (las de cara y costado no se borran). */
export async function borrarFoto(id) {
  await peticion(`/api/fotos/${encodeURIComponent(id)}`, { metodo: 'DELETE' })
}
