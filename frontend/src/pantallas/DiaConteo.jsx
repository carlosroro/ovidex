import { useEffect, useMemo, useState } from 'react'
import {
  ChevronRight,
  ClipboardList,
  ClockAlert,
  Pencil,
  RefreshCw,
} from 'lucide-react'
import { useLocation, useParams } from 'react-router'
import { obtenerConteosDelDia } from '../api/conteos.js'
import { useCenso } from '../censo/contexto.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { useConteos } from '../conteos/contexto.js'
import HojaCorregir from '../conteos/HojaCorregir.jsx'
import ResultadoConteo from '../conteos/ResultadoConteo.jsx'
import ResultadoDia from '../conteos/ResultadoDia.jsx'
import ResultadoGuardado from '../conteos/ResultadoGuardado.jsx'
import { diferenciaDe, resumenDelDia } from '../conteos/resumen.js'
import { textoContado, textoCorderos } from '../conteos/textos.js'
import TotalesConteo from '../conteos/TotalesConteo.jsx'
import { conteosPorLote } from '../conteos/vigente.js'
import { useConsulta } from '../hooks/useConsulta.js'
import { useLotes } from '../lotes/contexto.js'
import { recuentoDe, recuentosPorLote } from '../lotes/recuentos.js'
import {
  esFecha,
  fechaDeHoy,
  formatearFecha,
  formatearFechaConDia,
  formatearHora,
  textoHace,
} from '../utilidades/fechas.js'
import './DiaConteo.css'

/*
 * Detalle de un día del historial (/rebano/conteo/historial/:fecha): los
 * totales y, por lote, el conteo que vale, los que ha sustituido y "Corregir".
 */
function DiaConteo() {
  const { fecha } = useParams()
  const { state } = useLocation()
  const { animales, estado: estadoCenso, recargar: recargarCenso } = useCenso()
  const { lotes, recargar: recargarLotes } = useLotes()
  const { recargar: recargarHoy } = useConteos()

  // Con una fecha que no existe no se pregunta nada
  const valida = esFecha(fecha)
  const { datos, estado, recargar, reintentar } = useConsulta(
    valida ? fecha : null,
    obtenerConteosDelDia,
  )
  const [corrigiendo, setCorrigiendo] = useState(null)
  const [resultado, setResultado] = useState(null)

  // Los lotes dicen si cuentan corderos; el censo solo hace falta hoy
  const esHoy = fecha === fechaDeHoy()
  useEffect(() => {
    recargarLotes()
    if (esHoy) recargarCenso()
  }, [recargarLotes, recargarCenso, esHoy])

  const porLote = useMemo(() => conteosPorLote(datos ?? []), [datos])
  const recuentos = useMemo(() => recuentosPorLote(animales), [animales])
  const resumen = resumenDelDia(porLote.map(({ vigente }) => vigente))

  const cuentaCorderos = (conteo) =>
    lotes.find((lote) => lote.id === conteo.lote.id)?.cuenta_corderos ?? false

  function actualizar() {
    recargar()
    // La pantalla de conteo también tiene los de hoy
    if (esHoy) recargarHoy()
  }

  const historial = `/rebano/conteo/historial${state?.historial ?? ''}`
  const vacio = !valida || (estado === 'listo' && porLote.length === 0)

  return (
    <>
      <CabeceraPantalla
        titulo={valida ? formatearFechaConDia(fecha) : 'Conteo'}
        subtitulo={valida ? `Conteo · ${textoHace(fecha)}` : undefined}
        volverA={historial}
        textoVolver="Historial"
      />

      <div className="dia-conteo">
        {vacio && (
          <>
            <EstadoVacio
              icono={ClipboardList}
              titulo="Ese día no hay conteos"
            />
            <Boton to={historial} bloque>
              Ir al historial
            </Boton>
          </>
        )}

        {valida && estado === 'cargando' && (
          <p role="status" className="dia-conteo__cargando">
            Cargando el conteo…
          </p>
        )}

        {estado === 'error' && (
          <>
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
          </>
        )}

        {/* Siempre en la página, para que el lector de pantalla lo anuncie */}
        <div aria-live="polite" className="dia-conteo__aviso">
          {resultado && (
            <ResultadoGuardado
              titulo={`Corregido el conteo del ${formatearFecha(fecha)}`}
              resultado={[resultado]}
              nombreDe={() => resultado.vigente.lote.nombre}
              alCerrar={() => setResultado(null)}
            />
          )}
        </div>

        {porLote.length > 0 && (
          <>
            <Tarjeta className="dia-conteo__resumen">
              <TotalesConteo totales={resumen} />
              <ResultadoDia resumen={resumen} />
              {resumen.incompleto && (
                <p className="dia-conteo__detalle">
                  {resumen.previstos - resumen.contados === 1
                    ? 'Faltó 1 lote por contar.'
                    : `Faltaron ${resumen.previstos - resumen.contados} lotes por contar.`}
                </p>
              )}
            </Tarjeta>

            <ul className="dia-conteo__lotes">
              {porLote.map(({ vigente, sustituidos }) => (
                <li key={vigente.lote.id}>
                  <LoteContado
                    conteo={vigente}
                    sustituidos={sustituidos}
                    cuentaCorderos={cuentaCorderos(vigente)}
                    // Hoy se compara con el censo: sin él no se puede corregir
                    sePuedeCorregir={!esHoy || estadoCenso === 'listo'}
                    alCorregir={() => {
                      setResultado(null)
                      setCorrigiendo(vigente)
                    }}
                  />
                </li>
              ))}
            </ul>
          </>
        )}
      </div>

      {corrigiendo && (
        <HojaCorregir
          conteo={corrigiendo}
          conCorderos={
            cuentaCorderos(corrigiendo) || corrigiendo.corderos !== null
          }
          esperadosCenso={recuentoDe(recuentos, corrigiendo.lote.id).total}
          alCerrar={({ quizaGuardado }) => {
            setCorrigiendo(null)
            if (quizaGuardado) actualizar()
          }}
          alGuardar={(guardado) => {
            setCorrigiendo(null)
            setResultado(guardado)
            actualizar()
          }}
        />
      )}
    </>
  )
}

/* Tarjeta de un lote contado ese día. */
function LoteContado({
  conteo,
  sustituidos,
  cuentaCorderos,
  sePuedeCorregir,
  alCorregir,
}) {
  const { lote, adultos, adultos_esperados, corderos } = conteo

  return (
    <Tarjeta role="group" aria-label={lote.nombre} className="dia-conteo__lote">
      <div className="dia-conteo__cabecera">
        <h2>{lote.nombre}</h2>
        <ResultadoConteo diferencia={diferenciaDe(conteo)} />
      </div>
      <div>
        <p>
          {adultos} contados · {adultos_esperados} en el censo
        </p>
        {corderos !== null && <p>{textoCorderos(corderos)} · Sin comparar</p>}
        {corderos === null && cuentaCorderos && <p>Corderos sin contar</p>}
        <Autor conteo={conteo} />
      </div>

      {sustituidos.length > 0 && (
        <details className="dia-conteo__sustituidos">
          <summary>
            <ChevronRight size={20} aria-hidden="true" />
            {sustituidos.length === 1
              ? '1 conteo sustituido'
              : `${sustituidos.length} conteos sustituidos`}
          </summary>
          <ul>
            {sustituidos.map((anterior) => (
              <li key={anterior.id}>
                {textoContado(anterior)}
                <Autor conteo={anterior} />
              </li>
            ))}
          </ul>
        </details>
      )}

      <Boton
        variante="secundario"
        icono={Pencil}
        bloque
        disabled={!sePuedeCorregir}
        onClick={alCorregir}
      >
        Corregir <span className="solo-lectores">{lote.nombre}</span>
      </Boton>
    </Tarjeta>
  )
}

/* Quién contó y cuándo, con la marca si la hora del móvil iba adelantada. */
function Autor({ conteo }) {
  const { creado_por, fecha, contado_el, ordenado_el, hora_adelantada } = conteo

  return (
    <>
      <p className="dia-conteo__detalle">
        {creado_por?.nombre ?? 'Sin autor'}, {momento(ordenado_el, fecha)}
      </p>
      {hora_adelantada && (
        <p className="dia-conteo__adelantada">
          <ClockAlert size={18} aria-hidden="true" />
          Hora del móvil adelantada: marcaba {momento(contado_el, fecha)} y se
          ha usado {momento(ordenado_el, fecha)}
        </p>
      )}
    </>
  )
}

/* "20:10" o, si no fue ese mismo día (una corrección), "11/01/2026 20:10". */
function momento(texto, fecha) {
  const hora = formatearHora(texto)
  return fechaDeHoy(new Date(texto)) === fecha
    ? hora
    : `${formatearFecha(texto)} ${hora}`
}

export default DiaConteo
