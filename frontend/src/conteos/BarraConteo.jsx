import { Save } from 'lucide-react'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import ResultadoGuardado from './ResultadoGuardado.jsx'
import { textoLotes } from './textos.js'
import TotalesConteo from './TotalesConteo.jsx'
import './BarraConteo.css'

/*
 * Barra fija del conteo: totales, botón de guardar y, encima, el resultado
 * del último guardado o el error. Está siempre a la vista.
 * - totales: lo que devuelve totalesDe().
 * - pendiente: lo que falta por contar, en texto (vacío si nada).
 * - sinGuardar: número de lotes que se van a guardar.
 */
function BarraConteo({
  totales,
  pendiente,
  sinGuardar,
  guardando,
  alGuardar,
  error,
  resultado,
  nombreDe,
  alCerrarResultado,
}) {
  let textoBoton = 'Nada que guardar'
  if (guardando) textoBoton = 'Guardando…'
  else if (sinGuardar > 0) textoBoton = `Guardar ${textoLotes(sinGuardar)}`

  return (
    <div className="barra-conteo">
      <div className="barra-conteo__interior">
        <div aria-live="polite">
          {resultado && (
            <ResultadoGuardado
              resultado={resultado}
              nombreDe={nombreDe}
              alCerrar={alCerrarResultado}
            />
          )}
        </div>
        {error && (
          <Aviso variante="error" titulo="No se ha podido guardar">
            {error}
          </Aviso>
        )}
        {/* Aquí, 0 hasta que se cuente: es una suma en marcha */}
        <TotalesConteo totales={{ ...totales, corderosContados: true }} />
        {pendiente && <p className="barra-conteo__pendiente">{pendiente}</p>}
        <Boton
          icono={Save}
          bloque
          onClick={alGuardar}
          disabled={guardando || sinGuardar === 0}
        >
          {textoBoton}
        </Boton>
      </div>
    </div>
  )
}

export default BarraConteo
