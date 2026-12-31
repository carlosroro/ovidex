import { useCallback, useEffect, useRef } from 'react'
import { obtenerAnimal } from '../api/animales.js'
import { subirFoto } from '../api/fotos.js'
import { useCenso } from '../censo/contexto.js'
import { useColaFotos } from './useColaFotos.js'

/*
 * Cola de subida de fotos de un ANIMAL. La usan su ficha y el recorrido
 * "Ovejas sin fotos". La cola está en useColaFotos; aquí, solo lo que es
 * propio de los animales.
 *
 * - animalId: animal al que se suben las fotos.
 * - alActualizar(animal): recibe la ficha recargada del servidor después de
 *   cada subida (con las fotos ya colocadas: por ejemplo, la cara anterior
 *   ya pasada a la galería). Así la regla de sustitución vive solo en el
 *   servidor.
 *
 * Devuelve lo mismo que useColaFotos y además:
 * - recargar(): vuelve a pedir la ficha (por ejemplo, tras borrar una foto).
 */
export function useSubidasFotos(animalId, alActualizar) {
  const { guardarEnCenso } = useCenso()

  // La última versión de alActualizar, sin tener que recrear las funciones
  const alActualizarActual = useRef(alActualizar)
  useEffect(() => {
    alActualizarActual.current = alActualizar
  })

  /*
   * Pide la ficha al servidor y la reparte: a la pantalla (alActualizar) y
   * al censo de Rebaño (con los indicadores de fotos ya actualizados). Al
   * censo no se le pasa la lista de fotos: no la necesita.
   */
  const recargar = useCallback(async () => {
    try {
      const animal = await obtenerAnimal(animalId)
      const sinFotos = { ...animal }
      delete sinFotos.fotos
      guardarEnCenso(sinFotos)
      alActualizarActual.current?.(animal)
    } catch {
      // Si falla, la foto ya está en el servidor: se verá en la próxima carga
    }
  }, [animalId, guardarEnCenso])

  const cola = useColaFotos({
    subir: (foto) => subirFoto(animalId, foto),
    recargar,
  })

  return { ...cola, recargar }
}
