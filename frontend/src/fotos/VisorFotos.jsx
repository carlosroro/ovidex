import { useEffect, useRef, useState } from 'react'
import {
  ChevronLeft,
  ChevronRight,
  RefreshCw,
  Star,
  Trash2,
  X,
} from 'lucide-react'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import { formatearFecha } from '../utilidades/fechas.js'
import { descripcionFoto, TEXTOS_TIPO_FOTO } from './fotosAnimal.js'
import SelectorFoto from './SelectorFoto.jsx'
import './VisorFotos.css'

// Distancia mínima (en píxeles) de un deslizamiento para cambiar de foto
const DESLIZAMIENTO_MINIMO = 50

/*
 * Visor de fotos a pantalla completa, hecho con <dialog>.
 * - fotos: lista en el orden del visor (cara, costado y galería).
 * - indice: posición de la foto que se muestra, o null si está cerrado.
 * - alCambiarIndice(i): pasar a otra foto.
 * - alCerrar(): cerrar el visor.
 * - alSustituir(tipo, archivos): se ha elegido una foto para sustituir la
 *   cara o el costado.
 * - alBorrar(foto): borra una foto de la galería; devuelve una promesa que
 *   falla si no se ha podido borrar.
 * - principal: { id, alElegir(foto) } si la ficha tiene foto principal
 *   (opcional; el material). "id" es el de la actual y alElegir devuelve una
 *   promesa que falla si no se ha podido cambiar.
 *
 * Se pasa de foto con los botones, con las flechas del teclado o deslizando
 * el dedo. Escape o "Cerrar" lo cierran y el foco vuelve a la foto pulsada.
 */
function VisorFotos({
  fotos,
  indice,
  alCambiarIndice,
  alCerrar,
  alSustituir,
  alBorrar,
  principal,
}) {
  const dialogo = useRef(null)
  const inicioDeslizamiento = useRef(null)
  const abierto = indice !== null && fotos.length > 0

  // Si la lista se ha quedado más corta (se ha borrado la última foto), se
  // muestra la que ahora es la última; si ya no queda ninguna, se cierra.
  const posicion = abierto ? Math.min(indice, fotos.length - 1) : null
  useEffect(() => {
    if (indice === null) return
    if (fotos.length === 0) alCerrar()
    else if (indice > fotos.length - 1) alCambiarIndice(fotos.length - 1)
  }, [indice, fotos.length, alCerrar, alCambiarIndice])

  // Sincroniza "abierto" con el <dialog> real (como MenuInferior)
  useEffect(() => {
    const elemento = dialogo.current
    if (abierto && !elemento.open) {
      // Se recuerda qué tenía el foco (la foto que se pulsó)
      const anterior = document.activeElement
      elemento.showModal()
      return () => {
        if (elemento.open) elemento.close()
        anterior?.focus?.()
      }
    }
  }, [abierto])

  const hayAnterior = abierto && posicion > 0
  const haySiguiente = abierto && posicion < fotos.length - 1

  const anterior = () => hayAnterior && alCambiarIndice(posicion - 1)
  const siguiente = () => haySiguiente && alCambiarIndice(posicion + 1)

  function alPulsarTecla(evento) {
    if (evento.key === 'ArrowLeft') anterior()
    if (evento.key === 'ArrowRight') siguiente()
  }

  // La tecla Escape cierra el <dialog> por sí sola; aquí se avisa al padre
  function alCancelar(evento) {
    evento.preventDefault()
    alCerrar()
  }

  function alEmpezarDeslizar(evento) {
    inicioDeslizamiento.current = evento.clientX
  }

  function alTerminarDeslizar(evento) {
    if (inicioDeslizamiento.current === null) return
    const distancia = evento.clientX - inicioDeslizamiento.current
    inicioDeslizamiento.current = null
    // Dedo hacia la izquierda: siguiente; hacia la derecha: anterior
    if (distancia <= -DESLIZAMIENTO_MINIMO) siguiente()
    if (distancia >= DESLIZAMIENTO_MINIMO) anterior()
  }

  const foto = abierto ? fotos[posicion] : null

  return (
    <dialog
      ref={dialogo}
      className="visor-fotos"
      aria-label="Visor de fotos"
      onCancel={alCancelar}
      onKeyDown={alPulsarTecla}
    >
      {foto && (
        <>
          <div className="visor-fotos__barra">
            <p className="visor-fotos__posicion">
              {posicion + 1} de {fotos.length}
            </p>
            <button
              type="button"
              className="visor-fotos__icono"
              aria-label="Cerrar"
              onClick={alCerrar}
            >
              <X size={26} aria-hidden="true" />
            </button>
          </div>

          <div
            className="visor-fotos__escenario"
            onPointerDown={alEmpezarDeslizar}
            onPointerUp={alTerminarDeslizar}
          >
            <button
              type="button"
              className="visor-fotos__icono visor-fotos__flecha visor-fotos__flecha--anterior"
              aria-label="Foto anterior"
              disabled={!hayAnterior}
              onClick={anterior}
            >
              <ChevronLeft size={30} aria-hidden="true" />
            </button>
            <img
              className="visor-fotos__imagen"
              src={foto.url}
              alt={descripcionFoto(foto)}
              draggable={false}
            />
            <button
              type="button"
              className="visor-fotos__icono visor-fotos__flecha visor-fotos__flecha--siguiente"
              aria-label="Foto siguiente"
              disabled={!haySiguiente}
              onClick={siguiente}
            >
              <ChevronRight size={30} aria-hidden="true" />
            </button>
          </div>

          <PieVisor
            key={foto.id}
            foto={foto}
            alSustituir={alSustituir}
            alBorrar={alBorrar}
            principal={principal}
          />
        </>
      )}
    </dialog>
  )
}

/*
 * Datos de la foto (tipo, fecha y autor) y sus acciones: "Sustituir" en cara
 * y costado, "Borrar" (con confirmación) en la galería y, si la ficha tiene
 * foto principal, "Usar como principal".
 * Lleva key={foto.id}: al cambiar de foto empieza de cero (sin confirmación
 * pendiente ni error).
 */
function PieVisor({ foto, alSustituir, alBorrar, principal }) {
  const [eligiendo, setEligiendo] = useState(false)
  const [confirmando, setConfirmando] = useState(false)
  const [borrando, setBorrando] = useState(false)
  const [errorAlBorrar, setErrorAlBorrar] = useState(false)
  const [eligiendoPrincipal, setEligiendoPrincipal] = useState(false)
  const [errorPrincipal, setErrorPrincipal] = useState(false)

  const esPrincipal = principal?.id === foto.id
  const deGaleria = foto.tipo === 'galeria'
  const fecha = formatearFecha(foto.tomada_el)
  const autor = foto.autor?.nombre

  async function borrar() {
    setBorrando(true)
    setErrorAlBorrar(false)
    try {
      await alBorrar(foto)
    } catch {
      setErrorAlBorrar(true)
    } finally {
      setBorrando(false)
      setConfirmando(false)
    }
  }

  async function usarComoPrincipal() {
    if (esPrincipal || eligiendoPrincipal) return
    setEligiendoPrincipal(true)
    setErrorPrincipal(false)
    try {
      await principal.alElegir(foto)
    } catch {
      setErrorPrincipal(true)
    } finally {
      setEligiendoPrincipal(false)
    }
  }

  return (
    <div className="visor-fotos__pie">
      <div className="visor-fotos__datos">
        <p className="visor-fotos__tipo">{TEXTOS_TIPO_FOTO[foto.tipo]}</p>
        <p>{autor ? `${fecha} · ${autor}` : fecha}</p>
      </div>

      {errorAlBorrar && (
        <Aviso variante="error" titulo="No se ha podido borrar la foto">
          Comprueba la conexión y vuelve a intentarlo.
        </Aviso>
      )}

      {errorPrincipal && (
        <Aviso
          variante="error"
          titulo="No se ha podido cambiar la foto principal"
        >
          Comprueba la conexión y vuelve a intentarlo.
        </Aviso>
      )}

      {confirmando ? (
        <div
          className="visor-fotos__confirmacion"
          role="group"
          aria-labelledby="visor-confirmar"
        >
          <p id="visor-confirmar">¿Borrar esta foto? No se puede deshacer.</p>
          <div className="visor-fotos__acciones">
            <Boton
              variante="secundario"
              disabled={borrando}
              onClick={() => setConfirmando(false)}
            >
              Cancelar
            </Boton>
            <Boton
              variante="peligro"
              icono={Trash2}
              disabled={borrando}
              onClick={borrar}
            >
              {borrando ? 'Borrando…' : 'Borrar'}
            </Boton>
          </div>
        </div>
      ) : (
        <div className="visor-fotos__acciones">
          {/* Sigue siendo el mismo botón cuando ya lo es, solo que no hace
              nada: si desapareciera al pulsarlo, se perdería el foco y las
              flechas del teclado dejarían de pasar las fotos */}
          {principal && (
            <Boton
              variante="secundario"
              icono={Star}
              aria-disabled={esPrincipal || eligiendoPrincipal}
              onClick={usarComoPrincipal}
            >
              {esPrincipal
                ? 'Es la foto principal'
                : eligiendoPrincipal
                  ? 'Guardando…'
                  : 'Usar como principal'}
            </Boton>
          )}
          {deGaleria ? (
            <Boton
              variante="peligro"
              icono={Trash2}
              onClick={() => setConfirmando(true)}
            >
              Borrar
            </Boton>
          ) : (
            <Boton
              variante="secundario"
              icono={RefreshCw}
              onClick={() => setEligiendo(true)}
            >
              Sustituir
            </Boton>
          )}
        </div>
      )}

      {!deGaleria && (
        <SelectorFoto
          abierto={eligiendo}
          alCerrar={() => setEligiendo(false)}
          titulo={`Sustituir la foto de ${TEXTOS_TIPO_FOTO[foto.tipo].toLowerCase()}`}
          alElegir={(archivos) => alSustituir(foto.tipo, archivos)}
        />
      )}
    </div>
  )
}

export default VisorFotos
