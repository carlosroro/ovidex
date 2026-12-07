import { useMemo } from 'react'
import { listarLotes } from '../api/lotes.js'
import { useListaCompleta } from '../hooks/useListaCompleta.js'
import { LotesContext } from './contexto.js'

/*
 * Orden por nombre, como en castellano: sin distinguir mayúsculas ni tildes
 * ("sensitivity: base") y con los números en su orden natural
 * ("Lote 2" antes que "Lote 10").
 */
const comparador = new Intl.Collator('es', {
  sensitivity: 'base',
  numeric: true,
})
const porNombre = (a, b) => comparador.compare(a.nombre, b.nombre)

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
