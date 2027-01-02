import { useEffect, useRef, useState } from 'react'
import { CircleMinus, RefreshCw, Save } from 'lucide-react'
import { useLocation, useNavigate, useParams } from 'react-router'
import { obtenerAnimal } from '../api/animales.js'
import { corregirBaja, darDeBaja } from '../api/bajas.js'
import { ErrorApi } from '../api/cliente.js'
import CamposBaja from '../bajas/CamposBaja.jsx'
import {
  bajaDesdeApi,
  bajaParaApi,
  bajaVacia,
  erroresBaja,
} from '../bajas/datosBaja.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import BuscadorAnimal from '../censo/BuscadorAnimal.jsx'
import { useCenso } from '../censo/contexto.js'
import { formatearCrotal } from '../utilidades/crotal.js'
import { fechaDeHoy } from '../utilidades/fechas.js'
import { tituloAnimal } from '../utilidades/textosAnimal.js'
import { useGuardarCambios } from '../utilidades/useGuardarCambios.js'
import { nuevoUuid } from '../utilidades/uuid.js'
import './FormularioBaja.css'

// Orden de los campos en pantalla: el foco va al primero que tenga error
const ORDEN_CAMPOS = [
  'animal_id',
  'motivo',
  'precision_fecha',
  'fecha',
  'causa',
  'detalle',
]

// La fecha se envía siempre con su precisión
const CAMPOS_JUNTOS = [['fecha', 'precision_fecha']]

/*
 * Errores de la API (422) por campo: { campo: 'primer mensaje' }.
 */
function erroresDeApi(error) {
  const lista = error?.datos?.errors ?? {}
  return Object.fromEntries(
    Object.entries(lista).map(([campo, mensajes]) => [campo, mensajes[0]]),
  )
}

/*
 * Pantalla de baja, en tres direcciones:
 * - /rebano/baja: "Dar de baja" eligiendo el animal (desde el menú
 *   Registrar). Puede recibir en el estado de la navegación "volverA", la
 *   pantalla desde la que se abrió, para volver a ella al cancelar.
 * - /rebano/:id/baja: "Dar de baja" ese animal (desde su ficha).
 * - /rebano/:id/baja/editar (correccion): "Corregir baja".
 * El contenido lleva key: al pasar de un animal a otro empieza de cero.
 */
function FormularioBaja({ correccion = false }) {
  const { id } = useParams()
  return (
    <ContenidoBaja
      key={`${id ?? 'elegir'}-${correccion}`}
      id={id ?? null}
      correccion={correccion}
    />
  )
}

function ContenidoBaja({ id, correccion }) {
  const fijado = id !== null
  const navigate = useNavigate()
  const { state } = useLocation()
  const { guardarEnCenso } = useCenso()

  // La búsqueda de Rebaño viaja con la navegación (ver la ficha)
  const busquedaRebano = state?.busquedaRebano ?? ''
  const estadoNavegacion = { busquedaRebano }
  const volverA = fijado ? `/rebano/${id}` : (state?.volverA ?? '/rebano')

  // UUID de la baja nueva: se genera una sola vez por formulario, así un
  // reintento tras un fallo de red envía el mismo (y no la duplica)
  const [idBaja] = useState(() => nuevoUuid())

  // carga: 'cargando' | 'listo' | 'no-existe' | 'error' (con animal fijado)
  const [carga, setCarga] = useState(fijado ? 'cargando' : 'listo')
  const [intento, setIntento] = useState(0)
  // Animal fijado, tal como lo devuelve la API (con su estado y su baja)
  const [fijo, setFijo] = useState(null)
  // Animal elegido con el buscador: { id, codigo_oficial, nombre_o_numero }
  const [elegido, setElegido] = useState(null)
  const [baja, setBaja] = useState(() => bajaVacia(fechaDeHoy()))
  const [errores, setErrores] = useState({})
  const [errorGeneral, setErrorGeneral] = useState(null)
  const [guardando, setGuardando] = useState(false)
  const guardarCambios = useGuardarCambios(CAMPOS_JUNTOS)

  // Elementos a los que se puede llevar el foco, por campo
  const campos = useRef({})
  const refCampo = (nombre) => (elemento) => {
    campos.current[nombre] = elemento
  }
  // Se pone a true al detectar errores: tras pintarlos, se enfoca el primero
  const enfocarError = useRef(false)

  // Con el animal fijado: se carga para saber si ya está de baja y, al
  // corregir, para rellenar los datos de su baja
  useEffect(() => {
    if (!fijado) return
    let cancelada = false

    obtenerAnimal(id)
      .then((animal) => {
        if (cancelada) return
        setFijo(animal)
        if (correccion && animal.baja) setBaja(bajaDesdeApi(animal.baja))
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
  }, [fijado, id, correccion, intento])

  // Después de pintar los errores, el foco va al primer campo con error
  useEffect(() => {
    if (!enfocarError.current) return
    enfocarError.current = false
    const primero = ORDEN_CAMPOS.find((campo) => errores[campo])
    campos.current[primero]?.focus()
  }, [errores])

  // Quita el error de los campos que cambian
  function quitarErrores(nombres) {
    if (!nombres.some((nombre) => errores[nombre])) return
    setErrores((actuales) =>
      Object.fromEntries(
        Object.entries(actuales).filter(([campo]) => !nombres.includes(campo)),
      ),
    )
  }

  function cambiarBaja(cambios) {
    setBaja((actual) => ({ ...actual, ...cambios }))
    // La fecha y su precisión se corrigen juntas
    const nombres = Object.keys(cambios).flatMap((campo) =>
      campo === 'fecha' ? ['fecha', 'precision_fecha'] : [campo],
    )
    quitarErrores(nombres)
  }

  function cambiarAnimal(animal) {
    setElegido(animal)
    quitarErrores(['animal_id'])
  }

  function mostrarErrores(nuevos) {
    enfocarError.current = true
    setErrores(nuevos)
  }

  const animal = fijado ? fijo : elegido

  async function guardar(evento) {
    evento.preventDefault()
    if (guardando) return
    setErrorGeneral(null)

    const locales = erroresBaja(baja)
    if (!animal) locales.animal_id = 'Elige el animal.'
    if (Object.keys(locales).length > 0) {
      mostrarErrores(locales)
      return
    }

    setErrores({})
    setGuardando(true)

    try {
      const datos = bajaParaApi(baja)
      const guardado = correccion
        ? await guardarCambios(
            bajaParaApi(bajaDesdeApi(fijo.baja)),
            datos,
            (cambios) => corregirBaja(fijo.baja.id, cambios),
          )
        : await darDeBaja({ id: idBaja, animal_id: animal.id, ...datos })

      // null: no había nada que cambiar y no se ha llamado a la API
      if (guardado) guardarEnCenso(guardado)
      // replace: el botón atrás desde la ficha no vuelve al formulario
      navigate(`/rebano/${animal.id}`, {
        replace: true,
        state: estadoNavegacion,
      })
    } catch (error) {
      setGuardando(false)

      if (error instanceof ErrorApi && error.estado === 422) {
        // En su campo, los de los campos que se ven. El animal solo tiene
        // campo cuando se elige; si viene fijado, su error va al aviso.
        const conCampo = fijado
          ? ORDEN_CAMPOS.filter((campo) => campo !== 'animal_id')
          : ORDEN_CAMPOS
        const porCampo = erroresDeApi(error)
        const visibles = Object.fromEntries(
          Object.entries(porCampo).filter(([c]) => conCampo.includes(c)),
        )
        const otros = Object.entries(porCampo).filter(
          ([c]) => !conCampo.includes(c),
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
      titulo={correccion ? 'Corregir baja' : 'Dar de baja'}
      volverA={volverA}
      textoVolver={fijado ? 'Ficha' : 'Volver'}
      estadoVolver={estadoNavegacion}
    />
  )

  if (carga === 'cargando') {
    return (
      <>
        {cabecera}
        <p role="status" className="formulario-baja__aviso">
          Cargando los datos…
        </p>
      </>
    )
  }

  if (carga === 'no-existe') {
    return (
      <>
        {cabecera}
        <Aviso variante="error" titulo="Este animal no existe" />
      </>
    )
  }

  if (carga === 'error') {
    return (
      <>
        {cabecera}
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
    )
  }

  // Dar de baja un animal que ya lo está: en lugar del formulario, se
  // explica y se ofrece corregir su baja
  if (!correccion && fijo?.estado === 'baja') {
    return (
      <>
        {cabecera}
        <Aviso variante="info" titulo="Este animal ya está de baja">
          Si algún dato de su baja no es correcto, puedes corregirlo.
        </Aviso>
        <Boton to={`/rebano/${id}/baja/editar`} state={estadoNavegacion} bloque>
          Corregir la baja
        </Boton>
      </>
    )
  }

  // Corregir la baja de un animal que no está de baja (por ejemplo, porque
  // otra persona la ha anulado)
  if (correccion && !fijo?.baja) {
    return (
      <>
        {cabecera}
        <Aviso variante="info" titulo="Este animal no está de baja">
          No tiene ninguna baja que corregir.
        </Aviso>
        <Boton
          variante="secundario"
          to={volverA}
          state={estadoNavegacion}
          bloque
        >
          Volver a la ficha
        </Boton>
      </>
    )
  }

  return (
    <>
      {cabecera}

      {/* noValidate: los errores los muestra la app, no el navegador */}
      <form className="formulario-baja" onSubmit={guardar} noValidate>
        {fijado ? (
          <AnimalFijado animal={fijo} />
        ) : (
          <BuscadorAnimal
            ref={refCampo('animal_id')}
            etiqueta="Animal"
            estado="activa"
            valor={elegido}
            alCambiar={cambiarAnimal}
            error={errores.animal_id}
          />
        )}

        <CamposBaja
          valor={baja}
          alCambiar={cambiarBaja}
          conPrecision={correccion}
          errores={errores}
          refCampo={refCampo}
        />

        {errorGeneral && (
          <Aviso variante="error" titulo="No se ha guardado">
            {errorGeneral}
          </Aviso>
        )}

        <div className="formulario-baja__acciones">
          {correccion ? (
            <Boton type="submit" icono={Save} bloque disabled={guardando}>
              {guardando ? 'Guardando…' : 'Guardar'}
            </Boton>
          ) : (
            <Boton
              type="submit"
              variante="peligro"
              icono={CircleMinus}
              bloque
              disabled={guardando}
            >
              {guardando ? 'Guardando…' : 'Dar de baja'}
            </Boton>
          )}
          <Boton
            variante="secundario"
            to={volverA}
            state={estadoNavegacion}
            bloque
          >
            Cancelar
          </Boton>
        </div>
      </form>
    </>
  )
}

/*
 * El animal que se da de baja cuando viene fijado (desde su ficha): su nombre
 * (o los últimos dígitos) y el crotal agrupado. No se puede cambiar.
 */
function AnimalFijado({ animal }) {
  return (
    <section className="formulario-baja__animal" aria-label="Animal">
      <p className="formulario-baja__titulo">Animal</p>
      <div className="formulario-baja__recuadro">
        <span className="formulario-baja__nombre">{tituloAnimal(animal)}</span>
        <span className="formulario-baja__crotal">
          {formatearCrotal(animal.codigo_oficial)}
        </span>
      </div>
    </section>
  )
}

export default FormularioBaja
