import { useCallback, useEffect, useRef, useState } from 'react'
import { ChevronRight, CircleCheck, Flag, RefreshCw } from 'lucide-react'
import { obtenerAnimal } from '../api/animales.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import { useCenso } from '../censo/contexto.js'
import { animalesSinFotos } from '../censo/fotosPendientes.js'
import { fotoDeTipo, fotosParaVisor } from '../fotos/fotosAnimal.js'
import HuecoFoto from '../fotos/HuecoFoto.jsx'
import { useSubidasFotos } from '../fotos/useSubidasFotos.js'
import VisorFotos from '../fotos/VisorFotos.jsx'
import { formatearCrotal } from '../utilidades/crotal.js'
import { tipoDeAnimal, tituloAnimal } from '../utilidades/textosAnimal.js'
import './FichaAnimal.css'
import './RecorridoSinFotos.css'

/*
 * Recorrido "Ovejas sin fotos" (/rebano/sin-fotos): pasa de uno en uno por
 * los animales activos a los que les falta la foto de cara, la de costado o
 * las dos, para completarlas sobre el terreno.
 *
 * - La lista se fija al entrar (en cuanto el censo está cargado): completar
 *   un animal no lo saca del recorrido mientras se está en él.
 * - Si se recarga la página, se empieza de nuevo con los que siguen
 *   pendientes (los ya completados ya no aparecen).
 */
function RecorridoSinFotos() {
  const { animales, estado, recargar } = useCenso()
  // Identificadores de los animales del recorrido, o null hasta fijarla
  const [lista, setLista] = useState(null)
  const [posicion, setPosicion] = useState(0)

  // Como en Rebaño: al entrar se pide el censo (en segundo plano si ya está)
  useEffect(() => {
    recargar()
  }, [recargar])

  // Se fija la lista la primera vez que el censo está listo (ajuste de
  // estado durante el pintado, permitido por React)
  if (lista === null && estado === 'listo') {
    setLista(animalesSinFotos(animales).map((animal) => animal.id))
  }

  const enCurso = lista !== null && posicion < lista.length

  return (
    <>
      <CabeceraPantalla
        titulo="Ovejas sin fotos"
        subtitulo={enCurso ? `${posicion + 1} de ${lista.length}` : undefined}
        volverA="/rebano"
        textoVolver="Rebaño"
      />

      {lista === null && estado !== 'error' && (
        <p role="status" className="recorrido__cargando">
          Cargando el rebaño…
        </p>
      )}

      {lista === null && estado === 'error' && (
        <ErrorCarga
          titulo="No se puede cargar el rebaño"
          alReintentar={recargar}
        />
      )}

      {enCurso && (
        <PasoRecorrido
          key={lista[posicion]}
          id={lista[posicion]}
          // Al pasar de un animal a otro, el foco va a su nombre (para quien
          // usa lector de pantalla); al entrar en la pantalla, no
          enfocar={posicion > 0}
          alSiguiente={() => setPosicion((n) => n + 1)}
        />
      )}

      {lista !== null && !enCurso && (
        <Final quedan={animalesSinFotos(animales).length} />
      )}
    </>
  )
}

/*
 * Un animal del recorrido: su nombre, su crotal destacado y los huecos de
 * cara y costado (los mismos de la ficha), con "Siguiente" y "Ver ficha".
 * Lleva key={id}: con cada animal empieza de cero (carga, visor, cola).
 */
function PasoRecorrido({ id, enfocar, alSiguiente }) {
  const [carga, setCarga] = useState({ estado: 'cargando', animal: null })
  const [intento, setIntento] = useState(0)
  const [indiceVisor, setIndiceVisor] = useState(null)
  const titulo = useRef(null)

  useEffect(() => {
    let cancelada = false
    obtenerAnimal(id)
      .then((animal) => {
        if (!cancelada) setCarga({ estado: 'listo', animal })
      })
      .catch(() => {
        if (!cancelada) setCarga({ estado: 'error', animal: null })
      })
    return () => {
      cancelada = true
    }
  }, [id, intento])

  const listo = carga.estado === 'listo'
  useEffect(() => {
    if (listo && enfocar) titulo.current?.focus()
  }, [listo, enfocar])

  const alActualizar = useCallback(
    (actualizado) => setCarga({ estado: 'listo', animal: actualizado }),
    [],
  )
  const fotos = useSubidasFotos(id, alActualizar)
  const cerrarVisor = useCallback(() => setIndiceVisor(null), [])

  if (carga.estado === 'cargando') {
    return (
      <p role="status" className="recorrido__cargando">
        Cargando el animal…
      </p>
    )
  }

  if (carga.estado === 'error') {
    return (
      <>
        <ErrorCarga
          titulo="No se puede cargar este animal"
          alReintentar={() => {
            setCarga({ estado: 'cargando', animal: null })
            setIntento((n) => n + 1)
          }}
        />
        <Boton
          variante="secundario"
          icono={ChevronRight}
          bloque
          onClick={alSiguiente}
        >
          Siguiente
        </Boton>
      </>
    )
  }

  const { animal } = carga
  const listaFotos = animal.fotos ?? []
  // En el recorrido solo se ven las fotos de identificación
  const fotosVisor = fotosParaVisor(listaFotos).filter(
    (foto) => foto.tipo !== 'galeria',
  )

  return (
    <>
      <section className="ficha-dni" aria-labelledby="recorrido-animal">
        <div className="ficha-dni__fotos">
          {['cara', 'costado'].map((tipo) => {
            const foto = fotoDeTipo(listaFotos, tipo)
            return (
              <HuecoFoto
                key={tipo}
                tipo={tipo}
                foto={foto}
                subida={fotos.subidas.findLast((s) => s.tipo === tipo)}
                alElegir={(archivos) => fotos.anadir(archivos, tipo)}
                alAbrir={() =>
                  setIndiceVisor(fotosVisor.findIndex((f) => f.id === foto.id))
                }
                alReintentar={fotos.reintentar}
                alQuitar={fotos.quitar}
              />
            )
          })}
        </div>

        <div className="ficha-dni__datos">
          <div className="ficha-dni__nombre">
            <p className="ficha-dni__tipo">{tipoDeAnimal(animal)}</p>
            <h2
              id="recorrido-animal"
              ref={titulo}
              tabIndex={-1}
              className="recorrido__nombre"
            >
              {tituloAnimal(animal)}
            </h2>
          </div>
          <div className="ficha-dni__codigo">
            <p className="ficha-dni__codigo-titulo">Código oficial</p>
            <p className="ficha-dni__codigo-valor">
              {formatearCrotal(animal.codigo_oficial)}
            </p>
          </div>
        </div>
      </section>

      <div className="recorrido__acciones">
        <Boton variante="secundario" to={`/rebano/${animal.id}`}>
          Ver ficha
        </Boton>
        <Boton icono={ChevronRight} onClick={alSiguiente}>
          Siguiente
        </Boton>
      </div>

      <VisorFotos
        fotos={fotosVisor}
        indice={indiceVisor}
        alCambiarIndice={setIndiceVisor}
        alCerrar={cerrarVisor}
        alSustituir={(tipo, archivos) => {
          setIndiceVisor(null)
          fotos.anadir(archivos, tipo)
        }}
        // Cara y costado no se borran: el visor no ofrece "Borrar"
        alBorrar={async () => {}}
      />
    </>
  )
}

/*
 * Fin del recorrido. "quedan": animales activos que siguen sin alguna foto
 * de identificación (según el censo, ya actualizado con lo que se ha subido).
 */
function Final({ quedan }) {
  return (
    <div className="recorrido__final">
      {quedan === 0 ? (
        <EstadoVacio icono={CircleCheck} titulo="No quedan ovejas sin fotos">
          Todos los animales activos tienen su foto de cara y de costado.
        </EstadoVacio>
      ) : (
        <EstadoVacio icono={Flag} titulo="Has llegado al final">
          {quedan === 1
            ? 'Queda 1 animal con alguna foto pendiente.'
            : `Quedan ${quedan} animales con alguna foto pendiente.`}
        </EstadoVacio>
      )}
      <Boton to="/rebano" bloque>
        Volver a Rebaño
      </Boton>
    </div>
  )
}

function ErrorCarga({ titulo, alReintentar }) {
  return (
    <div className="recorrido__error">
      <Aviso variante="error" titulo={titulo}>
        Comprueba que estás en la wifi de casa y que el servidor está encendido.
      </Aviso>
      <Boton
        variante="secundario"
        icono={RefreshCw}
        bloque
        onClick={alReintentar}
      >
        Reintentar
      </Boton>
    </div>
  )
}

export default RecorridoSinFotos
