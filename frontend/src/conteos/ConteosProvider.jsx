import { useCallback, useMemo, useRef, useState } from 'react'
import { guardarConteos, obtenerConteosDelDia } from '../api/conteos.js'
import { useAlVolverALaApp } from '../hooks/useAlVolverALaApp.js'
import { useListaCompleta } from '../hooks/useListaCompleta.js'
import { fechaDeHoy } from '../utilidades/fechas.js'
import { cambiarEntrada, conteoParaEnviar } from './borrador.js'
import { ConteosContext } from './contexto.js'
import { vigentesPorLote } from './vigente.js'

// Fuera del componente, para que no cambien en cada pintado
const cargarHoy = () => obtenerConteosDelDia(fechaDeHoy())
const sinOrden = () => 0

const FALTAN_ADULTOS = 'Escribe el número de adultos'

/*
 * Guarda en memoria los conteos de hoy y el borrador (lo contado sin
 * guardar), para no perderlo al ir a otra pantalla. Al estar dentro de
 * <RutaProtegida>, al cerrar la sesión se olvida.
 *
 * Es el ÚNICO sitio que sabe de dónde salen y adónde van los conteos: en la
 * fase 2 se cambiará su interior para usar la copia local del móvil.
 */
function ConteosProvider({ children }) {
  const {
    lista,
    estado,
    recargar: recargarLista,
    guardar: guardarEnLista,
  } = useListaCompleta(cargarHoy, sinOrden)

  const [dia, setDia] = useState(fechaDeHoy)
  const [borrador, setBorrador] = useState({})
  const [errores, setErrores] = useState({})
  const [guardando, setGuardando] = useState(false)

  // El borrador más reciente, también dentro de un guardado en marcha
  // (el estado de React que ve esa función es el de cuando empezó)
  const borradorActual = useRef(borrador)
  const enCurso = useRef(false)

  // Solo los de hoy: tras la medianoche, la lista puede tener aún los de ayer
  const vigentes = useMemo(
    () => vigentesPorLote(lista.filter((conteo) => conteo.fecha === dia)),
    [lista, dia],
  )

  const recargar = useCallback(() => {
    setDia(fechaDeHoy())
    return recargarLista()
  }, [recargarLista])

  // Al volver a la app, solo si ya se había entrado en el conteo
  const alVolver = useCallback(() => {
    if (estado !== 'inicial') recargar()
  }, [estado, recargar])
  useAlVolverALaApp(alVolver)

  const cambiarBorrador = useCallback((nuevo) => {
    borradorActual.current = nuevo
    setBorrador(nuevo)
  }, [])

  // Pone la entrada de un lote, o la quita si es null
  const ponerEntrada = useCallback(
    (loteId, entrada) => {
      const { [loteId]: _anterior, ...resto } = borradorActual.current
      cambiarBorrador(entrada ? { ...resto, [loteId]: entrada } : resto)
      // El error era del número anterior
      setErrores(({ [loteId]: _error, ...otros }) => otros)
    },
    [cambiarBorrador],
  )

  const cambiar = useCallback(
    (loteId, cambios) => {
      ponerEntrada(
        loteId,
        cambiarEntrada(
          borradorActual.current[loteId] ?? null,
          cambios,
          vigentes.get(loteId) ?? null,
        ),
      )
    },
    [ponerEntrada, vigentes],
  )

  const descartar = useCallback(
    (loteId) => {
      const seIntentoEnviar = borradorActual.current[loteId]?.envio
      ponerEntrada(loteId, null)
      // Quizá llegó al servidor aunque no llegara la respuesta: se pregunta,
      // para no mostrar como "sin contar" un lote que está guardado
      if (seIntentoEnviar) recargar()
    },
    [ponerEntrada, recargar],
  )

  const guardar = useCallback(
    async ({ esperados, lotesPrevistos }) => {
      const entradas = Object.entries(borradorActual.current)
      // Un segundo toque mientras se guarda no envía nada
      if (enCurso.current || entradas.length === 0) return []

      const sinAdultos = entradas.filter(([, e]) => e.adultos === null)
      if (sinAdultos.length > 0) {
        setErrores(
          Object.fromEntries(sinAdultos.map(([id]) => [id, FALTAN_ADULTOS])),
        )
        return null
      }

      const envios = entradas.map(([loteId, entrada]) =>
        conteoParaEnviar(loteId, entrada, {
          esperadosCenso: esperados(loteId),
          lotesPrevistos,
        }),
      )

      // Se apunta lo que se envía ANTES de enviarlo: si no llega la
      // respuesta, el reintento manda lo mismo
      cambiarBorrador(
        Object.fromEntries(
          entradas.map(([loteId, entrada], i) => [
            loteId,
            { ...entrada, envio: envios[i] },
          ]),
        ),
      )
      setErrores({})
      enCurso.current = true
      setGuardando(true)

      try {
        const nuevos = await guardarConteos(envios)
        guardarEnLista(nuevos)

        // Se quita lo guardado, salvo lo que se haya cambiado mientras tanto
        const enviados = new Set(envios.map((envio) => envio.id))
        cambiarBorrador(
          Object.fromEntries(
            Object.entries(borradorActual.current).filter(
              ([, entrada]) => !enviados.has(entrada.id),
            ),
          ),
        )

        // Si ha pasado la medianoche, la pantalla pasa al día nuevo
        if (fechaDeHoy() !== dia) recargar()

        return envios.map((enviado) => {
          const vigente = nuevos.find((c) => c.lote.id === enviado.lote_id)
          return {
            loteId: enviado.lote_id,
            enviado,
            vigente,
            valeOtro: vigente.id !== enviado.id,
          }
        })
      } catch (error) {
        const porLote = erroresPorLote(error, envios)
        if (!porLote) throw error

        setErrores(porLote)
        return null
      } finally {
        enCurso.current = false
        setGuardando(false)
      }
    },
    [cambiarBorrador, guardarEnLista, recargar, dia],
  )

  const valor = useMemo(
    () => ({
      dia,
      vigentes,
      estado,
      recargar,
      borrador,
      errores,
      guardando,
      cambiar,
      descartar,
      guardar,
    }),
    [
      dia,
      vigentes,
      estado,
      recargar,
      borrador,
      errores,
      guardando,
      cambiar,
      descartar,
      guardar,
    ],
  )

  return <ConteosContext value={valor}>{children}</ConteosContext>
}

/*
 * Errores de validación (422) por lote. La API indica la posición en la lista
 * enviada: "conteos.1.adultos" es el segundo. Devuelve null si el error no es
 * de ningún lote.
 */
function erroresPorLote(error, envios) {
  if (error.estado !== 422) return null

  const porLote = {}
  for (const [campo, mensajes] of Object.entries(error.datos?.errors ?? {})) {
    const envio = envios[/^conteos\.(\d+)(\.|$)/.exec(campo)?.[1]]
    if (envio) porLote[envio.lote_id] ??= mensajes[0]
  }

  return Object.keys(porLote).length > 0 ? porLote : null
}

export default ConteosProvider
