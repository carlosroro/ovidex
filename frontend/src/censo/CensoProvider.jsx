import { useMemo } from 'react'
import { listarAnimales } from '../api/animales.js'
import { useListaCompleta } from '../hooks/useListaCompleta.js'
import { CensoContext } from './contexto.js'

// El censo se guarda ordenado por código oficial, como lo envía la API
const porCodigo = (a, b) => a.codigo_oficial.localeCompare(b.codigo_oficial)

/*
 * Guarda en memoria la lista completa del censo y la comparte con las
 * pantallas (Rebaño, el buscador de madre y padre, los lotes…).
 *
 * Es el ÚNICO sitio que sabe de dónde salen los datos del censo. En la fase 2
 * se cambiará su interior para leer de la copia local del móvil (Dexie) en
 * lugar de la API, y las pantallas no tendrán que cambiar.
 *
 * Cómo se carga y se mantiene al día la lista: ver useListaCompleta.
 *
 * Se coloca dentro de las rutas protegidas: al cerrarse la sesión desaparece
 * y, con él, la lista guardada.
 */
function CensoProvider({ children }) {
  const { lista, estado, recargar, guardar } = useListaCompleta(
    listarAnimales,
    porCodigo,
  )

  const valor = useMemo(
    () => ({ animales: lista, estado, recargar, guardarEnCenso: guardar }),
    [lista, estado, recargar, guardar],
  )

  return <CensoContext value={valor}>{children}</CensoContext>
}

export default CensoProvider
