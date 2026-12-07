import { FolderInput } from 'lucide-react'
import Boton from '../componentes/Boton.jsx'
import './BarraSeleccion.css'

const textoSeleccionados = (n) =>
  `${n} ${n === 1 ? 'seleccionado' : 'seleccionados'}`

/*
 * Barra fija del modo Seleccionar, encima de la navegación inferior.
 * - cantidad: animales seleccionados (también los que no se ven).
 * - ocultos: cuántos de ellos no se ven con la búsqueda y filtros actuales.
 * - alMover: abre la hoja para elegir el lote. Desactivado con 0.
 * - alCancelar: sale del modo y vacía la selección.
 *
 * El contador es role="status": el lector de pantalla lo anuncia cada vez
 * que cambia, sin interrumpir.
 */
function BarraSeleccion({ cantidad, ocultos, alMover, alCancelar }) {
  return (
    <div className="barra-seleccion">
      <div className="barra-seleccion__interior">
        <p className="barra-seleccion__cuenta" role="status">
          <strong>{textoSeleccionados(cantidad)}</strong>
          {ocultos > 0 && (
            <span className="barra-seleccion__ocultos">
              {ocultos === 1
                ? '1 no se ve con estos filtros'
                : `${ocultos} no se ven con estos filtros`}
            </span>
          )}
        </p>
        <div className="barra-seleccion__botones">
          <Boton variante="secundario" onClick={alCancelar}>
            Cancelar
          </Boton>
          <Boton
            icono={FolderInput}
            onClick={alMover}
            disabled={cantidad === 0}
          >
            Mover a lote
          </Boton>
        </div>
      </div>
    </div>
  )
}

export default BarraSeleccion
