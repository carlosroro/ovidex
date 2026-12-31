import { Wheat } from 'lucide-react'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import PestanasAlmacen from '../componentes/PestanasAlmacen.jsx'

/* Pestaña "Alimentación" del Almacén (/almacen/alimentacion), aún vacía. */
function Alimentacion() {
  return (
    <>
      <CabeceraPantalla titulo="Almacén" />
      <PestanasAlmacen />
      <EstadoVacio icono={Wheat} titulo="La alimentación llegará más adelante">
        Aquí podrás llevar las compras, las existencias y los recuentos.
      </EstadoVacio>
    </>
  )
}

export default Alimentacion
