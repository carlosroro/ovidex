import { useCallback, useMemo, useRef, useState } from 'react'

/*
 * Guarda en memoria una lista completa que se pide al servidor (el censo,
 * los lotes…) y la mantiene al día. Lo usan CensoProvider,
 * LotesProvider y MaterialProvider.
 *
 * - cargar(): función que pide la lista completa (por ejemplo listarLotes).
 * - ordenar(a, b): orden en que se guarda la lista.
 * Las dos deben ser siempre la misma función (definida fuera del
 * componente), para que recargar y guardar no cambien en cada pintado.
 *
 * Devuelve:
 * - lista: vacía hasta que se carga por primera vez.
 * - estado: 'inicial' (aún no se ha pedido) | 'cargando' (primera carga) |
 *   'listo' | 'error' (la primera carga falló).
 * - recargar(): pide la lista. La primera vez pasa por 'cargando'; después
 *   se actualiza en segundo plano, sin vaciar la lista.
 * - guardar(elemento | lista): añade o sustituye uno o varios elementos
 *   (por su id) sin volver a descargar la lista.
 */
export function useListaCompleta(cargar, ordenar) {
  const [lista, setLista] = useState([])
  const [estado, setEstado] = useState('inicial')

  // Número de la última petición lanzada. Si llega la respuesta de una
  // petición más antigua (o anterior a un guardar), se descarta, para que
  // unos datos viejos no pisen otros más nuevos.
  const ultimaPeticion = useRef(0)

  // ¿Se ha cargado ya la lista alguna vez? ¿Hay una petición en curso?
  // (useRef: guardan un valor sin volver a pintar al cambiarlo)
  const cargada = useRef(false)
  const enCurso = useRef(false)

  const recargar = useCallback(async () => {
    const numero = ++ultimaPeticion.current
    enCurso.current = true

    // Solo la primera vez se muestra "cargando"; después la lista sigue
    // visible mientras se actualiza
    if (!cargada.current) setEstado('cargando')

    try {
      const nueva = await cargar()
      if (numero !== ultimaPeticion.current) return

      cargada.current = true
      setLista(nueva)
      setEstado('listo')
    } catch {
      if (numero !== ultimaPeticion.current) return

      // Si ya había lista, se conserva: mejor datos de hace un rato que
      // una pantalla vacía. Si no había, se muestra el error.
      // (Un 401 lo gestiona el cliente de API: lleva al login.)
      if (!cargada.current) setEstado('error')
    } finally {
      if (numero === ultimaPeticion.current) enCurso.current = false
    }
  }, [cargar])

  const guardar = useCallback(
    (elementos) => {
      const nuevos = Array.isArray(elementos) ? elementos : [elementos]
      const ids = new Set(nuevos.map((elemento) => elemento.id))

      setLista((actual) =>
        [...actual.filter((otro) => !ids.has(otro.id)), ...nuevos].sort(
          ordenar,
        ),
      )

      // Una petición que ya estuviera en curso traería la lista de antes de
      // este cambio. Se lanza otra, que la sustituye y ya lo incluye.
      if (enCurso.current) recargar()
    },
    [recargar, ordenar],
  )

  return useMemo(
    () => ({ lista, estado, recargar, guardar }),
    [lista, estado, recargar, guardar],
  )
}
