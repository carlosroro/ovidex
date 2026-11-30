import { useRef } from 'react'
import { Camera, Images } from 'lucide-react'
import MenuInferior from '../componentes/MenuInferior.jsx'
import './SelectorFoto.css'

/*
 * Menú para añadir una foto: "Hacer foto" (abre la cámara del móvil) o
 * "Elegir del móvil" (abre las fotos guardadas).
 * - abierto, alCerrar: como en MenuInferior.
 * - titulo: encabezado del menú ("Foto de cara", "Añadir a la galería"…).
 * - multiple: permite elegir varias fotos a la vez (solo en la galería).
 * - alElegir(archivos): recibe la lista de archivos elegidos (File[]).
 *
 * Cada opción es un <input type="file"> oculto que se "pulsa" desde su botón.
 * Los campos están fuera del menú: el menú se cierra en cuanto se pulsa una
 * opción, y el campo tiene que seguir existiendo para recibir la foto.
 * Así no hace falta pedir permiso de cámara a la app: lo gestiona el móvil.
 */
function SelectorFoto({
  abierto,
  alCerrar,
  titulo,
  multiple = false,
  alElegir,
}) {
  const campoCamara = useRef(null)
  const campoGaleria = useRef(null)

  function abrir(campo) {
    campo.current.click()
    alCerrar()
  }

  function alCambiar(evento) {
    const archivos = [...evento.target.files]
    // Se vacía el campo para que elegir otra vez la misma foto también avise
    evento.target.value = ''
    if (archivos.length > 0) alElegir(archivos)
  }

  return (
    <>
      <input
        ref={campoCamara}
        type="file"
        accept="image/*"
        capture="environment"
        hidden
        data-testid="campo-camara"
        onChange={alCambiar}
      />
      <input
        ref={campoGaleria}
        type="file"
        accept="image/*"
        multiple={multiple}
        hidden
        data-testid="campo-galeria"
        onChange={alCambiar}
      />

      <MenuInferior abierto={abierto} alCerrar={alCerrar} titulo={titulo}>
        <ul className="selector-foto">
          <li>
            <button
              type="button"
              className="selector-foto__opcion"
              onClick={() => abrir(campoCamara)}
            >
              <span className="selector-foto__icono">
                <Camera size={26} aria-hidden="true" />
              </span>
              Hacer foto
            </button>
          </li>
          <li>
            <button
              type="button"
              className="selector-foto__opcion"
              onClick={() => abrir(campoGaleria)}
            >
              <span className="selector-foto__icono">
                <Images size={26} aria-hidden="true" />
              </span>
              Elegir del móvil
            </button>
          </li>
        </ul>
      </MenuInferior>
    </>
  )
}

export default SelectorFoto
