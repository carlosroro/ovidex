import { useEffect, useRef, useState } from 'react'
import { CircleAlert, RefreshCw, Save } from 'lucide-react'
import { useLocation, useNavigate, useParams } from 'react-router'
import {
  actualizarAnimal,
  crearAnimal,
  obtenerAnimal,
} from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import AreaTexto from '../componentes/AreaTexto.jsx'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import CampoFechaPrecision from '../componentes/CampoFechaPrecision.jsx'
import CampoSeleccion from '../componentes/CampoSeleccion.jsx'
import CampoTexto from '../componentes/CampoTexto.jsx'
import Casilla from '../componentes/Casilla.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import CamposBaja from '../bajas/CamposBaja.jsx'
import { bajaParaApi, bajaVacia, erroresBaja } from '../bajas/datosBaja.js'
import BuscadorAnimal from '../censo/BuscadorAnimal.jsx'
import { useCenso } from '../censo/contexto.js'
import { useLotes } from '../lotes/contexto.js'
import { agruparDigitos, extraerDigitos } from '../utilidades/crotal.js'
import {
  errorFechaPrecision,
  fechaPrecisionDesdeApi,
  fechaPrecisionParaApi,
  fechaPrecisionVacia,
} from '../utilidades/fechaPrecision.js'
import { NO_SE_SABE } from '../utilidades/textosAnimal.js'
import { useGuardarCambios } from '../utilidades/useGuardarCambios.js'
import { nuevoUuid } from '../utilidades/uuid.js'
import './FormularioAnimal.css'

const OPCIONES_TIPO = [
  { valor: 'bolo', texto: 'Bolo ruminal' },
  { valor: 'crotal_electronico', texto: 'Crotal electrónico' },
  { valor: 'ninguno', texto: 'Ninguno' },
]

const OPCIONES_SEXO = [
  { valor: 'hembra', texto: 'Hembra' },
  { valor: 'macho', texto: 'Macho' },
]

const OPCIONES_ORIGEN = [
  { valor: 'nacida', texto: 'Nacida en la explotación' },
  { valor: 'comprada', texto: 'Comprada' },
]

// Valor de la opción "No se sabe" en el formulario; a la API va como null
const DESCONOCIDO = 'desconocido'
const OPCION_NO_SE_SABE = { valor: DESCONOCIDO, texto: NO_SE_SABE }

// Pregunta del alta: "no" es el alta histórica (el animal ya no está)
const OPCIONES_SIGUE = [
  { valor: 'si', texto: 'Sí' },
  { valor: 'no', texto: 'No, ya no está (alta histórica)' },
]

// Mensajes de la fecha de nacimiento, según su precisión
const MENSAJES_NACIMIENTO = {
  exacta: 'Indica la fecha de nacimiento.',
  mes: 'Indica el mes y el año de nacimiento.',
  anio: 'Indica el año de nacimiento (4 cifras).',
}

// Mensajes de la fecha de compra, según su precisión
const MENSAJES_COMPRA = {
  exacta: 'Indica la fecha de compra.',
  mes: 'Indica el mes y el año de compra.',
  anio: 'Indica el año de compra (4 cifras).',
}

// Etiquetas de los campos de la compra: distintas de las del nacimiento,
// que puede estar en pantalla a la vez
const ETIQUETAS_COMPRA = {
  fecha: 'Fecha de compra',
  mes: 'Mes de compra',
  anio: 'Año de compra',
}

// Orden de los campos en pantalla: el foco va al primero que tenga error
const ORDEN_CAMPOS = [
  'codigo_oficial',
  'tipo_electronico',
  'nombre_o_numero',
  'sexo',
  'reproductor',
  'raza',
  'precision_nacimiento',
  'fecha_nacimiento',
  'origen',
  'precision_compra',
  'fecha_compra',
  'procedencia',
  'madre_id',
  'padre_id',
  'lote_id',
  // Sección Baja del alta histórica (en el sitio del lote)
  'baja.motivo',
  'baja.precision_fecha',
  'baja.fecha',
  'baja.causa',
  'baja.detalle',
  'notas',
]

// Cada fecha se envía siempre con su precisión
const CAMPOS_JUNTOS = [
  ['fecha_nacimiento', 'precision_nacimiento'],
  ['fecha_compra', 'precision_compra'],
]

// Datos de un formulario de alta vacío
const VACIO = {
  digitos: '', // los 12 dígitos del código oficial, sin "ES" ni espacios
  tipo_electronico: '', // sin valor: se elige a conciencia
  nombre_o_numero: '',
  sexo: '',
  reproductor: false,
  raza: '',
  // { precision, fecha, mes, anio }: ver utilidades/fechaPrecision.js
  nacimiento: fechaPrecisionVacia('exacta'),
  origen: 'nacida',
  // Solo con origen comprada; con la misma forma que el nacimiento
  compra: fechaPrecisionVacia('exacta'),
  procedencia: '',
  madre: null, // { id, codigo_oficial, nombre_o_numero }
  padre: null,
  lote_id: '', // '' = sin lote (el <select> no admite null)
  notas: '',
  // Alta histórica: el animal ya no está en el rebaño y se registra con su
  // baja (ver bajas/datosBaja.js). Sin fecha inicial: es un hecho pasado.
  historica: false,
  baja: bajaVacia(),
}

/*
 * Convierte un animal de la API en los datos del formulario.
 */
function datosDesdeAnimal(animal) {
  return {
    digitos: extraerDigitos(animal.codigo_oficial),
    // null (solo en animales de baja) = "No se sabe"
    tipo_electronico: animal.tipo_electronico ?? DESCONOCIDO,
    nombre_o_numero: animal.nombre_o_numero ?? '',
    sexo: animal.sexo,
    reproductor: animal.reproductor,
    raza: animal.raza ?? '',
    nacimiento: fechaPrecisionDesdeApi(
      animal.fecha_nacimiento,
      animal.precision_nacimiento,
    ),
    origen: animal.origen ?? DESCONOCIDO,
    compra: compraDesdeApi(animal),
    procedencia: animal.procedencia ?? '',
    madre: animal.madre ?? null,
    padre: animal.padre ?? null,
    lote_id: animal.lote_id ?? '',
    notas: animal.notas ?? '',
    historica: false,
    baja: bajaVacia(),
  }
}

/*
 * Compra de un animal de la API. Sin fecha (solo en los animales de baja),
 * "Desconocida" si es comprado y una compra vacía si no lo es. Una compra sin
 * precisión guardada se trata como exacta.
 */
function compraDesdeApi(animal) {
  if (animal.fecha_compra) {
    return fechaPrecisionDesdeApi(
      animal.fecha_compra,
      animal.precision_compra ?? 'exacta',
    )
  }
  return fechaPrecisionVacia(
    animal.origen === 'comprada' ? 'desconocida' : 'exacta',
  )
}

// ¿No se ha escrito nada de la fecha? (ni fecha, ni mes, ni año)
const fechaSinEmpezar = (valor) => !valor.fecha && !valor.mes && !valor.anio

// Texto opcional: sin espacios sobrantes y null si queda vacío
const textoOpcional = (texto) => texto.trim() || null

// Opción sin elegir o "No se sabe": null
const valorOpcional = (valor) => (valor && valor !== DESCONOCIDO ? valor : null)

/*
 * Datos en el formato de la API. El alta los envía todos; la edición, solo los
 * que cambian (ver useGuardarCambios). En el alta histórica, sin lote
 * (no se admite) y con la baja, que lleva su propio UUID.
 */
function datosParaEnviar(datos, idBaja) {
  // Los datos de compra solo se envían con origen comprada. Sin fecha
  // ("Desconocida", o sin escribir cuando no es obligatoria), tampoco se
  // envía la precisión
  const comprada = datos.origen === 'comprada'
  const fechaCompra = comprada ? fechaPrecisionParaApi(datos.compra) : null
  const cuerpo = {
    codigo_oficial: `ES${datos.digitos}`,
    tipo_electronico: valorOpcional(datos.tipo_electronico),
    nombre_o_numero: textoOpcional(datos.nombre_o_numero),
    sexo: datos.sexo,
    // Solo un macho puede ser reproductor
    reproductor: datos.sexo === 'macho' && datos.reproductor,
    raza: textoOpcional(datos.raza),
    precision_nacimiento: datos.nacimiento.precision,
    fecha_nacimiento: fechaPrecisionParaApi(datos.nacimiento),
    origen: valorOpcional(datos.origen),
    fecha_compra: fechaCompra,
    precision_compra: fechaCompra ? datos.compra.precision : null,
    procedencia: comprada ? textoOpcional(datos.procedencia) : null,
    madre_id: datos.madre?.id ?? null,
    padre_id: datos.padre?.id ?? null,
    notas: textoOpcional(datos.notas),
  }

  if (datos.historica) {
    return { ...cuerpo, baja: { id: idBaja, ...bajaParaApi(datos.baja) } }
  }
  return { ...cuerpo, lote_id: datos.lote_id || null }
}

/*
 * Comprobación antes de enviar: obligatorios y formato. Lo demás (crotal
 * repetido, sexo de la madre, fecha futura…) lo comprueba la API.
 * - seraActivo: false en el alta histórica y al editar un animal de baja.
 *   Entonces el identificador, el origen y la fecha de compra no son
 *   obligatorios (se rellenan de memoria): la compra se puede dejar sin
 *   escribir o elegir "Desconocida", pero lo que se escriba tiene que estar
 *   completo.
 * Devuelve { campo: mensaje } con los errores encontrados, con los nombres
 * de campo de la API ("baja.motivo" para los de la baja).
 */
function validar(datos, seraActivo) {
  const errores = {}

  if (!datos.digitos) errores.codigo_oficial = 'Escribe el código oficial.'
  else if (datos.digitos.length !== 12)
    errores.codigo_oficial =
      'El código oficial debe ser ES seguido de 12 dígitos.'

  if (seraActivo && !valorOpcional(datos.tipo_electronico))
    errores.tipo_electronico = 'Elige el identificador electrónico.'

  if (!datos.sexo) errores.sexo = 'Elige el sexo.'

  const errorNacimiento = errorFechaPrecision(
    datos.nacimiento,
    MENSAJES_NACIMIENTO,
  )
  if (errorNacimiento) errores.fecha_nacimiento = errorNacimiento

  if (seraActivo && !valorOpcional(datos.origen))
    errores.origen = 'Elige el origen.'

  if (datos.origen === 'comprada') {
    const errorCompra = errorFechaPrecision(datos.compra, MENSAJES_COMPRA)
    if (seraActivo && datos.compra.precision === 'desconocida') {
      // "Desconocida" no se ofrece en un activo: viene de un alta histórica
      // que ha vuelto a "Sí" y hay que elegir otra a conciencia
      errores.precision_compra = 'Elige la precisión de la fecha de compra.'
    } else if (errorCompra && (seraActivo || !fechaSinEmpezar(datos.compra))) {
      errores.fecha_compra = errorCompra
    }
  }

  if (datos.historica) {
    for (const [campo, mensaje] of Object.entries(erroresBaja(datos.baja))) {
      errores[`baja.${campo}`] = mensaje
    }
  }

  return errores
}

// Etiqueta con "(obligatorio)" solo cuando lo es
const obligatorio = (texto, es) => (es ? `${texto} (obligatorio)` : texto)

// Opciones con "No se sabe" al final cuando el campo no es obligatorio
const conNoSeSabe = (opciones, obligatorioEs) =>
  obligatorioEs ? opciones : [...opciones, OPCION_NO_SE_SABE]

// Errores de la sección Baja, sin el prefijo "baja." (como los usa CamposBaja)
function erroresDeLaBaja(errores) {
  return Object.fromEntries(
    Object.entries(errores)
      .filter(([campo]) => campo.startsWith('baja.'))
      .map(([campo, mensaje]) => [campo.slice('baja.'.length), mensaje]),
  )
}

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
 * Opciones del campo Lote: "Sin lote" y los lotes activos (ya vienen
 * ordenados por nombre). Los archivados no se ofrecen, salvo el lote en el
 * que ya está el animal: así el campo muestra su valor real y se puede
 * editar otro dato sin cambiar el lote.
 * - loteActual: { id, nombre, estado } del lote guardado del animal, o null.
 */
function opcionesLote(lotes, loteActual) {
  const opciones = [
    { valor: '', texto: 'Sin lote' },
    ...lotes
      .filter((lote) => lote.estado === 'activo')
      .map((lote) => ({ valor: lote.id, texto: lote.nombre })),
  ]

  if (loteActual && !opciones.some((o) => o.valor === loteActual.id)) {
    opciones.push({
      valor: loteActual.id,
      texto:
        loteActual.estado === 'archivado'
          ? `${loteActual.nombre} (archivado)`
          : loteActual.nombre,
    })
  }

  return opciones
}

/*
 * Formulario de alta (/rebano/nuevo) y de edición (/rebano/:id/editar).
 * El contenido lleva key: al pasar de un animal a otro empieza de cero.
 */
function FormularioAnimal() {
  const { id } = useParams()
  return <ContenidoFormulario key={id ?? 'nuevo'} id={id ?? null} />
}

function ContenidoFormulario({ id }) {
  const edicion = id !== null
  const navigate = useNavigate()
  const { state } = useLocation()
  const { guardarEnCenso } = useCenso()
  const { lotes, estado: estadoLotes, recargar: recargarLotes } = useLotes()

  // La búsqueda de Rebaño viaja con la navegación (ver la ficha)
  const busquedaRebano = state?.busquedaRebano ?? ''
  const estadoNavegacion = { busquedaRebano }
  const volverA = edicion
    ? `/rebano/${id}`
    : busquedaRebano
      ? `/rebano?${busquedaRebano}`
      : '/rebano'

  // UUID del animal nuevo: se genera una sola vez por formulario, así un
  // reintento tras un fallo de red envía el mismo (y no duplica el animal)
  const [idNuevo] = useState(() => nuevoUuid())
  // Y el de la baja del alta histórica, por lo mismo
  const [idBaja] = useState(() => nuevoUuid())

  // carga: 'cargando' | 'listo' | 'no-existe' | 'error' (solo en edición)
  const [carga, setCarga] = useState(edicion ? 'cargando' : 'listo')
  const [intento, setIntento] = useState(0)
  const [datos, setDatos] = useState(VACIO)
  const [errores, setErrores] = useState({})
  const [errorGeneral, setErrorGeneral] = useState(null)
  const [guardando, setGuardando] = useState(false)
  const guardarCambios = useGuardarCambios(CAMPOS_JUNTOS)
  // Animal tal como se cargó (solo en edición): su estado, su lote y los datos
  // con los que se compara al guardar
  const [original, setOriginal] = useState(null)

  // Elementos a los que se puede llevar el foco, por campo
  const campos = useRef({})
  const refCampo = (nombre) => (elemento) => {
    campos.current[nombre] = elemento
  }
  // Se pone a true al detectar errores: tras pintarlos, se enfoca el primero
  const enfocarError = useRef(false)

  // Edición: carga los datos actuales del animal
  useEffect(() => {
    if (!edicion) return
    let cancelada = false

    obtenerAnimal(id)
      .then((animal) => {
        if (cancelada) return
        setDatos(datosDesdeAnimal(animal))
        setOriginal(animal)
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

  // Lista de lotes para el campo Lote (en segundo plano si ya estaba)
  useEffect(() => {
    recargarLotes()
  }, [recargarLotes])

  // Después de pintar los errores, el foco va al primer campo con error
  // (así el lector de pantalla lee también el mensaje, ya presente)
  useEffect(() => {
    if (!enfocarError.current) return
    enfocarError.current = false
    const primero = ORDEN_CAMPOS.find((campo) => errores[campo])
    campos.current[primero]?.focus()
  }, [errores])

  // Cambia un dato y quita el error que tuviera ese campo
  function cambiar(cambios, campoError) {
    setDatos((actuales) => ({ ...actuales, ...cambios }))
    if (campoError && errores[campoError]) {
      setErrores(({ [campoError]: _quitado, ...resto }) => resto)
    }
  }

  // Cambia una parte del nacimiento (precisión, fecha, mes o año) y quita
  // el error de la fecha
  function cambiarNacimiento(cambios) {
    setDatos((actuales) => ({
      ...actuales,
      nacimiento: { ...actuales.nacimiento, ...cambios },
    }))
    if (errores.fecha_nacimiento) {
      setErrores(({ fecha_nacimiento: _quitado, ...resto }) => resto)
    }
  }

  // Cambia una parte de la compra y quita sus errores
  function cambiarCompra(cambios) {
    setDatos((actuales) => ({
      ...actuales,
      compra: { ...actuales.compra, ...cambios },
    }))
    quitarErrores(['fecha_compra', 'precision_compra'])
  }

  // Quita los errores de varios campos a la vez
  function quitarErrores(nombres) {
    if (!nombres.some((nombre) => errores[nombre])) return
    setErrores((actuales) =>
      Object.fromEntries(
        Object.entries(actuales).filter(([campo]) => !nombres.includes(campo)),
      ),
    )
  }

  // Al dejar de ser comprada, los datos de compra se vacían (la API no los
  // admite en otro origen). Así, al volver a elegir "Comprada", la precisión
  // empieza otra vez en "Fecha exacta"
  function cambiarOrigen(origen) {
    const compra =
      origen === 'comprada'
        ? {}
        : { compra: fechaPrecisionVacia('exacta'), procedencia: '' }
    setDatos((actuales) => ({ ...actuales, origen, ...compra }))
    quitarErrores(['origen', 'precision_compra', 'fecha_compra', 'procedencia'])
  }

  /*
   * "¿Sigue en el rebaño?". Al volver a "Sí", "No se sabe" deja de
   * ofrecerse: si estaba elegido, ninguna opción sale marcada y validar() lo
   * trata como sin elegir, así que hay que elegir a conciencia. Lo mismo con
   * la compra "Desconocida". Los datos de
   * la baja se conservan por si se vuelve a "No", pero no se envían.
   */
  function cambiarSigue(valor) {
    setDatos((actuales) => ({ ...actuales, historica: valor === 'no' }))
    // Los errores de los campos que aparecen o desaparecen
    quitarErrores(
      ORDEN_CAMPOS.filter(
        (campo) => campo === 'lote_id' || campo.startsWith('baja.'),
      ),
    )
  }

  // Cambia una parte de la baja; la fecha y su precisión se corrigen juntas
  function cambiarBaja(cambios) {
    setDatos((actuales) => ({
      ...actuales,
      baja: { ...actuales.baja, ...cambios },
    }))
    quitarErrores(
      Object.keys(cambios).flatMap((campo) =>
        campo === 'fecha'
          ? ['baja.fecha', 'baja.precision_fecha']
          : [`baja.${campo}`],
      ),
    )
  }

  function mostrarErrores(nuevos) {
    enfocarError.current = true
    setErrores(nuevos)
  }

  // Un animal de baja (ya guardado, o en el alta histórica) se registra de
  // memoria: hay menos campos obligatorios y se admite "No se sabe"
  const esBaja = original?.estado === 'baja'
  const seraActivo = edicion ? !esBaja : !datos.historica

  async function guardar(evento) {
    evento.preventDefault()
    if (guardando) return
    setErrorGeneral(null)

    const locales = validar(datos, seraActivo)
    if (Object.keys(locales).length > 0) {
      mostrarErrores(locales)
      return
    }

    setErrores({})
    setGuardando(true)

    try {
      const cuerpo = datosParaEnviar(datos, idBaja)
      const animal = edicion
        ? await guardarCambios(
            datosParaEnviar(datosDesdeAnimal(original)),
            cuerpo,
            (cambios) => actualizarAnimal(id, cambios),
          )
        : await crearAnimal({ id: idNuevo, ...cuerpo })

      // null: no había nada que cambiar y no se ha llamado a la API
      if (animal) guardarEnCenso(animal)
      // replace: el botón atrás desde la ficha no vuelve al formulario
      navigate(`/rebano/${edicion ? id : animal.id}`, {
        replace: true,
        state: estadoNavegacion,
      })
    } catch (error) {
      setGuardando(false)

      if (error instanceof ErrorApi && error.estado === 422) {
        const porCampo = erroresDeApi(error)
        const visibles = Object.fromEntries(
          Object.entries(porCampo).filter(([c]) => ORDEN_CAMPOS.includes(c)),
        )
        const otros = Object.entries(porCampo).filter(
          ([c]) => !ORDEN_CAMPOS.includes(c),
        )
        if (otros.length > 0) setErrorGeneral(otros[0][1])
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

  const titulo = edicion
    ? 'Editar animal'
    : datos.historica
      ? 'Alta histórica'
      : 'Alta de animal'
  const cabecera = (
    <CabeceraPantalla
      titulo={titulo}
      volverA={volverA}
      textoVolver={edicion ? 'Ficha' : 'Rebaño'}
      estadoVolver={estadoNavegacion}
    />
  )

  if (carga === 'cargando') {
    return (
      <>
        {cabecera}
        <p role="status" className="formulario-animal__aviso">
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
          <Aviso variante="error" titulo="Este animal no existe" />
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

  // Lote guardado del animal: el de la lista de lotes (más reciente) o, si
  // aún no ha llegado, el que trae el propio animal
  const loteActual = original?.lote_id
    ? (lotes.find((lote) => lote.id === original.lote_id) ??
      original.lote ??
      null)
    : null
  // Un animal de baja no puede cambiar de lote (lo impide también la API)
  const ayudaLote = esBaja
    ? 'Un animal de baja no se puede cambiar de lote.'
    : estadoLotes !== 'listo' && lotes.length === 0
      ? 'Cargando los lotes…'
      : undefined

  return (
    <>
      {cabecera}

      {/* noValidate: los errores los muestra la app, no el navegador */}
      <form className="formulario-animal" onSubmit={guardar} noValidate>
        {/* Solo en el alta: en la edición, la baja se lleva desde la ficha */}
        {!edicion && (
          <GrupoOpciones
            leyenda="¿Sigue en el rebaño?"
            variante="vertical"
            opciones={OPCIONES_SIGUE}
            valor={datos.historica ? 'no' : 'si'}
            alCambiar={cambiarSigue}
          />
        )}

        <CampoTexto
          ref={refCampo('codigo_oficial')}
          etiqueta="Código oficial (obligatorio)"
          ayuda="Los 12 dígitos del crotal, después de ES."
          icono={PrefijoEs}
          className="formulario-animal__crotal"
          inputMode="numeric"
          autoComplete="off"
          value={agruparDigitos(datos.digitos)}
          onChange={(e) =>
            cambiar(
              { digitos: extraerDigitos(e.target.value) },
              'codigo_oficial',
            )
          }
          error={errores.codigo_oficial}
        />

        <GrupoOpciones
          ref={refCampo('tipo_electronico')}
          leyenda={obligatorio('Identificador electrónico', seraActivo)}
          opciones={conNoSeSabe(OPCIONES_TIPO, seraActivo)}
          valor={datos.tipo_electronico}
          alCambiar={(valor) =>
            cambiar({ tipo_electronico: valor }, 'tipo_electronico')
          }
          error={errores.tipo_electronico}
        />

        <CampoTexto
          ref={refCampo('nombre_o_numero')}
          etiqueta="Nombre o número"
          ayuda="Opcional. El nombre o número que se usa en el día a día."
          maxLength={40}
          value={datos.nombre_o_numero}
          onChange={(e) =>
            cambiar({ nombre_o_numero: e.target.value }, 'nombre_o_numero')
          }
          error={errores.nombre_o_numero}
        />

        <GrupoOpciones
          ref={refCampo('sexo')}
          leyenda="Sexo (obligatorio)"
          opciones={OPCIONES_SEXO}
          valor={datos.sexo}
          alCambiar={(valor) => cambiar({ sexo: valor }, 'sexo')}
          error={errores.sexo}
        />

        {datos.sexo === 'macho' && (
          <div className="formulario-animal__casilla">
            <Casilla
              ref={refCampo('reproductor')}
              checked={datos.reproductor}
              onChange={(e) =>
                cambiar({ reproductor: e.target.checked }, 'reproductor')
              }
            >
              Carnero reproductor
            </Casilla>
            {errores.reproductor && (
              <p className="formulario-animal__error" role="alert">
                <CircleAlert size={18} aria-hidden="true" />
                {errores.reproductor}
              </p>
            )}
          </div>
        )}

        <CampoTexto
          ref={refCampo('raza')}
          etiqueta="Raza"
          ayuda="Opcional."
          maxLength={50}
          value={datos.raza}
          onChange={(e) => cambiar({ raza: e.target.value }, 'raza')}
          error={errores.raza}
        />

        <CampoFechaPrecision
          leyenda="Fecha de nacimiento"
          valor={datos.nacimiento}
          alCambiar={cambiarNacimiento}
          error={errores.fecha_nacimiento}
          errorPrecision={errores.precision_nacimiento}
          refPrecision={refCampo('precision_nacimiento')}
          refFecha={refCampo('fecha_nacimiento')}
        />

        <GrupoOpciones
          ref={refCampo('origen')}
          leyenda={obligatorio('Origen', seraActivo)}
          variante="vertical"
          opciones={conNoSeSabe(OPCIONES_ORIGEN, seraActivo)}
          valor={datos.origen}
          alCambiar={cambiarOrigen}
          error={errores.origen}
        />

        {datos.origen === 'comprada' && (
          <>
            {/* "Desconocida" (sin fecha de compra) solo cuando la compra no
                es obligatoria: alta histórica y animal de baja */}
            <CampoFechaPrecision
              leyenda={
                seraActivo
                  ? 'Fecha de compra (obligatorio)'
                  : 'Fecha de compra (opcional)'
              }
              valor={datos.compra}
              alCambiar={cambiarCompra}
              conDesconocida={!seraActivo}
              etiquetas={ETIQUETAS_COMPRA}
              error={errores.fecha_compra}
              errorPrecision={errores.precision_compra}
              refPrecision={refCampo('precision_compra')}
              refFecha={refCampo('fecha_compra')}
            />

            <CampoTexto
              ref={refCampo('procedencia')}
              etiqueta="Procedencia (opcional)"
              ayuda="Por ejemplo, de quién se compró."
              maxLength={100}
              value={datos.procedencia}
              onChange={(e) =>
                cambiar({ procedencia: e.target.value }, 'procedencia')
              }
              error={errores.procedencia}
            />
          </>
        )}

        <BuscadorAnimal
          ref={refCampo('madre_id')}
          etiqueta="Madre"
          sexo="hembra"
          valor={datos.madre}
          alCambiar={(madre) => cambiar({ madre }, 'madre_id')}
          excluir={edicion ? id : null}
          error={errores.madre_id}
        />

        <BuscadorAnimal
          ref={refCampo('padre_id')}
          etiqueta="Padre"
          sexo="macho"
          valor={datos.padre}
          alCambiar={(padre) => cambiar({ padre }, 'padre_id')}
          excluir={edicion ? id : null}
          error={errores.padre_id}
        />

        {/* En el alta histórica, la baja ocupa el sitio del lote: un animal
            que ya no está no puede estar en un lote */}
        {datos.historica ? (
          <section
            className="formulario-animal__baja"
            aria-labelledby="formulario-animal-baja"
          >
            <h2
              id="formulario-animal-baja"
              className="formulario-animal__seccion"
            >
              Baja
            </h2>
            <CamposBaja
              valor={datos.baja}
              alCambiar={cambiarBaja}
              conPrecision
              errores={erroresDeLaBaja(errores)}
              refCampo={(nombre) => refCampo(`baja.${nombre}`)}
            />
          </section>
        ) : (
          <CampoSeleccion
            ref={refCampo('lote_id')}
            etiqueta="Lote"
            opciones={opcionesLote(lotes, loteActual)}
            value={datos.lote_id}
            onChange={(e) => cambiar({ lote_id: e.target.value }, 'lote_id')}
            disabled={esBaja}
            ayuda={ayudaLote}
            error={errores.lote_id}
          />
        )}

        <AreaTexto
          ref={refCampo('notas')}
          etiqueta="Notas"
          ayuda="Opcional."
          maxLength={2000}
          value={datos.notas}
          onChange={(e) => cambiar({ notas: e.target.value }, 'notas')}
          error={errores.notas}
        />

        {errorGeneral && (
          <Aviso variante="error" titulo="No se ha guardado">
            {errorGeneral}
          </Aviso>
        )}

        <div className="formulario-animal__acciones">
          <Boton type="submit" icono={Save} bloque disabled={guardando}>
            {guardando ? 'Guardando…' : 'Guardar'}
          </Boton>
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
 * "ES" fijo delante de los dígitos. Se pasa a CampoTexto como su "icono":
 * recibe las mismas props que un icono (className, size, aria-hidden).
 */
function PrefijoEs({ className }) {
  return (
    <span
      className={`${className} formulario-animal__prefijo`}
      aria-hidden="true"
    >
      ES
    </span>
  )
}

export default FormularioAnimal
