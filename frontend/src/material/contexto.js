import { createContext, useContext } from 'react'

/*
 * Contexto del material: lo rellena <MaterialProvider> y lo lee cualquier
 * pantalla con useMaterial(). Se exporta también para que las pruebas puedan
 * dar un valor falso sin llamar a la API.
 *
 * Valor:
 * - materiales: lista completa (también los archivados), ordenada por
 *   nombre. Vacía hasta que se carga por primera vez.
 * - estado: 'inicial' | 'cargando' | 'listo' | 'error', como en el censo.
 * - opciones: { categorias, estados }, cada una una lista de
 *   { valor, texto } que viene de la API. Vacías mientras no llegan.
 * - estadoOpciones: 'cargando' | 'listo' | 'error'.
 * - recargar(): pide la lista y las opciones (la primera vez con "cargando";
 *   después en segundo plano, sin vaciar nada).
 * - guardarEnMaterial(material): añade o sustituye un material en la lista
 *   (tras crearlo o cambiarlo), sin volver a descargarla.
 */
export const MaterialContext = createContext(null)

export function useMaterial() {
  const material = useContext(MaterialContext)

  if (!material) {
    throw new Error('useMaterial() debe usarse dentro de <MaterialProvider>')
  }

  return material
}
