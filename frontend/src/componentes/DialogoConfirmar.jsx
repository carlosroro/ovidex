import { useEffect, useId, useRef } from 'react'
import Aviso from './Aviso.jsx'
import Boton from './Boton.jsx'
import './DialogoConfirmar.css'

/*
 * Ventana que pide confirmar una acción ("¿Archivar el lote…?"), hecha con
 * <dialog> modal: el navegador bloquea el resto de la pantalla y mantiene el
 * foco dentro mientras está abierta.
 *
 * - abierto: true para mostrarla.
 * - titulo: la pregunta (también es el nombre accesible de la ventana).
 * - children: texto que explica qué va a pasar.
 * - textoAccion: texto del botón que confirma ("Archivar").
 * - variante: aspecto del botón de acción, 'principal' (por defecto) o
 *   'peligro' para acciones delicadas.
 * - alConfirmar: se llama al pulsar el botón de acción.
 * - alCancelar: se llama al pulsar "Cancelar", con la tecla Escape o al
 *   tocar fuera. Debe poner abierto=false.
 * - ocupado: mientras se hace la acción, los botones se desactivan y la
 *   ventana no se puede cerrar (para no dejar la acción a medias sin saberlo).
 * - error: mensaje si la acción ha fallado; la ventana sigue abierta.
 *
 * Al abrirse, el foco va a la propia ventana (el lector de pantalla lee el
 * título y el texto). Al cerrarse, vuelve al botón que la abrió.
 */
function DialogoConfirmar({
  abierto,
  titulo,
  children,
  textoAccion,
  variante = 'principal',
  alConfirmar,
  alCancelar,
  ocupado = false,
  error,
}) {
  const dialogo = useRef(null)
  const idTitulo = useId()
  const idTexto = useId()

  // Sincroniza la prop "abierto" con el <dialog> real
  useEffect(() => {
    const elemento = dialogo.current
    if (abierto && !elemento.open) {
      // Se recuerda qué tenía el foco (el botón que abrió la ventana)
      const anterior = document.activeElement
      elemento.showModal()
      // showModal() enfoca el primer botón; se lleva el foco a la ventana
      // para que no se confirme sin querer y se lea la pregunta completa
      elemento.focus()
      return () => {
        if (elemento.open) elemento.close()
        anterior?.focus?.()
      }
    }
  }, [abierto])

  function cancelar() {
    if (!ocupado) alCancelar()
  }

  // Toque fuera: el clic cae en el propio <dialog> (su fondo), no en el contenido
  function alPulsar(evento) {
    if (evento.target === dialogo.current) cancelar()
  }

  // La tecla Escape cerraría el <dialog> por sí sola; se impide y se avisa al
  // padre, que es quien decide (así la prop "abierto" manda siempre)
  function alPulsarEscape(evento) {
    evento.preventDefault()
    cancelar()
  }

  return (
    <dialog
      ref={dialogo}
      className="dialogo-confirmar"
      role="alertdialog"
      aria-labelledby={idTitulo}
      aria-describedby={idTexto}
      aria-busy={ocupado || undefined}
      tabIndex={-1}
      onClick={alPulsar}
      onCancel={alPulsarEscape}
    >
      <div className="dialogo-confirmar__contenido">
        <h2 id={idTitulo} className="dialogo-confirmar__titulo">
          {titulo}
        </h2>
        <div id={idTexto} className="dialogo-confirmar__texto">
          {children}
        </div>
        {error && <Aviso variante="error">{error}</Aviso>}
        <div className="dialogo-confirmar__botones">
          <Boton variante="secundario" onClick={cancelar} disabled={ocupado}>
            Cancelar
          </Boton>
          <Boton variante={variante} onClick={alConfirmar} disabled={ocupado}>
            {textoAccion}
          </Boton>
        </div>
      </div>
    </dialog>
  )
}

export default DialogoConfirmar
