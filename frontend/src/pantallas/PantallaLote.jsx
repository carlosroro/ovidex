import { useEffect, useId, useMemo, useState } from 'react'
import {
  Archive,
  ArchiveRestore,
  CircleHelp,
  FolderInput,
  Pencil,
  RefreshCw,
} from 'lucide-react'
import { Link, useParams } from 'react-router'
import { ErrorApi } from '../api/cliente.js'
import { archivarLote, obtenerLote, reactivarLote } from '../api/lotes.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import DialogoConfirmar from '../componentes/DialogoConfirmar.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import { useCenso } from '../censo/contexto.js'
import TarjetaAnimal from '../censo/TarjetaAnimal.jsx'
import { useLotes } from '../lotes/contexto.js'
import { recuentoDe, recuentosPorLote } from '../lotes/recuentos.js'
import { formatearFecha } from '../utilidades/fechas.js'
import './PantallaLote.css'

const ERROR_CONEXION =
  'No se puede conectar con el servidor. El lote sigue como estaba: vuelve a intentarlo.'

// Mensaje de un error de la API al archivar o reactivar
const textoError = (error) =>
  error instanceof ErrorApi && error.tipo === 'red'
    ? ERROR_CONEXION
    : (error.message ?? 'No se ha podido hacer el cambio.')

/*
 * Pantalla de un lote (/rebano/lotes/:loteId).
 * El contenido lleva key: al pasar de un lote a otro empieza de cero.
 */
function PantallaLote() {
  const { loteId } = useParams()
  return <ContenidoLote key={loteId} loteId={loteId} />
}

/*
 * - Los datos del lote se ven al momento si ya están en la lista de lotes en
 *   memoria; a la vez se pide el lote al servidor, que trae además quién lo
 *   modificó (para el pie) y confirma que existe.
 * - Los recuentos y los animales salen del censo en memoria.
 */
function ContenidoLote({ loteId }) {
  const { lotes, recargar: recargarLotes, guardarEnLotes } = useLotes()
  const { animales, estado: estadoCenso, recargar: recargarCenso } = useCenso()
  const idExplicacion = useId()

  // Lote pedido al servidor y estado de esa carga:
  // 'cargando' | 'listo' | 'no-existe' | 'error'
  const [detalle, setDetalle] = useState(null)
  const [carga, setCarga] = useState('cargando')
  const [intento, setIntento] = useState(0)

  // Archivar y reactivar
  const [confirmando, setConfirmando] = useState(false)
  const [cambiando, setCambiando] = useState(false)
  const [errorDialogo, setErrorDialogo] = useState(null)
  const [errorCambio, setErrorCambio] = useState(null)
  // El servidor no ha dejado archivar porque el lote tiene animales activos
  const [conAnimales, setConAnimales] = useState(false)

  useEffect(() => {
    recargarLotes()
  }, [recargarLotes])

  useEffect(() => {
    recargarCenso()
  }, [recargarCenso])

  useEffect(() => {
    let cancelada = false

    obtenerLote(loteId)
      .then((lote) => {
        if (cancelada) return
        setDetalle(lote)
        setCarga('listo')
      })
      .catch((error) => {
        if (cancelada) return
        const noExiste = error instanceof ErrorApi && error.estado === 404
        setCarga(noExiste ? 'no-existe' : 'error')
      })

    return () => {
      cancelada = true
    }
  }, [loteId, intento])

  // Lo más reciente: lo que ha devuelto el servidor o, mientras llega, lo
  // que ya había en la lista de lotes
  const lote = detalle ?? lotes.find((otro) => otro.id === loteId) ?? null

  const recuento = useMemo(
    () => recuentoDe(recuentosPorLote(animales), loteId),
    [animales, loteId],
  )
  const delLote = useMemo(
    () => animales.filter((a) => a.lote_id === loteId && a.estado === 'activa'),
    [animales, loteId],
  )

  const cabecera = (titulo) => (
    <CabeceraPantalla
      titulo={titulo}
      volverA="/rebano/lotes"
      textoVolver="Lotes"
      accion={
        lote && (
          <Boton
            variante="secundario"
            icono={Pencil}
            to={`/rebano/lotes/${loteId}/editar`}
          >
            Editar
          </Boton>
        )
      }
    />
  )

  if (carga === 'no-existe') {
    return (
      <>
        {cabecera('Lote no encontrado')}
        <EstadoVacio icono={CircleHelp} titulo="Este lote no existe">
          Puede que la dirección esté mal escrita.
        </EstadoVacio>
        <Boton variante="secundario" to="/rebano/lotes" bloque>
          Ir a la lista de lotes
        </Boton>
      </>
    )
  }

  if (!lote) {
    return (
      <>
        {cabecera('Lote')}
        {carga === 'cargando' ? (
          <p role="status" className="pantalla-lote__cargando">
            Cargando el lote…
          </p>
        ) : (
          <>
            <Aviso variante="error" titulo="No se puede cargar el lote">
              Comprueba que estás en la wifi de casa y que el servidor está
              encendido.
            </Aviso>
            <Boton
              variante="secundario"
              icono={RefreshCw}
              bloque
              onClick={() => {
                setCarga('cargando')
                setIntento((n) => n + 1)
              }}
            >
              Reintentar
            </Boton>
          </>
        )}
      </>
    )
  }

  const activo = lote.estado === 'activo'
  const censoListo = estadoCenso === 'listo'
  const tieneAnimales = recuento.total > 0
  // Sin el censo no se sabe si tiene animales: no se deja archivar todavía
  const puedeArchivar = activo && censoListo && !tieneAnimales
  const enlaceMover = `/rebano?lote=${lote.id}`

  // El lote cambia de estado: se guarda aquí y en la lista de lotes
  function aplicar(nuevo) {
    setDetalle(nuevo)
    guardarEnLotes(nuevo)
  }

  async function archivar() {
    setCambiando(true)
    setErrorDialogo(null)
    try {
      aplicar(await archivarLote(lote.id))
      setConfirmando(false)
    } catch (error) {
      if (error instanceof ErrorApi && error.estado === 422) {
        // Tiene animales activos que aún no estaban en el censo de este
        // móvil (por ejemplo, los ha movido otra persona). En vez de un
        // error suelto, se explica en la pantalla con el enlace para
        // moverlos, y se actualiza el censo para que se vean.
        setConfirmando(false)
        setConAnimales(true)
        recargarCenso()
      } else {
        setErrorDialogo(textoError(error))
      }
    } finally {
      setCambiando(false)
    }
  }

  async function reactivar() {
    setCambiando(true)
    setErrorCambio(null)
    try {
      aplicar(await reactivarLote(lote.id))
    } catch (error) {
      setErrorCambio(textoError(error))
    } finally {
      setCambiando(false)
    }
  }

  function abrirConfirmacion() {
    setErrorCambio(null)
    setErrorDialogo(null)
    setConfirmando(true)
  }

  // Por qué no se puede archivar (si es el caso), con el enlace para mover
  const explicarAnimales = activo && (tieneAnimales || conAnimales)

  return (
    <>
      {cabecera(lote.nombre)}

      {(!activo || lote.cuenta_corderos) && (
        <p className="pantalla-lote__etiquetas">
          {!activo && <Etiqueta variante="aviso">Archivado</Etiqueta>}
          {lote.cuenta_corderos && (
            <Etiqueta variante="principal">Se cuentan corderos</Etiqueta>
          )}
        </p>
      )}

      {censoListo && (
        <dl className="pantalla-lote__recuentos">
          <div>
            <dt>Ovejas</dt>
            <dd>{recuento.ovejas}</dd>
          </div>
          <div>
            <dt>Carneros</dt>
            <dd>{recuento.carneros}</dd>
          </div>
          <div>
            <dt>Total</dt>
            <dd>{recuento.total}</dd>
          </div>
        </dl>
      )}

      {lote.notas && (
        <section className="pantalla-lote__notas" aria-label="Notas">
          <h2>Notas</h2>
          <p>{lote.notas}</p>
        </section>
      )}

      <div className="pantalla-lote__acciones">
        {activo && (
          <Boton variante="secundario" icono={FolderInput} to={enlaceMover}>
            Mover animales
          </Boton>
        )}
        {/* Un solo botón que cambia de Archivar a Reactivar: así, al cerrarse
            el diálogo, el foco vuelve a él aunque haya cambiado su texto */}
        <Boton
          variante="secundario"
          icono={activo ? Archive : ArchiveRestore}
          onClick={activo ? abrirConfirmacion : reactivar}
          disabled={cambiando || (activo && !puedeArchivar)}
          aria-describedby={explicarAnimales ? idExplicacion : undefined}
        >
          {activo ? 'Archivar' : cambiando ? 'Reactivando…' : 'Reactivar'}
        </Boton>
      </div>

      {explicarAnimales && (
        <Aviso
          id={idExplicacion}
          variante="aviso"
          role={conAnimales ? 'alert' : 'note'}
          titulo="Para archivarlo, saca antes sus animales"
        >
          {conAnimales
            ? 'El servidor no ha dejado archivarlo porque todavía tiene animales activos. '
            : 'Un lote solo se puede archivar cuando no le queda ningún animal activo. '}
          <Link to={enlaceMover}>Mover sus animales a otro lote</Link>
        </Aviso>
      )}

      {errorCambio && <Aviso variante="error">{errorCambio}</Aviso>}

      <section className="pantalla-lote__animales" aria-label="Animales">
        <h2>Animales</h2>
        {censoListo && delLote.length === 0 && (
          <p className="pantalla-lote__vacio">Este lote no tiene animales</p>
        )}
        {!censoListo && estadoCenso !== 'error' && (
          <p role="status" className="pantalla-lote__vacio">
            Cargando los animales…
          </p>
        )}
        {estadoCenso === 'error' && (
          <Aviso variante="error" titulo="No se pueden cargar los animales">
            Comprueba la conexión y vuelve a entrar en el lote.
          </Aviso>
        )}
        {delLote.length > 0 && (
          <ul className="pantalla-lote__lista">
            {/* Sin la etiqueta del lote: aquí sería repetida */}
            {delLote.map((animal) => (
              <li key={animal.id}>
                <TarjetaAnimal animal={animal} />
              </li>
            ))}
          </ul>
        )}
      </section>

      {detalle && <PieModificacion lote={detalle} />}

      <DialogoConfirmar
        abierto={confirmando}
        titulo={`¿Archivar el lote ${lote.nombre}?`}
        textoAccion="Archivar"
        alConfirmar={archivar}
        alCancelar={() => setConfirmando(false)}
        ocupado={cambiando}
        error={errorDialogo}
      >
        No se podrán asignar animales hasta que lo reactives.
      </DialogoConfirmar>
    </>
  )
}

/*
 * "Modificado por {nombre} · dd/mm/aaaa". Si no se sabe quién (por
 * ejemplo, un usuario borrado), solo la fecha.
 */
function PieModificacion({ lote }) {
  const fecha = formatearFecha(lote.updated_at)
  const autor = lote.modificado_por?.nombre

  return (
    <p className="pantalla-lote__pie">
      {autor ? `Modificado por ${autor} · ${fecha}` : `Modificado el ${fecha}`}
    </p>
  )
}

export default PantallaLote
