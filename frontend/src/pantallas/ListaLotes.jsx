import { useEffect, useMemo } from 'react'
import { Boxes, Plus, RefreshCw } from 'lucide-react'
import { useSearchParams } from 'react-router'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import PestanasRebano from '../componentes/PestanasRebano.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { useCenso } from '../censo/contexto.js'
import { useLotes } from '../lotes/contexto.js'
import {
  recuentoDe,
  recuentosPorLote,
  textoRecuento,
} from '../lotes/recuentos.js'
import './ListaLotes.css'

const OPCIONES_ESTADO = [
  { valor: 'activo', texto: 'Activos' },
  { valor: 'archivado', texto: 'Archivados' },
]

/*
 * Pestaña "Lotes" de Rebaño (/rebano/lotes).
 *
 * - Los lotes salen de useLotes() (lista completa en memoria) y los
 *   recuentos se calculan aquí con el censo: si se mueve un animal, cambian
 *   al momento, sin pedir nada al servidor.
 * - El filtro Activos / Archivados vive en la dirección (?estado=archivado),
 *   como los filtros de la pestaña Animales.
 * - Con "Activos", al final va la tarjeta "Sin lote", que lleva a la
 *   pestaña Animales filtrada por los animales sin lote.
 */
function ListaLotes() {
  const { lotes, estado, recargar } = useLotes()
  const { animales, estado: estadoCenso, recargar: recargarCenso } = useCenso()
  const [parametros, setParametros] = useSearchParams()
  const archivados = parametros.get('estado') === 'archivado'

  // Al entrar se piden los lotes y el censo (este, para los recuentos): la
  // primera vez con "Cargando…" y las siguientes en segundo plano
  useEffect(() => {
    recargar()
  }, [recargar])

  useEffect(() => {
    recargarCenso()
  }, [recargarCenso])

  const recuentos = useMemo(() => recuentosPorLote(animales), [animales])
  // Sin el censo no se puede contar: mejor no mostrar ceros falsos
  const conRecuentos = estadoCenso === 'listo'

  const visibles = lotes.filter(
    (lote) => lote.estado === (archivados ? 'archivado' : 'activo'),
  )

  function cambiarFiltro(valor) {
    setParametros(valor === 'archivado' ? { estado: 'archivado' } : {}, {
      replace: true,
    })
  }

  const listo = estado === 'listo'

  return (
    <>
      <CabeceraPantalla
        titulo="Rebaño"
        accion={
          <Boton to="/rebano/lotes/nuevo" icono={Plus}>
            Nuevo lote
          </Boton>
        }
      />

      <PestanasRebano />

      <GrupoOpciones
        leyenda="Mostrar"
        opciones={OPCIONES_ESTADO}
        valor={archivados ? 'archivado' : 'activo'}
        alCambiar={cambiarFiltro}
      />

      {(estado === 'inicial' || estado === 'cargando') && (
        <p role="status" className="lista-lotes__cargando">
          Cargando los lotes…
        </p>
      )}

      {estado === 'error' && (
        <div className="lista-lotes__bloque">
          <Aviso variante="error" titulo="No se pueden cargar los lotes">
            Comprueba que estás en la wifi de casa y que el servidor está
            encendido.
          </Aviso>
          <Boton
            variante="secundario"
            icono={RefreshCw}
            bloque
            onClick={recargar}
          >
            Reintentar
          </Boton>
        </div>
      )}

      {listo && lotes.length === 0 && (
        <div className="lista-lotes__bloque">
          <EstadoVacio icono={Boxes} titulo="Todavía no hay lotes">
            Crea un lote para agrupar los animales que van juntos.
          </EstadoVacio>
          <Boton to="/rebano/lotes/nuevo" icono={Plus} bloque>
            Crear un lote
          </Boton>
        </div>
      )}

      {listo && lotes.length > 0 && visibles.length === 0 && (
        <EstadoVacio
          icono={Boxes}
          titulo={
            archivados ? 'No hay lotes archivados' : 'No hay lotes activos'
          }
        />
      )}

      {listo && (visibles.length > 0 || (!archivados && lotes.length > 0)) && (
        <ul className="lista-lotes__lista">
          {visibles.map((lote) => (
            <li key={lote.id}>
              <Tarjeta to={`/rebano/lotes/${lote.id}`} className="tarjeta-lote">
                <p className="tarjeta-lote__nombre">{lote.nombre}</p>
                {conRecuentos && (
                  <p className="tarjeta-lote__recuento">
                    {textoRecuento(recuentoDe(recuentos, lote.id))}
                  </p>
                )}
                {lote.cuenta_corderos && (
                  <p className="tarjeta-lote__etiquetas">
                    <Etiqueta pequena variante="principal">
                      Corderos
                    </Etiqueta>
                  </p>
                )}
              </Tarjeta>
            </li>
          ))}

          {!archivados && (
            <li>
              <Tarjeta
                to="/rebano?lote=sin"
                className="tarjeta-lote tarjeta-lote--sin-lote"
              >
                <p className="tarjeta-lote__nombre">Sin lote</p>
                {conRecuentos && (
                  <p className="tarjeta-lote__recuento">
                    {textoRecuento(recuentoDe(recuentos, null))}
                  </p>
                )}
              </Tarjeta>
            </li>
          )}
        </ul>
      )}
    </>
  )
}

export default ListaLotes
