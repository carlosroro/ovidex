import { useMemo } from 'react'
import { listarLotes } from '../api/lotes.js'
import { useListaCompleta } from '../hooks/useListaCompleta.js'
import { porNombre } from '../utilidades/texto.js'
import { LotesContext } from './contexto.js'

/*
 * Guarda en memoria la lista completa de lotes (activos y archivados) y la
 * comparte con las pantallas, igual que CensoProvider con el censo.
 *
 * Es el ÚNICO sitio que sabe de dónde salen los lotes: en la fase 2 se
 * cambiará su interior para leer de la copia local del móvil.
 */
function LotesProvider({ children }) {
  const { lista, estado, recargar, guardar } = useListaCompleta(
    listarLotes,
    porNombre,
  )

  const valor = useMemo(
    () => ({ lotes: lista, estado, recargar, guardarEnLotes: guardar }),
    [lista, estado, recargar, guardar],
  )

  return <LotesContext value={valor}>{children}</LotesContext>
}

export default LotesProvider
