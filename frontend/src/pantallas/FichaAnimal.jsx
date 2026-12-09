import { useCallback, useEffect, useState } from 'react'
import {
  ChevronLeft,
  CircleHelp,
  CircleMinus,
  Clock,
  Pencil,
  RefreshCw,
  Undo2,
} from 'lucide-react'
import { Link, useLocation, useParams } from 'react-router'
import { obtenerAnimal } from '../api/animales.js'
import { anularBaja } from '../api/bajas.js'
import { ErrorApi } from '../api/cliente.js'
import { borrarFoto } from '../api/fotos.js'
import {
  explicacionAnular,
  resultadoAnulacion,
} from '../bajas/textosAnulacion.js'
import { useCenso } from '../censo/contexto.js'
import DialogoConfirmar from '../componentes/DialogoConfirmar.jsx'
import {
  fotoDeTipo,
  fotosDeGaleria,
  fotosParaVisor,
} from '../fotos/fotosAnimal.js'
import GaleriaFotos from '../fotos/GaleriaFotos.jsx'
import HuecoFoto from '../fotos/HuecoFoto.jsx'
import { useSubidasFotos } from '../fotos/useSubidasFotos.js'
import VisorFotos from '../fotos/VisorFotos.jsx'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import Pestanas from '../componentes/Pestanas.jsx'
import { formatearCrotal } from '../utilidades/crotal.js'
import {
  calcularEdad,
  formatearFecha,
  formatearFechaConPrecision,
  formatearNacimiento,
} from '../utilidades/fechas.js'
import {
  fechaDeBaja,
  NO_CONSTA,
  TEXTOS_CAUSA_MUERTE,
  TEXTOS_ESTADO,
  TEXTOS_MOTIVO_BAJA,
  TEXTOS_ORIGEN,
  TEXTOS_SEXO,
  TEXTOS_TIPO_ELECTRONICO,
  textoEnlaceAnimal,
  tipoDeAnimal,
  tituloAnimal,
} from '../utilidades/textosAnimal.js'
import '../componentes/CabeceraPantalla.css'
import './FichaAnimal.css'

/*
 * Ficha de un animal (/rebano/:id), tipo DNI.
 *
 * El contenido lleva key={id}: al pasar de una ficha a otra (por ejemplo, a
 * la de la madre), React lo crea de nuevo, así que la carga, los errores y la
 * pestaña elegida empiezan de cero sin código extra.
 */
function FichaAnimal() {
  const { id } = useParams()
  return <ContenidoFicha key={id} id={id} />
}

function ContenidoFicha({ id }) {
  const { state } = useLocation()
  // estado: 'cargando' | 'listo' | 'no-existe' | 'error'
  const [carga, setCarga] = useState({ estado: 'cargando', animal: null })
  const [intento, setIntento] = useState(0)
  const [pestana, setPestana] = useState('datos')

  // La búsqueda de Rebaño viaja de pantalla en pantalla (también al ir a la
  // madre o al padre) para que "Rebaño" vuelva a la lista como estaba
  const busquedaRebano = state?.busquedaRebano ?? ''
  const volverA = busquedaRebano ? `/rebano?${busquedaRebano}` : '/rebano'
  const estadoNavegacion = { busquedaRebano }

  useEffect(() => {
    let cancelada = false

    obtenerAnimal(id)
      .then((animal) => {
        if (!cancelada) setCarga({ estado: 'listo', animal })
      })
      .catch((error) => {
        if (cancelada) return
        const noExiste = error instanceof ErrorApi && error.estado === 404
        setCarga({ estado: noExiste ? 'no-existe' : 'error', animal: null })
      })

    return () => {
      cancelada = true
    }
  }, [id, intento])

  function reintentar() {
    setCarga({ estado: 'cargando', animal: null })
    setIntento((n) => n + 1)
  }

  // ---- Fotos ----

  // Tras cada subida, la cola recarga la ficha y la deja aquí
  const alActualizar = useCallback(
    (actualizado) => setCarga({ estado: 'listo', animal: actualizado }),
    [],
  )
  const fotos = useSubidasFotos(id, alActualizar)

  // Posición de la foto abierta en el visor, o null si está cerrado
  const [indiceVisor, setIndiceVisor] = useState(null)
  const cerrarVisor = useCallback(() => setIndiceVisor(null), [])

  const { animal } = carga
  const listaFotos = animal?.fotos ?? []
  const fotosVisor = fotosParaVisor(listaFotos)

  function abrirFoto(foto) {
    setIndiceVisor(fotosVisor.findIndex((otra) => otra.id === foto.id))
  }

  // Desde el visor: se cierra y la foto nueva entra en la cola
  function sustituir(tipo, archivos) {
    setIndiceVisor(null)
    fotos.anadir(archivos, tipo)
  }

  /*
   * Borra una foto de la galería. Si el servidor no puede, el error llega al
   * visor, que lo muestra. Si puede, la foto se quita de la ficha en el acto
   * (aunque falle la recarga posterior) y después se recarga la ficha.
   */
  async function borrar(foto) {
    await borrarFoto(foto.id)
    setCarga((actual) => ({
      ...actual,
      animal: {
        ...actual.animal,
        fotos: actual.animal.fotos.filter((otra) => otra.id !== foto.id),
      },
    }))
    await fotos.recargar()
  }

  // ---- Anular la baja ----

  const { guardarEnCenso } = useCenso()
  const [anulacion, setAnulacion] = useState({
    abierta: false,
    ocupada: false,
    error: null,
  })
  // Mensaje tras anular: qué ha pasado (y si se ha quedado sin lote)
  const [resultado, setResultado] = useState(null)

  async function anular() {
    setAnulacion({ abierta: true, ocupada: true, error: null })
    try {
      const actualizado = await anularBaja(animal.baja.id)
      guardarEnCenso(actualizado)
      setResultado(resultadoAnulacion(animal, actualizado))
      setCarga({ estado: 'listo', animal: actualizado })
      setAnulacion({ abierta: false, ocupada: false, error: null })
    } catch (error) {
      setAnulacion({
        abierta: true,
        ocupada: false,
        error:
          error instanceof ErrorApi && error.tipo === 'red'
            ? 'No se puede conectar con el servidor. Vuelve a intentarlo.'
            : 'No se ha podido anular la baja. Vuelve a intentarlo.',
      })
    }
  }

  return (
    <>
      <div className="ficha__barra">
        <Link to={volverA} className="cabecera__volver">
          <ChevronLeft size={22} strokeWidth={2.4} aria-hidden="true" />
          Rebaño
        </Link>
        {animal && (
          <Boton
            variante="secundario"
            icono={Pencil}
            to={`/rebano/${animal.id}/editar`}
            state={estadoNavegacion}
          >
            Editar
          </Boton>
        )}
      </div>

      {carga.estado === 'cargando' && (
        <p role="status" className="ficha__cargando">
          Cargando la ficha…
        </p>
      )}

      {carga.estado === 'no-existe' && (
        <>
          <h1 className="solo-lectores">Animal no encontrado</h1>
          <EstadoVacio icono={CircleHelp} titulo="Este animal no existe">
            Puede que la dirección esté mal escrita.
          </EstadoVacio>
          <Boton variante="secundario" to="/rebano" bloque>
            Ir a Rebaño
          </Boton>
        </>
      )}

      {carga.estado === 'error' && (
        <>
          <h1 className="solo-lectores">Ficha del animal</h1>
          <Aviso variante="error" titulo="No se puede cargar la ficha">
            Comprueba que estás en la wifi de casa y que el servidor está
            encendido.
          </Aviso>
          <Boton
            variante="secundario"
            icono={RefreshCw}
            bloque
            onClick={reintentar}
          >
            Reintentar
          </Boton>
        </>
      )}

      {carga.estado === 'listo' && (
        <>
          {resultado && (
            <Aviso variante="correcto" titulo="Baja anulada">
              {resultado}
            </Aviso>
          )}
          <TarjetaDni
            animal={animal}
            huecos={['cara', 'costado'].map((tipo) => (
              <HuecoFoto
                key={tipo}
                tipo={tipo}
                foto={fotoDeTipo(listaFotos, tipo)}
                // Si se han elegido varias seguidas, se muestra la última
                subida={fotos.subidas.findLast((s) => s.tipo === tipo)}
                alElegir={(archivos) => fotos.anadir(archivos, tipo)}
                alAbrir={() => abrirFoto(fotoDeTipo(listaFotos, tipo))}
                alReintentar={fotos.reintentar}
                alQuitar={fotos.quitar}
              />
            ))}
          />
          {animal.estado === 'baja' && animal.baja && (
            <BloqueBaja
              animal={animal}
              estadoNavegacion={estadoNavegacion}
              alAnular={() =>
                setAnulacion({ abierta: true, ocupada: false, error: null })
              }
            />
          )}
          <DialogoConfirmar
            abierto={anulacion.abierta}
            titulo="¿Anular la baja?"
            textoAccion="Anular baja"
            alConfirmar={anular}
            alCancelar={() =>
              setAnulacion({ abierta: false, ocupada: false, error: null })
            }
            ocupado={anulacion.ocupada}
            error={anulacion.error}
          >
            <p>{explicacionAnular(animal)}</p>
          </DialogoConfirmar>
          <Pestanas
            etiqueta="Secciones de la ficha"
            seleccionada={pestana}
            alCambiar={setPestana}
            pestanas={[
              {
                id: 'datos',
                texto: 'Datos',
                contenido: (
                  <PestanaDatos
                    animal={animal}
                    estadoNavegacion={estadoNavegacion}
                    galeria={
                      <GaleriaFotos
                        fotos={fotosDeGaleria(listaFotos)}
                        subidas={fotos.subidas.filter(
                          (s) => s.tipo === 'galeria',
                        )}
                        progreso={fotos.progreso}
                        alElegir={(archivos) =>
                          fotos.anadir(archivos, 'galeria')
                        }
                        alAbrir={abrirFoto}
                        alReintentar={fotos.reintentar}
                        alQuitar={fotos.quitar}
                      />
                    }
                  />
                ),
              },
              {
                id: 'reproduccion',
                texto: 'Reproducción',
                textoCorto: 'Reproduc.',
                contenido: <Proximamente />,
              },
              { id: 'sanidad', texto: 'Sanidad', contenido: <Proximamente /> },
              {
                id: 'historial',
                texto: 'Historial',
                contenido: <Proximamente />,
              },
            ]}
          />
          <PieModificacion animal={animal} />
          <VisorFotos
            fotos={fotosVisor}
            indice={indiceVisor}
            alCambiarIndice={setIndiceVisor}
            alCerrar={cerrarVisor}
            alSustituir={sustituir}
            alBorrar={borrar}
          />
        </>
      )}
    </>
  )
}

/*
 * Tarjeta principal: huecos de las fotos de cara y costado, tipo, nombre,
 * estado, código oficial destacado y etiquetas.
 */
function TarjetaDni({ animal, huecos }) {
  const edad = calcularEdad(
    animal.fecha_nacimiento,
    animal.precision_nacimiento,
  )
  const activa = animal.estado === 'activa'

  return (
    <section className="ficha-dni" aria-labelledby="ficha-titulo">
      <div className="ficha-dni__fotos">{huecos}</div>

      <div className="ficha-dni__datos">
        <div className="ficha-dni__cabecera">
          <div className="ficha-dni__nombre">
            <p className="ficha-dni__tipo">{tipoDeAnimal(animal)}</p>
            <h1 id="ficha-titulo">{tituloAnimal(animal)}</h1>
          </div>
          <Etiqueta variante={activa ? 'principal' : 'neutra'}>
            {TEXTOS_ESTADO[animal.estado]}
          </Etiqueta>
        </div>

        <div className="ficha-dni__codigo">
          <p className="ficha-dni__codigo-titulo">Código oficial</p>
          <p className="ficha-dni__codigo-valor">
            {formatearCrotal(animal.codigo_oficial)}
          </p>
        </div>

        <ul className="ficha-dni__etiquetas" aria-label="Resumen">
          <li>
            <Etiqueta>{TEXTOS_SEXO[animal.sexo]}</Etiqueta>
          </li>
          {edad && (
            <li>
              <Etiqueta>{edad}</Etiqueta>
            </li>
          )}
          {/* En un alta histórica puede no saberse */}
          {animal.tipo_electronico && (
            <li>
              <Etiqueta>
                {TEXTOS_TIPO_ELECTRONICO[animal.tipo_electronico]}
              </Etiqueta>
            </li>
          )}
          {animal.reproductor && (
            <li>
              <Etiqueta variante="principal">Reproductor</Etiqueta>
            </li>
          )}
        </ul>
      </div>
    </section>
  )
}

/*
 * Pestaña Datos: lista de definición (<dl>), la forma correcta de presentar
 * pares "nombre: valor". Madre y padre son enlaces a sus fichas. Después, la
 * galería de fotos y las notas, como en el mockup.
 */
function PestanaDatos({ animal, estadoNavegacion, galeria }) {
  const progenitor = (otro) =>
    otro ? (
      <Link to={`/rebano/${otro.id}`} state={estadoNavegacion}>
        {textoEnlaceAnimal(otro)}
      </Link>
    ) : (
      '—'
    )

  // Lote: enlace a su pantalla; "(archivado)" si lo está (una baja puede
  // seguir en un lote ya archivado)
  const lote = animal.lote ? (
    <>
      <Link to={`/rebano/lotes/${animal.lote.id}`}>{animal.lote.nombre}</Link>
      {animal.lote.estado === 'archivado' && ' (archivado)'}
    </>
  ) : (
    'Sin lote'
  )

  // Datos de compra: solo en los comprados (con un guion si no se saben). La
  // compra se muestra como el nacimiento ("06/2023 (aprox.)")
  const compra =
    animal.origen === 'comprada'
      ? [
          [
            'Compra',
            animal.fecha_compra
              ? formatearFechaConPrecision(
                  animal.fecha_compra,
                  animal.precision_compra ?? 'exacta',
                )
              : '—',
          ],
          ['Procedencia', animal.procedencia || '—'],
        ]
      : []

  const filas = [
    ['Lote', lote],
    ['Raza', animal.raza || '—'],
    [
      'Nacimiento',
      formatearNacimiento(animal.fecha_nacimiento, animal.precision_nacimiento),
    ],
    // En un alta histórica el origen puede no saberse
    ['Origen', TEXTOS_ORIGEN[animal.origen] ?? NO_CONSTA],
    ...compra,
    ['Madre', progenitor(animal.madre)],
    ['Padre', progenitor(animal.padre)],
  ]

  return (
    <div className="ficha-datos">
      <dl className="ficha-datos__lista">
        {filas.map(([nombre, valor]) => (
          <div key={nombre} className="ficha-datos__fila">
            <dt>{nombre}</dt>
            <dd>{valor}</dd>
          </div>
        ))}
      </dl>

      {galeria}

      {animal.notas && (
        <section className="ficha-datos__notas" aria-labelledby="ficha-notas">
          <h2 id="ficha-notas">Notas</h2>
          <p>{animal.notas}</p>
        </section>
      )}

      {/* Al final, lejos de "Editar", para no pulsarlo sin querer */}
      {animal.estado === 'activa' && (
        <Boton
          variante="peligro"
          icono={CircleMinus}
          to={`/rebano/${animal.id}/baja`}
          state={estadoNavegacion}
          bloque
        >
          Dar de baja
        </Boton>
      )}
    </div>
  )
}

/*
 * Bloque "De baja", bajo la tarjeta principal: los datos de la baja vigente
 * (lista de definición, como la pestaña Datos), quién la registró y los
 * botones para corregirla o anularla.
 */
function BloqueBaja({ animal, estadoNavegacion, alAnular }) {
  const { baja } = animal
  const filas = [
    ['Motivo', TEXTOS_MOTIVO_BAJA[baja.motivo]],
    ['Fecha', fechaDeBaja(baja)],
    ...(baja.causa ? [['Causa', TEXTOS_CAUSA_MUERTE[baja.causa]]] : []),
  ]

  return (
    <section className="ficha-baja" aria-labelledby="ficha-baja-titulo">
      <h2 id="ficha-baja-titulo" className="ficha-baja__titulo">
        De baja
      </h2>

      <dl className="ficha-datos__lista">
        {filas.map(([nombre, valor]) => (
          <div key={nombre} className="ficha-datos__fila">
            <dt>{nombre}</dt>
            <dd>{valor}</dd>
          </div>
        ))}
      </dl>

      {baja.detalle && <p className="ficha-baja__detalle">{baja.detalle}</p>}

      {baja.creado_por && (
        <p className="ficha-baja__autor">
          Registrada por {baja.creado_por.nombre}
        </p>
      )}

      <div className="ficha-baja__acciones">
        <Boton
          variante="secundario"
          icono={Pencil}
          to={`/rebano/${animal.id}/baja/editar`}
          state={estadoNavegacion}
        >
          Corregir
        </Boton>
        <Boton variante="secundario" icono={Undo2} onClick={alAnular}>
          Anular baja
        </Boton>
      </div>
    </section>
  )
}

function Proximamente() {
  return (
    <EstadoVacio icono={Clock} titulo="Próximamente">
      Esta sección llegará en una próxima versión.
    </EstadoVacio>
  )
}

/*
 * "Modificada por {nombre} · dd/mm/aaaa". Si el usuario ya no existe, solo
 * la fecha.
 */
function PieModificacion({ animal }) {
  const fecha = formatearFecha(animal.updated_at)
  const autor = animal.modificado_por?.nombre

  return (
    <p className="ficha__pie">
      {autor ? `Modificada por ${autor} · ${fecha}` : `Modificada el ${fecha}`}
    </p>
  )
}

export default FichaAnimal
