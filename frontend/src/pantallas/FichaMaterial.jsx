import { useCallback, useEffect, useState } from 'react'
import {
  Archive,
  ArchiveRestore,
  ChevronLeft,
  CircleHelp,
  Package,
  Pencil,
  RefreshCw,
} from 'lucide-react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { ErrorApi } from '../api/cliente.js'
import { borrarFoto } from '../api/fotos.js'
import { obtenerMaterial, subirFotoMaterial } from '../api/materiales.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import DialogoConfirmar from '../componentes/DialogoConfirmar.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import GaleriaFotos from '../fotos/GaleriaFotos.jsx'
import { useColaFotos } from '../fotos/useColaFotos.js'
import VisorFotos from '../fotos/VisorFotos.jsx'
import { useMaterial } from '../material/contexto.js'
import { textoDeOpcion } from '../material/filtrarMateriales.js'
import { textosSinAplicar } from '../material/historial.js'
import HistorialMaterial from '../material/HistorialMaterial.jsx'
import { useGuardarMaterial } from '../material/useGuardarMaterial.js'
import { valorDeMaterial } from '../material/valorMaterial.js'
import {
  formatearPrecio,
  formatearValor,
  precioDesdeApi,
} from '../utilidades/dinero.js'
import { juntarEstados } from '../utilidades/estados.js'
import {
  formatearFecha,
  formatearFechaConPrecision,
} from '../utilidades/fechas.js'
import '../componentes/CabeceraPantalla.css'
import './FichaAnimal.css'
import './FichaMaterial.css'

const SIN_CAMBIOS = []

// Mensaje de un error de la API al archivar o reactivar
const textoError = (error) =>
  error.tipo === 'red'
    ? 'No se puede conectar con el servidor. Vuelve a intentarlo.'
    : 'No se ha podido guardar el cambio. Vuelve a intentarlo.'

/*
 * Ficha de un material (/almacen/material/:id). El contenido lleva key: al
 * pasar de uno a otro empieza de cero.
 */
function FichaMaterial() {
  const { id } = useParams()
  return <ContenidoFicha key={id} id={id} />
}

function ContenidoFicha({ id }) {
  const navigate = useNavigate()
  const { state } = useLocation()
  const { opciones, estadoOpciones, recargar, guardarEnMaterial } =
    useMaterial()
  const { guardar } = useGuardarMaterial(id)

  // estado: 'cargando' | 'listo' | 'no-existe' | 'error'
  const [carga, setCarga] = useState({ estado: 'cargando', material: null })
  const [intento, setIntento] = useState(0)
  const { material } = carga

  // La búsqueda del Almacén viaja con la navegación, para poder volver a ella
  const busquedaMaterial = state?.busquedaMaterial ?? ''
  const estadoNavegacion = { busquedaMaterial }

  // Campos que el último guardado no aplicó. Vienen del formulario o de lo
  // que se haga aquí (archivar, elegir la foto principal)
  const [sinAplicar, setSinAplicar] = useState(state?.sinAplicar ?? SIN_CAMBIOS)

  // Los del formulario se quitan de la navegación: si no, el aviso volvería a
  // salir al recargar la página o al volver atrás hasta aquí
  useEffect(() => {
    if (state?.sinAplicar) {
      navigate('.', { replace: true, state: { busquedaMaterial } })
    }
  }, [state, navigate, busquedaMaterial])

  // Para los textos de las categorías y los estados
  useEffect(() => {
    recargar()
  }, [recargar])

  useEffect(() => {
    let cancelada = false

    obtenerMaterial(id)
      .then((ficha) => {
        if (!cancelada) setCarga({ estado: 'listo', material: ficha })
      })
      .catch((error) => {
        if (cancelada) return
        const noExiste = error instanceof ErrorApi && error.estado === 404
        setCarga({ estado: noExiste ? 'no-existe' : 'error', material: null })
      })

    return () => {
      cancelada = true
    }
  }, [id, intento])

  function reintentar() {
    setCarga({ estado: 'cargando', material: null })
    setIntento((n) => n + 1)
  }

  // Deja la ficha nueva en la pantalla y en la lista del Almacén
  const aplicar = useCallback(
    (ficha) => {
      setCarga({ estado: 'listo', material: ficha })
      guardarEnMaterial(ficha)
    },
    [guardarEnMaterial],
  )

  // Archivar, reactivar y elegir la foto principal: un cambio de un campo,
  // que se envía igual que los del formulario
  async function cambiar(campos) {
    const resultado = await guardar(campos, {
      campos: material,
      ultimoCambio: material.ultimo_cambio_el,
    })
    setSinAplicar(resultado?.sinAplicar ?? SIN_CAMBIOS)
    if (resultado) aplicar(resultado.material)
  }

  // ---- Archivar y reactivar ----

  const [confirmando, setConfirmando] = useState(false)
  const [cambiando, setCambiando] = useState(false)
  const [errorCambio, setErrorCambio] = useState(null)

  async function cambiarArchivado(archivado) {
    setCambiando(true)
    setErrorCambio(null)
    try {
      await cambiar({ archivado })
      setConfirmando(false)
    } catch (error) {
      setErrorCambio(textoError(error))
    } finally {
      setCambiando(false)
    }
  }

  function pedirConfirmacion() {
    setErrorCambio(null)
    setConfirmando(true)
  }

  function cancelar() {
    setErrorCambio(null)
    setConfirmando(false)
  }

  // ---- Fotos ----

  async function recargarFicha() {
    try {
      aplicar(await obtenerMaterial(id))
    } catch {
      // Si falla, lo hecho ya está en el servidor: se verá en la próxima carga
    }
  }

  // La cola prepara cada foto (sin metadatos ni GPS) antes de llamar a "subir"
  const cola = useColaFotos({
    subir: (foto) => subirFotoMaterial(id, foto),
    recargar: recargarFicha,
  })

  // Posición de la foto abierta en el visor, o null si está cerrado
  const [indiceVisor, setIndiceVisor] = useState(null)
  const cerrarVisor = useCallback(() => setIndiceVisor(null), [])

  const abrirFoto = (foto) =>
    setIndiceVisor(material.fotos.findIndex((otra) => otra.id === foto.id))

  /*
   * Borra una foto. Si otra persona ya la había borrado (404), es lo que se
   * quería: se sigue igual. Se quita de la ficha en el acto, aunque falle la
   * recarga posterior; si era la principal, pasa a serlo la más reciente.
   */
  async function borrar(foto) {
    try {
      await borrarFoto(foto.id)
    } catch (error) {
      if (error.estado !== 404) throw error
    }

    const fotos = material.fotos.filter((otra) => otra.id !== foto.id)
    const eraPrincipal = material.foto_principal?.id === foto.id
    aplicar({
      ...material,
      fotos,
      ...(eraPrincipal && {
        foto_principal_id: null,
        foto_principal: fotos[0] ?? null,
      }),
    })
    await recargarFicha()
  }

  // Sin las opciones, la ficha se ve igual: solo faltan algunos textos
  const estado =
    carga.estado === 'no-existe'
      ? 'no-existe'
      : juntarEstados(
          carga.estado,
          estadoOpciones === 'error' ? 'listo' : estadoOpciones,
        )

  return (
    <>
      <div className="ficha__barra">
        <Link
          to={`/almacen${busquedaMaterial && `?${busquedaMaterial}`}`}
          className="cabecera__volver"
        >
          <ChevronLeft size={22} strokeWidth={2.4} aria-hidden="true" />
          Almacén
        </Link>
        {material && (
          <Boton
            variante="secundario"
            icono={Pencil}
            to={`/almacen/material/${id}/editar`}
            state={estadoNavegacion}
          >
            Editar
          </Boton>
        )}
      </div>

      {estado === 'cargando' && (
        <p role="status" className="ficha__cargando">
          Cargando la ficha…
        </p>
      )}

      {estado === 'no-existe' && (
        <>
          <h1 className="solo-lectores">Material no encontrado</h1>
          <EstadoVacio icono={CircleHelp} titulo="Este material no existe">
            Puede que la dirección esté mal escrita.
          </EstadoVacio>
          <Boton variante="secundario" to="/almacen" bloque>
            Ir al Almacén
          </Boton>
        </>
      )}

      {estado === 'error' && (
        <>
          <h1 className="solo-lectores">Ficha del material</h1>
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

      {estado === 'listo' && (
        <>
          {sinAplicar.length > 0 && (
            <Aviso
              variante="aviso"
              role="alert"
              titulo={
                sinAplicar.length === 1
                  ? 'Un cambio no se ha aplicado'
                  : `${sinAplicar.length} cambios no se han aplicado`
              }
            >
              <p>Había otro cambio posterior al tuyo, y vale el último.</p>
              <ul className="ficha-material__sin-aplicar">
                {textosSinAplicar(material, sinAplicar, opciones).map(
                  (texto) => (
                    <li key={texto}>{texto}</li>
                  ),
                )}
              </ul>
            </Aviso>
          )}

          <TarjetaPrincipal
            material={material}
            opciones={opciones}
            alAbrir={() => abrirFoto(material.foto_principal)}
          />

          <Datos material={material} opciones={opciones} />

          <GaleriaFotos
            fotos={material.fotos}
            subidas={cola.subidas}
            progreso={cola.progreso}
            alElegir={(archivos) => cola.anadir(archivos, 'galeria')}
            alAbrir={abrirFoto}
            alReintentar={cola.reintentar}
            alQuitar={cola.quitar}
          />

          <HistorialMaterial
            historial={material.historial}
            opciones={opciones}
          />

          {errorCambio && !confirmando && (
            <Aviso variante="error">{errorCambio}</Aviso>
          )}
          {/* Un solo botón que cambia de Archivar a Reactivar: así, al
              cerrarse el diálogo, el foco vuelve a él */}
          <Boton
            variante="secundario"
            icono={material.archivado ? ArchiveRestore : Archive}
            bloque
            disabled={cambiando}
            onClick={
              material.archivado
                ? () => cambiarArchivado(false)
                : pedirConfirmacion
            }
          >
            {material.archivado
              ? cambiando
                ? 'Reactivando…'
                : 'Reactivar'
              : 'Archivar'}
          </Boton>

          <PieModificacion material={material} />

          <DialogoConfirmar
            abierto={confirmando}
            titulo={`¿Archivar «${material.nombre}»?`}
            textoAccion="Archivar"
            alConfirmar={() => cambiarArchivado(true)}
            alCancelar={cancelar}
            ocupado={cambiando}
            error={errorCambio}
          >
            Dejará de contar en el inventario y en su valor. No se borra nada:
            puedes reactivarlo cuando quieras.
          </DialogoConfirmar>

          <VisorFotos
            fotos={material.fotos}
            indice={indiceVisor}
            alCambiarIndice={setIndiceVisor}
            alCerrar={cerrarVisor}
            alBorrar={borrar}
            principal={{
              id: material.foto_principal?.id,
              alElegir: (foto) => cambiar({ foto_principal_id: foto.id }),
            }}
          />
        </>
      )}
    </>
  )
}

/* Foto principal, nombre, estado y valor total. */
function TarjetaPrincipal({ material, opciones, alAbrir }) {
  const foto = material.foto_principal
  const valor = valorDeMaterial(material)

  return (
    <section className="ficha-dni" aria-labelledby="ficha-titulo">
      {foto ? (
        <button
          type="button"
          className="ficha-material__foto"
          aria-label="Ver la foto principal"
          onClick={alAbrir}
        >
          <img src={foto.url} alt="" />
        </button>
      ) : (
        <div className="ficha-material__foto ficha-material__foto--vacia">
          <Package size={40} strokeWidth={1.6} aria-hidden="true" />
          Sin fotos
        </div>
      )}

      <div className="ficha-dni__datos">
        <div className="ficha-dni__nombre">
          <p className="ficha-dni__tipo">
            {textoDeOpcion(opciones.categorias, material.categoria)}
          </p>
          <h1 id="ficha-titulo">{material.nombre}</h1>
        </div>

        <div className="ficha-dni__etiquetas">
          {material.archivado && (
            <Etiqueta variante="aviso">Archivado</Etiqueta>
          )}
          <Etiqueta
            variante={material.estado === 'para_reparar' ? 'aviso' : 'neutra'}
          >
            {textoDeOpcion(opciones.estados, material.estado)}
          </Etiqueta>
        </div>

        <div className="ficha-dni__codigo">
          <p className="ficha-dni__codigo-titulo">Valor total</p>
          <p className="ficha-dni__codigo-valor">
            {valor === null ? 'Sin precio' : formatearValor(valor)}
          </p>
        </div>
      </div>
    </section>
  )
}

function Datos({ material, opciones }) {
  const precio = precioDesdeApi(material.precio_unitario)
  const compra = material.fecha_compra
  const filas = [
    ['Categoría', textoDeOpcion(opciones.categorias, material.categoria)],
    ['Cantidad', material.cantidad],
    ['Ubicación', material.ubicacion ?? 'Sin indicar'],
    ['Estado', textoDeOpcion(opciones.estados, material.estado)],
    [
      'Compra',
      compra
        ? formatearFechaConPrecision(compra.fecha, compra.precision)
        : 'Sin indicar',
    ],
    [
      'Precio',
      precio === null ? 'Sin precio' : `${formatearPrecio(precio)} por unidad`,
    ],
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

      <section className="ficha-datos__notas" aria-labelledby="ficha-notas">
        <h2 id="ficha-notas">Notas</h2>
        <p>{material.notas ?? 'Sin notas'}</p>
      </section>
    </div>
  )
}

/* "Modificado por {nombre} · dd/mm/aaaa"; sin usuario, solo la fecha. */
function PieModificacion({ material }) {
  const fecha = formatearFecha(material.ultimo_cambio_el)
  const autor = material.modificado_por?.nombre

  return (
    <p className="ficha__pie">
      {autor ? `Modificado por ${autor} · ${fecha}` : `Modificado el ${fecha}`}
    </p>
  )
}

export default FichaMaterial
