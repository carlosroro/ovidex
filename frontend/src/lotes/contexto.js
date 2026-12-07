import { createContext, useContext } from 'react'

/*
 * Contexto de los lotes: lo rellena <LotesProvider> y lo lee cualquier
 * pantalla con useLotes(). Se exporta también para que las pruebas puedan
 * dar un valor falso sin llamar a la API.
 *
 * Valor:
 * - lotes: lista completa de lotes (activos y archivados), ordenada por
 *   nombre. Vacía hasta que se carga por primera vez.
 * - estado: 'inicial' | 'cargando' | 'listo' | 'error', como en el censo.
 * - recargar(): pide la lista al servidor (la primera vez con "cargando";
 *   después en segundo plano, sin vaciar la lista).
 * - guardarEnLotes(lote): añade o sustituye un lote en la lista (tras
 *   crearlo, editarlo, archivarlo o reactivarlo), sin volver a descargarla.
 *
 * Los recuentos de animales de cada lote NO están aquí: se calculan con
 * recuentosPorLote() a partir del censo, para que cambien en cuanto se
 * mueve un animal.
 */
export const LotesContext = createContext(null)

export function useLotes() {
  const lotes = useContext(LotesContext)

  if (!lotes) {
    throw new Error('useLotes() debe usarse dentro de <LotesProvider>')
  }

  return lotes
}
