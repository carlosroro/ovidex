import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import {
  Boxes,
  ChevronDown,
  ChevronRight,
  History,
  RefreshCw,
  TriangleAlert,
} from 'lucide-react'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { useCenso } from '../censo/contexto.js'
import BarraConteo from '../conteos/BarraConteo.jsx'
import { useConteos } from '../conteos/contexto.js'
import {
  numeroDeLotesPrevistos,
  separarLotes,
} from '../conteos/lotesPrevistos.js'
import { totalesDe } from '../conteos/resumen.js'
import TarjetaConteo from '../conteos/TarjetaConteo.jsx'
import { textoLotes } from '../conteos/textos.js'
import { useAlVolverALaApp } from '../hooks/useAlVolverALaApp.js'
import { useLotes } from '../lotes/contexto.js'
import { recuentoDe, recuentosPorLote } from '../lotes/recuentos.js'
import { formatearFechaConDia } from '../utilidades/fechas.js'
import './Conteo.css'

const idCampoAdultos = (loteId) => `conteo-adultos-${loteId}`

/*
 * Conteo de hoy (/rebano/conteo): una tarjeta por lote, con los totales y el
 * botón de guardar siempre a la vista.
 *
 * Tocar los números solo cambia el borrador (en ConteosProvider, para no
 * perderlo al ir a otra pantalla). Nada se guarda hasta pulsar "Guardar".
 */
function Conteo() {
  const { lotes, estado: estadoLotes, recargar: recargarLotes } = useLotes()
  const { animales, estado: estadoCenso, recargar: recargarCenso } = useCenso()
  const {
    dia,
    vigentes,
    estado: estadoConteos,
    recargar: recargarConteos,
    borrador,
    errores,
    guardando,
    cambiar,
    descartar,
    guardar,
  } = useConteos()

  const [verVacios, setVerVacios] = useState(false)
  const [resultado, setResultado] = useState(null)
  const [errorGuardar, setErrorGuardar] = useState(null)
  // true después de un guardado con errores: hay que llevar el foco al primero
  const enfocarError = useRef(false)

  // Al entrar se pide todo: la primera vez con "Cargando…" y las siguientes
  // en segundo plano
  useEffect(() => {
    recargarConteos()
  }, [recargarConteos])

  // El censo y los lotes, también al volver a la app: es con lo que se
  // compara. (De los conteos se encarga ConteosProvider.)
  const recargarRebano = useCallback(() => {
    recargarLotes()
    recargarCenso()
  }, [recargarLotes, recargarCenso])
  useEffect(recargarRebano, [recargarRebano])
  useAlVolverALaApp(recargarRebano)

  const recuentos = useMemo(() => recuentosPorLote(animales), [animales])
  const esperados = (loteId) => recuentoDe(recuentos, loteId).total

  const { previstos, vacios } = separarLotes(lotes, recuentos, vigentes)
  // Un lote archivado mientras se contaba: se sigue viendo hasta guardarlo
  const archivadosSinGuardar = lotes.filter(
    (lote) => lote.estado !== 'activo' && borrador[lote.id],
  )
  const visibles = [...previstos, ...archivadosSinGuardar]

  const idsSinGuardar = Object.keys(borrador)
  const lotesPrevistos = numeroDeLotesPrevistos(previstos, [
    ...vigentes.keys(),
    ...idsSinGuardar,
  ])

  // Lo que se ve en cada lote contado: lo escrito o, si no, lo guardado
  const contados = new Map([...vigentes, ...Object.entries(borrador)])
  const totales = totalesDe(contados.values())

  // Un lote vacío a medio contar no se puede quedar escondido
  const vaciosALaVista =
    verVacios || vacios.some((lote) => borrador[lote.id] !== undefined)

  useEffect(() => {
    if (!enfocarError.current) return
    const primero = [...visibles, ...vacios].find((lote) => errores[lote.id])
    if (!primero) return

    enfocarError.current = false
    const campo = document.getElementById(idCampoAdultos(primero.id))
    campo?.focus()
    // Al centro: si no, podría quedar debajo de la barra fija
    // (jsdom, el navegador simulado de las pruebas, no tiene scrollIntoView)
    campo?.scrollIntoView?.({ block: 'center' })
  })

  function alCambiar(loteId, cambios) {
    setResultado(null)
    setErrorGuardar(null)
    cambiar(loteId, cambios)
  }

  async function alGuardar() {
    setResultado(null)
    setErrorGuardar(null)
    try {
      const guardado = await guardar({ esperados, lotesPrevistos })
      if (guardado === null) {
        enfocarError.current = true
        setErrorGuardar('Revisa los lotes marcados. Lo escrito sigue aquí.')
      } else if (guardado.length > 0) {
        setResultado(guardado)
      }
    } catch (error) {
      setErrorGuardar(
        error.tipo === 'red'
          ? 'No se puede conectar con el servidor. Lo que has contado sigue aquí: comprueba la wifi y que el servidor está encendido, y vuelve a pulsar Guardar.'
          : 'El servidor ha dado un error. Lo que has contado sigue aquí: vuelve a pulsar Guardar.',
      )
    }
  }

  function reintentar() {
    recargarRebano()
    recargarConteos()
  }

  const estados = [estadoLotes, estadoCenso, estadoConteos]
  const listo = estados.every((estado) => estado === 'listo')
  const conError = estados.includes('error')

  const pintarLista = (lista) => (
    <ul className="conteo__lista">
      {lista.map((lote) => (
        <li key={lote.id}>
          <TarjetaConteo
            lote={lote}
            entrada={borrador[lote.id] ?? null}
            vigente={vigentes.get(lote.id) ?? null}
            esperadosCenso={esperados(lote.id)}
            idAdultos={idCampoAdultos(lote.id)}
            dia={dia}
            error={errores[lote.id]}
            alCambiar={(cambios) => alCambiar(lote.id, cambios)}
            alDeshacer={() => {
              setErrorGuardar(null)
              descartar(lote.id)
            }}
          />
        </li>
      ))}
    </ul>
  )

  const sinLote = recuentoDe(recuentos, null).total
  const hayLotes = visibles.length + vacios.length > 0

  return (
    <>
      <CabeceraPantalla
        titulo="Conteo"
        subtitulo={
          formatearFechaConDia(dia) +
          (listo && hayLotes
            ? ` · ${vigentes.size} de ${textoLotes(lotesPrevistos)}`
            : '')
        }
        accion={
          <Boton
            to="/rebano/conteo/historial"
            variante="secundario"
            icono={History}
          >
            Historial
          </Boton>
        }
      />

      {conError && (
        <div className="conteo">
          <Aviso variante="error" titulo="No se puede cargar el conteo">
            Comprueba que estás en la wifi de casa y que el servidor está
            encendido.
          </Aviso>
          <Boton
            variante="secundario"
            icono={RefreshCw}
            bloque
            onClick={reintentar}
          >
            Reintentar
          </Boton>
        </div>
      )}

      {!listo && !conError && (
        <p role="status" className="conteo__cargando">
          Cargando el conteo…
        </p>
      )}

      {listo && !hayLotes && (
        <div className="conteo">
          <EstadoVacio icono={Boxes} titulo="No hay lotes para contar">
            Crea un lote y pon en él los animales que van juntos.
          </EstadoVacio>
          <Boton to="/rebano/lotes" bloque>
            Ir a los lotes
          </Boton>
        </div>
      )}

      {listo && hayLotes && (
        <div
          className={`conteo ${resultado || errorGuardar ? 'conteo--con-mensaje' : ''}`.trim()}
        >
          {sinLote > 0 && (
            <Tarjeta to="/rebano?lote=sin" className="conteo__sin-lote">
              <TriangleAlert size={22} aria-hidden="true" />
              {sinLote === 1
                ? '1 animal sin lote no entra en el conteo'
                : `${sinLote} animales sin lote no entran en el conteo`}
            </Tarjeta>
          )}

          {pintarLista(visibles)}

          {vacios.length > 0 && (
            <>
              <Boton
                variante="secundario"
                icono={vaciosALaVista ? ChevronDown : ChevronRight}
                aria-expanded={vaciosALaVista}
                onClick={() => setVerVacios(!vaciosALaVista)}
              >
                Lotes vacíos ({vacios.length})
              </Boton>
              {vaciosALaVista && pintarLista(vacios)}
            </>
          )}

          <BarraConteo
            totales={totales}
            pendiente={textoPendiente(previstos, contados)}
            sinGuardar={idsSinGuardar.length}
            guardando={guardando}
            alGuardar={alGuardar}
            error={errorGuardar}
            resultado={resultado}
            nombreDe={(id) => lotes.find((lote) => lote.id === id)?.nombre}
            alCerrarResultado={() => setResultado(null)}
          />
        </div>
      )}
    </>
  )
}

/* "Falta 1 lote por contar · Corderos sin contar en 1 lote", o vacío. */
function textoPendiente(previstos, contados) {
  const lotes = previstos.filter((lote) => !contados.has(lote.id)).length
  const corderos = previstos.filter(
    (lote) => lote.cuenta_corderos && contados.get(lote.id)?.corderos === null,
  ).length

  const partes = []
  if (lotes > 0) {
    partes.push(
      `${lotes === 1 ? 'Falta' : 'Faltan'} ${textoLotes(lotes)} por contar`,
    )
  }
  if (corderos > 0) {
    partes.push(`Corderos sin contar en ${textoLotes(corderos)}`)
  }

  return partes.join(' · ')
}

export default Conteo
