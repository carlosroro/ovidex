import { useEffect, useRef, useState } from 'react'
import { Download, FileUp, RefreshCw, Upload } from 'lucide-react'
import { importarCarga, validarCarga } from '../api/cargaCenso.js'
import { ErrorApi } from '../api/cliente.js'
import { consultarEstado } from '../api/estado.js'
import { MAX_FILAS } from '../carga/columnas.js'
import { descargarArchivo } from '../carga/descargar.js'
import { leerArchivo } from '../carga/leerArchivo.js'
import {
  generarPlantilla,
  NOMBRE_PLANTILLA,
  TIPO_XLSX,
} from '../carga/plantillaXlsx.js'
import { useCenso } from '../censo/contexto.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import { useLotes } from '../lotes/contexto.js'
import { formatearCrotal } from '../utilidades/crotal.js'
import './CargaCenso.css'

/*
 * Cargar desde Excel (/mas/carga): alta de muchos animales a la vez desde una
 * hoja de cálculo (.xlsx o .csv).
 *
 * El archivo se lee en el navegador (carga/leerArchivo.js) y al servidor
 * solo se envía el texto de las celdas. Pasos ("paso"):
 * - 'inicio': explicación, plantilla y elegir el archivo;
 * - 'leyendo': leyendo el archivo y comprobando las filas con el servidor;
 * - 'error-servidor': no se ha podido comprobar (con reintento);
 * - 'vista-previa': resultado de cada fila, sin guardar nada todavía;
 * - 'hecho': resumen de lo guardado.
 *
 * Las filas leídas se guardan solo en el estado de la pantalla: al salir,
 * la carga a medias se pierde.
 */

// Animales en singular o plural: "1 animal", "3 animales"
const animales = (n) => (n === 1 ? '1 animal' : `${n} animales`)

const OPCIONES_FILTRO = (resumen) => [
  { valor: 'errores', texto: `Con errores (${resumen.con_errores})` },
  { valor: 'omitidas', texto: `Se omiten (${resumen.ya_existen})` },
  { valor: 'todas', texto: `Todas (${resumen.total})` },
]

const RESULTADO_DE_FILTRO = { errores: 'error', omitidas: 'ya_existe' }

// Filtro con el que empieza la vista previa
const filtroInicial = (resumen) =>
  resumen.con_errores > 0 ? 'errores' : 'todas'

// Mensaje de un error del servidor al comprobar o al guardar
function mensajeDeError(error) {
  if (error instanceof ErrorApi && error.tipo === 'red') {
    return 'No se puede conectar con el servidor. Comprueba que estás en la wifi de casa y que el servidor está encendido.'
  }
  return error instanceof ErrorApi && error.datos?.message
    ? error.datos.message
    : 'El servidor ha respondido con un error.'
}

function CargaCenso() {
  const { recargar: recargarCenso } = useCenso()
  const { lotes, recargar: recargarLotes } = useLotes()

  // Conexión con el servidor: 'comprobando' | 'ok' | 'sin-conexion'
  const [conexion, setConexion] = useState('comprobando')
  const [intentoConexion, setIntentoConexion] = useState(0)

  const [paso, setPaso] = useState('inicio')
  const [nombreArchivo, setNombreArchivo] = useState('')
  // Lo leído del archivo: { filas, desconocidas }
  const [leido, setLeido] = useState(null)
  // Respuesta de la comprobación: { resumen, filas }
  const [resultado, setResultado] = useState(null)
  const [filtro, setFiltro] = useState('todas')
  const [errorArchivo, setErrorArchivo] = useState(null)
  const [errorServidor, setErrorServidor] = useState(null)
  // Aviso en la vista previa (el censo cambió, no se pudo guardar…)
  const [avisoVistaPrevia, setAvisoVistaPrevia] = useState(null)
  const [enviando, setEnviando] = useState(false)
  const [guardado, setGuardado] = useState(null)

  const entradaArchivo = useRef(null)
  // Evita enviar dos veces la carga con una doble pulsación (el estado
  // "enviando" tarda un pintado en desactivar el botón)
  const enviandoAhora = useRef(false)

  // Al entrar (y al reintentar): ¿responde el servidor?
  useEffect(() => {
    const controlador = new AbortController()
    consultarEstado(controlador.signal).then((estado) => {
      if (!controlador.signal.aborted) {
        setConexion(estado === 'ok' ? 'ok' : 'sin-conexion')
      }
    })
    return () => controlador.abort()
  }, [intentoConexion])

  // Lotes para el desplegable de la plantilla
  useEffect(() => {
    recargarLotes()
  }, [recargarLotes])

  function descargarPlantilla() {
    descargarArchivo(generarPlantilla(lotes), NOMBRE_PLANTILLA, TIPO_XLSX)
  }

  function elegirArchivo() {
    entradaArchivo.current?.click()
  }

  // Comprueba las filas con el servidor y muestra la vista previa
  async function comprobar(filas) {
    setPaso('leyendo')
    setErrorServidor(null)
    try {
      const respuesta = await validarCarga(filas)
      setResultado(respuesta)
      setFiltro(filtroInicial(respuesta.resumen))
      setPaso('vista-previa')
      return true
    } catch (error) {
      // 422: la carga entera no es válida (no debería pasar si el archivo
      // se ha leído aquí): como un error del archivo
      if (error instanceof ErrorApi && error.estado === 422) {
        setErrorArchivo(error.datos?.errors?.filas?.[0] ?? error.message)
        setPaso('inicio')
      } else {
        setErrorServidor(mensajeDeError(error))
        setPaso('error-servidor')
      }
      return false
    }
  }

  async function alElegirArchivo(evento) {
    const archivo = evento.target.files?.[0]
    // Se vacía para poder volver a elegir el mismo archivo después de
    // corregirlo
    evento.target.value = ''
    if (!archivo) return

    setNombreArchivo(archivo.name)
    setErrorArchivo(null)
    setAvisoVistaPrevia(null)
    setPaso('leyendo')

    const lectura = await leerArchivo(archivo)
    if (lectura.error) {
      setErrorArchivo(lectura.error)
      setPaso('inicio')
      return
    }

    setLeido(lectura)
    await comprobar(lectura.filas)
  }

  async function confirmar() {
    if (enviandoAhora.current) return
    enviandoAhora.current = true
    setEnviando(true)
    setAvisoVistaPrevia(null)

    try {
      const respuesta = await importarCarga(leido.filas)

      if (respuesta.tipo === 'hecho') {
        setGuardado(respuesta.resumen)
        setPaso('hecho')
        recargarCenso()
      } else if (respuesta.tipo === 'errores') {
        // El censo cambió desde la vista previa: se vuelve a ella con los
        // errores nuevos
        setResultado(respuesta.resultado)
        setFiltro(filtroInicial(respuesta.resultado.resumen))
        setAvisoVistaPrevia({
          variante: 'error',
          titulo: 'No se ha guardado nada',
          detalle:
            'El censo ha cambiado desde la comprobación y ahora hay filas con errores.',
        })
      } else {
        // 409: otra carga guardó a la vez algún crotal. Se vuelve a
        // comprobar, para ver cómo queda ahora
        const comprobado = await comprobar(leido.filas)
        if (comprobado) {
          setAvisoVistaPrevia({
            variante: 'aviso',
            titulo: 'No se ha guardado nada',
            detalle: `${respuesta.mensaje} Ya se ha vuelto a comprobar: revisa el resultado y vuelve a confirmar.`,
          })
        }
      }
    } catch (error) {
      setAvisoVistaPrevia({
        variante: 'error',
        titulo: 'No se ha podido confirmar la carga',
        detalle: `${mensajeDeError(error)} Vuelve a intentarlo: si algún animal llegó a guardarse, no se repetirá.`,
      })
    } finally {
      enviandoAhora.current = false
      setEnviando(false)
    }
  }

  function empezarDeNuevo() {
    setPaso('inicio')
    setLeido(null)
    setResultado(null)
    setGuardado(null)
    setAvisoVistaPrevia(null)
    setErrorArchivo(null)
  }

  const sinConexion = conexion === 'sin-conexion'

  return (
    <>
      <CabeceraPantalla
        titulo="Cargar desde Excel"
        volverA="/mas"
        textoVolver="Más"
      />

      {/* El selector de archivos del navegador: se abre con los botones */}
      <input
        ref={entradaArchivo}
        type="file"
        accept=".xlsx,.csv"
        aria-label="Archivo de la carga"
        className="carga__entrada"
        tabIndex={-1}
        onChange={alElegirArchivo}
        disabled={conexion !== 'ok'}
      />

      <div className="carga">
        {paso === 'inicio' && (
          <Inicio
            conexion={conexion}
            errorArchivo={errorArchivo}
            alDescargar={descargarPlantilla}
            alElegir={elegirArchivo}
            alReintentarConexion={() => {
              setConexion('comprobando')
              setIntentoConexion((n) => n + 1)
            }}
          />
        )}

        {paso === 'leyendo' && (
          <p role="status" className="carga__estado">
            Leyendo y comprobando {nombreArchivo}…
          </p>
        )}

        {paso === 'error-servidor' && (
          <>
            <Aviso
              variante="error"
              titulo="No se han podido comprobar las filas"
            >
              {errorServidor}
            </Aviso>
            <Boton
              icono={RefreshCw}
              bloque
              onClick={() => comprobar(leido.filas)}
            >
              Reintentar
            </Boton>
            <Boton variante="secundario" bloque onClick={empezarDeNuevo}>
              Elegir otro archivo
            </Boton>
          </>
        )}

        {paso === 'vista-previa' && (
          <VistaPrevia
            nombreArchivo={nombreArchivo}
            desconocidas={leido.desconocidas}
            resultado={resultado}
            filtro={filtro}
            alFiltrar={setFiltro}
            aviso={avisoVistaPrevia}
            enviando={enviando}
            sinConexion={sinConexion}
            alConfirmar={confirmar}
            alElegirOtro={elegirArchivo}
          />
        )}

        {paso === 'hecho' && (
          <>
            <Aviso variante="correcto" titulo="Carga terminada">
              Se han creado {animales(guardado.creados)}: {guardado.activos} en
              el rebaño y {guardado.bajas} de baja.
              {guardado.omitidos > 0 &&
                ` Se han omitido ${guardado.omitidos} que ya estaban en el censo.`}
            </Aviso>
            <Boton to="/rebano" bloque>
              Ir a Rebaño
            </Boton>
            <Boton variante="secundario" bloque onClick={empezarDeNuevo}>
              Cargar otro archivo
            </Boton>
          </>
        )}
      </div>
    </>
  )
}

/*
 * Paso inicial: qué es, la plantilla y el botón para elegir el archivo. Sin
 * conexión no se puede elegir: las filas se comprueban en el servidor.
 */
function Inicio({
  conexion,
  errorArchivo,
  alDescargar,
  alElegir,
  alReintentarConexion,
}) {
  return (
    <>
      <div className="carga__explicacion">
        <p>
          Da de alta muchos animales a la vez desde una hoja de cálculo (.xlsx o
          .csv): una fila por animal. Antes de guardar nada verás el resultado
          de cada fila, y solo se guarda si ninguna tiene errores.
        </p>
        <p>
          Las filas cuyo crotal ya está en el censo se omiten, así que puedes
          volver a cargar el mismo archivo sin repetir animales. Como mucho,{' '}
          {MAX_FILAS} filas por archivo.
        </p>
      </div>

      <Boton
        variante="secundario"
        icono={Download}
        bloque
        onClick={alDescargar}
      >
        Descargar plantilla
      </Boton>

      {conexion === 'sin-conexion' && (
        <>
          <Aviso
            variante="aviso"
            titulo="La carga necesita conexión con el servidor"
          >
            Las filas se comprueban en el servidor antes de guardarlas.
            Comprueba que estás en la wifi de casa y que el servidor está
            encendido.
          </Aviso>
          <Boton
            variante="secundario"
            icono={RefreshCw}
            bloque
            onClick={alReintentarConexion}
          >
            Volver a comprobar la conexión
          </Boton>
        </>
      )}

      {errorArchivo && (
        <Aviso variante="error" titulo="No se puede usar este archivo">
          {errorArchivo}
        </Aviso>
      )}

      <Boton
        icono={FileUp}
        bloque
        onClick={alElegir}
        disabled={conexion !== 'ok'}
      >
        {conexion === 'comprobando'
          ? 'Comprobando la conexión…'
          : 'Elegir archivo'}
      </Boton>
    </>
  )
}

/*
 * Vista previa: resumen, filtro, filas y el botón para confirmar. Solo se
 * puede confirmar si ninguna fila tiene errores y hay algún animal nuevo.
 */
function VistaPrevia({
  nombreArchivo,
  desconocidas,
  resultado,
  filtro,
  alFiltrar,
  aviso,
  enviando,
  sinConexion,
  alConfirmar,
  alElegirOtro,
}) {
  const { resumen } = resultado
  const conErrores = resumen.con_errores > 0
  const puedeCargar = !conErrores && resumen.nuevas > 0 && !sinConexion

  const visibles =
    filtro === 'todas'
      ? resultado.filas
      : resultado.filas.filter(
          (fila) => fila.resultado === RESULTADO_DE_FILTRO[filtro],
        )

  return (
    <>
      <h2 className="carga__archivo">{nombreArchivo}</h2>

      {aviso && (
        <Aviso variante={aviso.variante} titulo={aviso.titulo}>
          {aviso.detalle}
        </Aviso>
      )}

      {desconocidas.length > 0 && (
        <Aviso variante="aviso" titulo="Hay columnas que no se usan">
          {desconocidas.length === 1
            ? `La columna "${desconocidas[0]}" no se usa: se ignora.`
            : `Las columnas ${desconocidas.map((t) => `"${t}"`).join(', ')} no se usan: se ignoran.`}
        </Aviso>
      )}

      <ul className="carga__resumen" aria-label="Resumen">
        <li>
          <strong>{animales(resumen.nuevas)} nuevos</strong> ({resumen.activas}{' '}
          en el rebaño y {resumen.bajas} de baja)
        </li>
        <li>{resumen.ya_existen} ya en el censo (se omiten)</li>
        <li className={conErrores ? 'carga__resumen-errores' : undefined}>
          {resumen.con_errores} con errores
        </li>
      </ul>

      {!conErrores && resumen.nuevas === 0 && (
        <Aviso titulo="No hay animales nuevos">
          Todas las filas del archivo ya están en el censo.
        </Aviso>
      )}

      <GrupoOpciones
        leyenda="Mostrar"
        opciones={OPCIONES_FILTRO(resumen)}
        valor={filtro}
        alCambiar={alFiltrar}
      />

      {visibles.length === 0 ? (
        <p className="carga__estado">Ninguna fila.</p>
      ) : (
        <ul className="carga__filas" aria-label="Filas del archivo">
          {visibles.map((fila) => (
            <FilaResultado key={fila.fila} fila={fila} />
          ))}
        </ul>
      )}

      <div className="carga__acciones">
        {conErrores && (
          <Aviso
            variante="error"
            titulo="Corrige el archivo y vuelve a subirlo"
          >
            No se guardará nada mientras haya filas con errores.
          </Aviso>
        )}
        <Boton
          icono={Upload}
          bloque
          onClick={alConfirmar}
          disabled={!puedeCargar || enviando}
        >
          {enviando ? 'Cargando…' : `Cargar ${animales(resumen.nuevas)}`}
        </Boton>
        <Boton
          variante="secundario"
          icono={FileUp}
          bloque
          onClick={alElegirOtro}
          disabled={enviando}
        >
          Elegir otro archivo
        </Boton>
      </div>
    </>
  )
}

/* Una fila de la vista previa: número, crotal, tipo y errores o aviso. */
function FilaResultado({ fila }) {
  const errores = Object.entries(fila.errores)
  const crotal = fila.codigo_oficial
    ? formatearCrotal(fila.codigo_oficial)
    : 'Sin crotal'

  return (
    <li className={`carga__fila carga__fila--${fila.resultado}`}>
      <div className="carga__fila-cabecera">
        <span className="carga__fila-numero">Fila {fila.fila}</span>
        <span className="carga__fila-crotal">{crotal}</span>
        <Etiqueta pequena variante={fila.tipo === 'baja' ? 'aviso' : 'neutra'}>
          {fila.tipo === 'baja' ? 'De baja' : 'En el rebaño'}
        </Etiqueta>
      </div>
      {fila.resultado === 'ya_existe' && (
        <p className="carga__fila-detalle">Ya está en el censo, se omite</p>
      )}
      {errores.length > 0 && (
        <ul className="carga__fila-errores">
          {errores.flatMap(([columna, mensajes]) =>
            mensajes.map((mensaje) => (
              <li key={`${columna}-${mensaje}`}>
                <strong>{columna}:</strong> {mensaje}
              </li>
            )),
          )}
        </ul>
      )}
    </li>
  )
}

export default CargaCenso
