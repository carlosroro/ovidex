import { useMemo } from 'react'
import {
  ChevronLeft,
  ChevronRight,
  ClipboardList,
  RefreshCw,
} from 'lucide-react'
import { useLocation, useSearchParams } from 'react-router'
import { listarConteos } from '../api/conteos.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { agruparPorDia, puntosDelPeriodo } from '../conteos/dias.js'
import GraficoConteos from '../conteos/GraficoConteos.jsx'
import {
  finAnterior,
  finSiguiente,
  leerPeriodo,
  parametrosDe,
  PERIODOS,
} from '../conteos/periodo.js'
import ResultadoDia from '../conteos/ResultadoDia.jsx'
import TotalesConteo from '../conteos/TotalesConteo.jsx'
import { useConsulta } from '../hooks/useConsulta.js'
import {
  fechaDeHoy,
  formatearFecha,
  formatearFechaConDia,
} from '../utilidades/fechas.js'
import './HistorialConteos.css'

// La clave de la consulta es "desde/hasta"
const pedirPeriodo = (clave) => listarConteos(...clave.split('/'))

/*
 * Historial de conteos (/rebano/conteo/historial): gráfico y lista de días
 * del periodo elegido. Una sola petición da los datos de los dos, y la lista
 * tiene en texto todo lo que dibuja el gráfico.
 */
function HistorialConteos() {
  const [parametros, setParametros] = useSearchParams()
  const { search } = useLocation()

  const hoy = fechaDeHoy()
  const periodo = leerPeriodo(parametros, hoy)
  const { valor, desde, hasta, esActual } = periodo

  const { datos, estado, reintentar } = useConsulta(
    `${desde}/${hasta}`,
    pedirPeriodo,
  )
  const dias = useMemo(() => agruparPorDia(datos ?? []), [datos])
  const puntos = useMemo(
    () => puntosDelPeriodo(dias, { desde, hasta }),
    [dias, desde, hasta],
  )

  // replace: "atrás" sale del historial en vez de recorrer los periodos
  const irA = (nuevoValor, fin) =>
    setParametros(parametrosDe(nuevoValor, fin, hoy), { replace: true })

  return (
    <>
      <CabeceraPantalla
        titulo="Historial"
        volverA="/rebano/conteo"
        textoVolver="Conteo"
      />

      <div className="historial-conteos">
        <GrupoOpciones
          leyenda="Periodo"
          opciones={PERIODOS}
          valor={valor}
          alCambiar={(nuevo) => irA(nuevo, hasta)}
        />
        <p className="historial-conteos__fechas" aria-live="polite">
          {formatearFecha(desde)} – {formatearFecha(hasta)}
        </p>
        <div className="historial-conteos__mover">
          <Boton
            variante="secundario"
            icono={ChevronLeft}
            onClick={() => irA(valor, finAnterior(periodo))}
          >
            Anterior
          </Boton>
          <Boton
            variante="secundario"
            icono={ChevronRight}
            disabled={esActual}
            onClick={() => irA(valor, finSiguiente(periodo, hoy))}
          >
            Siguiente
          </Boton>
        </div>

        {estado === 'cargando' && (
          <p role="status" className="historial-conteos__cargando">
            Cargando el historial…
          </p>
        )}

        {estado === 'error' && (
          <>
            <Aviso variante="error" titulo="No se puede cargar el historial">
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

        {estado === 'listo' && dias.length === 0 && (
          <EstadoVacio icono={ClipboardList} titulo="No hay conteos">
            En estas fechas no se ha contado ningún lote.
          </EstadoVacio>
        )}

        {estado === 'listo' && dias.length > 0 && (
          <>
            <GraficoConteos puntos={puntos} />
            <h2>Días</h2>
            <ul className="historial-conteos__dias">
              {dias.map(({ fecha, resumen }) => (
                <li key={fecha}>
                  <Tarjeta
                    to={`/rebano/conteo/historial/${fecha}`}
                    // Para que "Historial" vuelva a este mismo periodo
                    state={{ historial: search }}
                    className="historial-conteos__dia"
                  >
                    <span className="historial-conteos__fecha">
                      {formatearFechaConDia(fecha)}
                    </span>
                    <TotalesConteo totales={resumen} />
                    <ResultadoDia resumen={resumen} />
                  </Tarjeta>
                </li>
              ))}
            </ul>
          </>
        )}
      </div>
    </>
  )
}

export default HistorialConteos
