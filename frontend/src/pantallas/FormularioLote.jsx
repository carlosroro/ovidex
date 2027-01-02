import { useEffect, useRef, useState } from 'react'
import { RefreshCw, Save } from 'lucide-react'
import { useNavigate, useParams } from 'react-router'
import { ErrorApi } from '../api/cliente.js'
import { actualizarLote, crearLote, obtenerLote } from '../api/lotes.js'
import AreaTexto from '../componentes/AreaTexto.jsx'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import CampoTexto from '../componentes/CampoTexto.jsx'
import Casilla from '../componentes/Casilla.jsx'
import { useLotes } from '../lotes/contexto.js'
import { sinEspacios } from '../utilidades/texto.js'
import { useGuardarCambios } from '../utilidades/useGuardarCambios.js'
import { nuevoUuid } from '../utilidades/uuid.js'
import './FormularioLote.css'

// Orden de los campos en pantalla: el foco va al primero que tenga error
const ORDEN_CAMPOS = ['nombre', 'cuenta_corderos', 'notas']

const VACIO = { nombre: '', cuenta_corderos: false, notas: '' }

const datosDesdeLote = (lote) => ({
  nombre: lote.nombre,
  cuenta_corderos: lote.cuenta_corderos,
  notas: lote.notas ?? '',
})

const datosParaEnviar = (datos) => ({
  nombre: sinEspacios(datos.nombre),
  cuenta_corderos: datos.cuenta_corderos,
  notas: datos.notas.trim() || null,
})

/*
 * Comprobación antes de enviar. El nombre repetido lo comprueba la API (es
 * la única que conoce todos los lotes, también los de otras personas).
 */
function validar(datos) {
  const errores = {}
  if (!datos.nombre.trim()) errores.nombre = 'Escribe el nombre del lote.'
  return errores
}

// Errores de la API (422) por campo: { campo: 'primer mensaje' }
function erroresDeApi(error) {
  const lista = error?.datos?.errors ?? {}
  return Object.fromEntries(
    Object.entries(lista).map(([campo, mensajes]) => [campo, mensajes[0]]),
  )
}

/*
 * Alta (/rebano/lotes/nuevo) y edición (/rebano/lotes/:loteId/editar) de un
 * lote. El contenido lleva key: al pasar de un lote a otro empieza de cero.
 */
function FormularioLote() {
  const { loteId } = useParams()
  return <ContenidoFormulario key={loteId ?? 'nuevo'} id={loteId ?? null} />
}

function ContenidoFormulario({ id }) {
  const edicion = id !== null
  const navigate = useNavigate()
  const { guardarEnLotes } = useLotes()
  // "Cancelar" vuelve a donde se venía: la lista o la pantalla del lote
  const volverA = edicion ? `/rebano/lotes/${id}` : '/rebano/lotes'

  // UUID del lote nuevo: se genera una sola vez por formulario, así un
  // reintento tras un fallo de red envía el mismo (y no duplica el lote)
  const [idNuevo] = useState(() => nuevoUuid())

  // carga: 'cargando' | 'listo' | 'no-existe' | 'error' (solo en edición)
  const [carga, setCarga] = useState(edicion ? 'cargando' : 'listo')
  const [intento, setIntento] = useState(0)
  const [datos, setDatos] = useState(VACIO)
  const [errores, setErrores] = useState({})
  const [errorGeneral, setErrorGeneral] = useState(null)
  const [guardando, setGuardando] = useState(false)
  // Lote tal como se cargó (solo en edición), para comparar al guardar
  const [original, setOriginal] = useState(null)
  const guardarCambios = useGuardarCambios()

  // Elementos a los que se puede llevar el foco, por campo
  const campos = useRef({})
  const refCampo = (nombre) => (elemento) => {
    campos.current[nombre] = elemento
  }
  const enfocarError = useRef(false)

  // Edición: carga los datos actuales del lote
  useEffect(() => {
    if (!edicion) return
    let cancelada = false

    obtenerLote(id)
      .then((lote) => {
        if (cancelada) return
        setDatos(datosDesdeLote(lote))
        setOriginal(lote)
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
  }, [edicion, id, intento])

  // Tras pintar los errores, el foco va al primer campo con error (así el
  // lector de pantalla lee también su mensaje)
  useEffect(() => {
    if (!enfocarError.current) return
    enfocarError.current = false
    const primero = ORDEN_CAMPOS.find((campo) => errores[campo])
    campos.current[primero]?.focus()
  }, [errores])

  // Cambia un dato y quita el error que tuviera ese campo
  function cambiar(campo, valor) {
    setDatos((actuales) => ({ ...actuales, [campo]: valor }))
    if (errores[campo]) {
      setErrores(({ [campo]: _quitado, ...resto }) => resto)
    }
  }

  function mostrarErrores(nuevos) {
    enfocarError.current = true
    setErrores(nuevos)
  }

  async function guardar(evento) {
    evento.preventDefault()
    if (guardando) return
    setErrorGeneral(null)

    const locales = validar(datos)
    if (Object.keys(locales).length > 0) {
      mostrarErrores(locales)
      return
    }

    setErrores({})
    setGuardando(true)

    try {
      const cuerpo = datosParaEnviar(datos)
      const lote = edicion
        ? await guardarCambios(
            datosParaEnviar(datosDesdeLote(original)),
            cuerpo,
            (cambios) => actualizarLote(id, cambios),
          )
        : await crearLote({ id: idNuevo, ...cuerpo })

      // null: no había nada que cambiar y no se ha llamado a la API
      if (lote) guardarEnLotes(lote)
      // replace: el botón atrás desde el lote no vuelve al formulario
      navigate(`/rebano/lotes/${edicion ? id : lote.id}`, { replace: true })
    } catch (error) {
      setGuardando(false)

      if (error instanceof ErrorApi && error.estado === 422) {
        // Cada mensaje en su campo ("Ya existe un lote con ese nombre."
        // aparece bajo el nombre); los que no son de un campo del
        // formulario, en el aviso general
        const porCampo = erroresDeApi(error)
        const visibles = Object.fromEntries(
          Object.entries(porCampo).filter(([c]) => ORDEN_CAMPOS.includes(c)),
        )
        const otros = Object.entries(porCampo).filter(
          ([c]) => !ORDEN_CAMPOS.includes(c),
        )
        if (otros.length > 0) setErrorGeneral(otros[0][1])
        else if (Object.keys(visibles).length === 0)
          setErrorGeneral(error.message)
        if (Object.keys(visibles).length > 0) mostrarErrores(visibles)
        return
      }

      setErrorGeneral(
        error instanceof ErrorApi && error.tipo === 'red'
          ? 'No se puede conectar con el servidor. Lo escrito sigue aquí: vuelve a intentarlo.'
          : 'No se ha podido guardar. Vuelve a intentarlo.',
      )
    }
  }

  const cabecera = (
    <CabeceraPantalla
      titulo={edicion ? 'Editar lote' : 'Nuevo lote'}
      volverA={volverA}
      textoVolver={edicion ? 'Lote' : 'Lotes'}
    />
  )

  if (carga === 'cargando') {
    return (
      <>
        {cabecera}
        <p role="status" className="formulario-lote__aviso">
          Cargando los datos…
        </p>
      </>
    )
  }

  if (carga === 'no-existe' || carga === 'error') {
    return (
      <>
        {cabecera}
        {carga === 'no-existe' ? (
          <>
            <Aviso variante="error" titulo="Este lote no existe" />
            <Boton variante="secundario" to="/rebano/lotes" bloque>
              Ir a la lista de lotes
            </Boton>
          </>
        ) : (
          <>
            <Aviso variante="error" titulo="No se pueden cargar los datos">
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

  return (
    <>
      {cabecera}

      {/* noValidate: los errores los muestra la app, no el navegador */}
      <form className="formulario-lote" onSubmit={guardar} noValidate>
        <CampoTexto
          ref={refCampo('nombre')}
          etiqueta="Nombre (obligatorio)"
          ayuda="Un nombre corto que todos reconozcan. No puede repetirse."
          maxLength={40}
          autoComplete="off"
          value={datos.nombre}
          onChange={(e) => cambiar('nombre', e.target.value)}
          error={errores.nombre}
        />

        <div className="formulario-lote__casilla">
          <Casilla
            ref={refCampo('cuenta_corderos')}
            checked={datos.cuenta_corderos}
            onChange={(e) => cambiar('cuenta_corderos', e.target.checked)}
            aria-invalid={errores.cuenta_corderos ? true : undefined}
          >
            Se cuentan corderos en este lote
          </Casilla>
          {errores.cuenta_corderos && (
            <p className="formulario-lote__error" role="alert">
              {errores.cuenta_corderos}
            </p>
          )}
        </div>

        <AreaTexto
          ref={refCampo('notas')}
          etiqueta="Notas"
          ayuda="Opcional."
          maxLength={2000}
          value={datos.notas}
          onChange={(e) => cambiar('notas', e.target.value)}
          error={errores.notas}
        />

        {errorGeneral && (
          <Aviso variante="error" titulo="No se ha guardado">
            {errorGeneral}
          </Aviso>
        )}

        <div className="formulario-lote__acciones">
          <Boton type="submit" icono={Save} bloque disabled={guardando}>
            {guardando ? 'Guardando…' : 'Guardar'}
          </Boton>
          <Boton variante="secundario" to={volverA} bloque>
            Cancelar
          </Boton>
        </div>
      </form>
    </>
  )
}

export default FormularioLote
