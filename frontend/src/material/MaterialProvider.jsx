import { useCallback, useEffect, useMemo, useState } from 'react'
import { listarMateriales, obtenerOpcionesMaterial } from '../api/materiales.js'
import { useConsulta } from '../hooks/useConsulta.js'
import { useListaCompleta } from '../hooks/useListaCompleta.js'
import { porNombre } from '../utilidades/texto.js'
import { MaterialContext } from './contexto.js'

const SIN_OPCIONES = { categorias: [], estados: [] }

/*
 * Guarda en memoria la lista completa de material y sus opciones (categorías
 * y estados), y las comparte con las pantallas, igual que LotesProvider con
 * los lotes.
 *
 * Es el ÚNICO sitio que sabe de dónde salen: en la fase 2 se cambiará su
 * interior para leer de la copia local del móvil.
 */
function MaterialProvider({ children }) {
  const {
    lista,
    estado,
    recargar: recargarLista,
    guardar,
  } = useListaCompleta(listarMateriales, porNombre)

  // Cuántas veces se ha pedido recargar. Hasta la primera no se piden las
  // opciones (clave null): solo hacen falta en el Almacén.
  const [recargas, setRecargas] = useState(0)
  const {
    datos,
    estado: estadoOpciones,
    recargar: recargarOpciones,
  } = useConsulta(recargas > 0 ? 'opciones' : null, obtenerOpcionesMaterial)

  // La primera vez las pide useConsulta; después, se actualizan aquí
  useEffect(() => {
    if (recargas > 1) recargarOpciones()
  }, [recargas, recargarOpciones])

  // Siempre es la misma función: las pantallas la llaman desde un efecto, y
  // si cambiara volverían a pedirlo todo
  const recargar = useCallback(() => {
    setRecargas((veces) => veces + 1)
    return recargarLista()
  }, [recargarLista])

  const valor = useMemo(
    () => ({
      materiales: lista,
      estado,
      opciones: datos ?? SIN_OPCIONES,
      estadoOpciones,
      recargar,
      guardarEnMaterial: guardar,
    }),
    [lista, estado, datos, estadoOpciones, recargar, guardar],
  )

  return <MaterialContext value={valor}>{children}</MaterialContext>
}

export default MaterialProvider
