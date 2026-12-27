import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import { formatearFecha } from '../utilidades/fechas.js'
import ResultadoConteo from './ResultadoConteo.jsx'
import { diferenciaDe } from './resumen.js'
import { textoContado, textoLotes } from './textos.js'
import './ResultadoGuardado.css'

/*
 * Aviso de lo que se ha guardado: cada lote con su número y su diferencia.
 * - resultado: lo que devuelve guardar() de useConteos().
 * - titulo: por defecto, "Guardado: 2 lotes".
 * - nombreDe(loteId): nombre de un lote.
 *
 * Sin role propio: lo anuncia una zona "aria-live" de quien lo usa, que está
 * siempre en la página (una zona que aparece ya con texto puede no leerse).
 */
function ResultadoGuardado({ titulo, resultado, nombreDe, alCerrar }) {
  // Solo de los que valen: de los demás, la API devuelve el de otra persona
  const adelantados = resultado.filter(
    ({ valeOtro, vigente }) => !valeOtro && vigente.hora_adelantada,
  )
  const enOtroDia = adelantados.find(
    ({ enviado, vigente }) => enviado.fecha !== vigente.fecha,
  )

  return (
    <Aviso
      variante="correcto"
      role={undefined}
      className="resultado-guardado"
      titulo={titulo ?? `Guardado: ${textoLotes(resultado.length)}`}
    >
      <ul className="resultado-guardado__lista">
        {resultado.map(({ loteId, enviado, vigente, valeOtro }) => (
          <li key={loteId}>
            <span>
              <strong>{nombreDe(loteId)}</strong>: {textoContado(enviado)}
            </span>
            <ResultadoConteo
              // Lo guardado por el servidor, salvo que valga el de otra persona
              diferencia={diferenciaDe(valeOtro ? enviado : vigente)}
              pequena
            />
            {valeOtro && (
              <span className="resultado-guardado__nota">
                Vale el conteo de {vigente.creado_por?.nombre ?? 'otra persona'}
                , hecho más tarde: {textoContado(vigente)}
              </span>
            )}
          </li>
        ))}
        {adelantados.length > 0 && (
          <li className="resultado-guardado__nota">
            La hora de este móvil está adelantada: revísala.
            {enOtroDia &&
              ` Se ha guardado en el día ${formatearFecha(enOtroDia.vigente.fecha)}.`}
          </li>
        )}
      </ul>
      <Boton variante="secundario" bloque onClick={alCerrar}>
        Entendido
      </Boton>
    </Aviso>
  )
}

export default ResultadoGuardado
