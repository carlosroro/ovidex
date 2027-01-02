import { useRef } from 'react'
import { camposDistintos, pudoGuardarse } from './cambios.js'

/*
 * Guardar la edición de una ficha enviando solo lo que ha cambiado. Lo usan
 * los formularios de animal, de lote y de corregir una baja. (Material tiene
 * el suyo, useGuardarMaterial, porque además lleva un historial.)
 *
 * - juntos: campos que se envían siempre a la vez (ver camposDistintos).
 *
 * Devuelve una función guardarCambios(antes, ahora, enviar):
 * - antes y ahora: los datos de la ficha que se cargó y los del formulario,
 *   preparados los dos con la misma función.
 * - enviar: recibe los campos cambiados y llama a la API.
 * Devuelve la ficha guardada, o null si no había nada que cambiar (entonces
 * no llama a la API). Si falla, lanza el error; se puede volver a llamar.
 */
export function useGuardarCambios(juntos = []) {
  // Campos de los envíos que quizá llegaron. Con useRef se recuerdan entre un
  // intento y otro sin volver a pintar la pantalla
  const enDuda = useRef({})

  return async function guardarCambios(antes, ahora, enviar) {
    const cambios = camposDistintos(antes, ahora, {
      enDuda: enDuda.current,
      juntos,
    })
    if (Object.keys(cambios).length === 0) return null

    try {
      return await enviar(cambios)
    } catch (error) {
      if (pudoGuardarse(error)) {
        enDuda.current = { ...enDuda.current, ...cambios }
      }
      throw error
    }
  }
}
