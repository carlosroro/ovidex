import { useRef, useState } from 'react'
import {
  cambiarMaterial,
  crearMaterial,
  obtenerMaterial,
} from '../api/materiales.js'
import { nuevoUuid } from '../utilidades/uuid.js'
import {
  altaYaGuardada,
  camposCambiados,
  camposDelAlta,
  prepararEnvio,
  pudoGuardarse,
} from './envio.js'

/*
 * Guardar un material (desde el formulario o desde su ficha) sin duplicarlo ni
 * perder nada, aunque una respuesta no llegue. Recuerda lo que se ha intentado
 * mientras la pantalla está abierta.
 *
 * - id: el del material, o null en un alta (entonces se genera uno, y todos
 *   los intentos llevan el mismo).
 *
 * Devuelve { id, guardar }. guardar(campos, original) devuelve:
 * - { material, sinAplicar }, con la ficha guardada; o
 * - null si no había nada que cambiar.
 * Si falla, lanza el ErrorApi; se puede volver a llamar.
 *
 * original: { campos, ultimoCambio } de la ficha que se está editando, o null
 * en un alta.
 */
export function useGuardarMaterial(id) {
  const [idMaterial] = useState(() => id ?? nuevoUuid())

  // useRef: guardan un valor entre intentos sin volver a pintar.
  // El último envío que quizá llegó, y todos los campos enviados así
  const anterior = useRef(null)
  const enDuda = useRef({})
  // Un alta que sí había llegado: desde ahí, lo demás son cambios sobre ella
  const alta = useRef(null)

  async function enviar(funcion, envio) {
    try {
      const respuesta = await funcion(envio)
      // Ya se sabe cómo está en el servidor: lo anterior no cuenta. Si se
      // recordara, archivar, reactivar y archivar otra vez repetiría el
      // primer envío y el servidor lo tomaría por un reenvío
      anterior.current = null
      enDuda.current = {}
      return respuesta
    } catch (error) {
      if (pudoGuardarse(error)) {
        anterior.current = envio
        enDuda.current = { ...enDuda.current, ...envio.campos }
      }
      throw error
    }
  }

  async function cambiar(campos, base) {
    const cambios = camposCambiados(base.campos, campos, enDuda.current)
    if (Object.keys(cambios).length === 0) return null

    return enviar(
      (envio) => cambiarMaterial(idMaterial, envio),
      prepararEnvio(cambios, {
        anterior: anterior.current,
        ultimoCambio: base.ultimoCambio,
      }),
    )
  }

  async function crear(campos) {
    try {
      const material = await enviar(
        crearMaterial,
        prepararEnvio(campos, { anterior: anterior.current, id: idMaterial }),
      )
      return { material, sinAplicar: [] }
    } catch (error) {
      if (!altaYaGuardada(error)) throw error
    }

    // Un intento anterior sí llegó, con otros datos: se envía lo corregido
    // después como un cambio
    const ficha = await obtenerMaterial(idMaterial)
    alta.current = {
      campos: camposDelAlta(ficha),
      ultimoCambio: ficha.ultimo_cambio_el,
    }
    anterior.current = null
    enDuda.current = {}

    return (
      (await cambiar(campos, alta.current)) ?? {
        material: ficha,
        sinAplicar: [],
      }
    )
  }

  return {
    id: idMaterial,
    guardar(campos, original) {
      const base = original ?? alta.current
      return base ? cambiar(campos, base) : crear(campos)
    },
  }
}
