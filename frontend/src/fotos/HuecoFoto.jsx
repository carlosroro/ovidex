import { useState } from 'react'
import { Camera } from 'lucide-react'
import EstadoSubida from './EstadoSubida.jsx'
import { descripcionFoto, TEXTOS_TIPO_FOTO } from './fotosAnimal.js'
import SelectorFoto from './SelectorFoto.jsx'
import './HuecoFoto.css'

/*
 * Hueco de una foto de identificación (cara o costado) de la ficha.
 * - tipo: 'cara' o 'costado'.
 * - foto: la foto actual (de la API) o null.
 * - subida: la foto de ese tipo que se está subiendo, si la hay.
 * - alElegir(archivos): el usuario ha hecho o elegido una foto.
 * - alAbrir(): el usuario quiere ver la foto en grande (abre el visor).
 * - alReintentar(id), alQuitar(id): para una subida que ha fallado.
 *
 * Sin foto, al pulsarlo se ofrece hacer o elegir una. Con foto, se abre el
 * visor (desde allí se puede sustituir; las de cara y costado no se borran).
 */
function HuecoFoto({
  tipo,
  foto,
  subida,
  alElegir,
  alAbrir,
  alReintentar,
  alQuitar,
}) {
  const [eligiendo, setEligiendo] = useState(false)
  const texto = TEXTOS_TIPO_FOTO[tipo]

  let contenido
  if (subida) {
    // Lo que se acaba de hacer: su vista previa con el estado de la subida
    contenido = (
      <div className="hueco-foto">
        <img className="hueco-foto__imagen" src={subida.vistaPrevia} alt="" />
        <EstadoSubida
          subida={subida}
          alReintentar={alReintentar}
          alQuitar={alQuitar}
        />
      </div>
    )
  } else if (foto) {
    contenido = (
      <button
        type="button"
        className="hueco-foto hueco-foto--boton"
        aria-label={`Ver ${descripcionFoto(foto).toLowerCase()}`}
        onClick={alAbrir}
      >
        <img
          className="hueco-foto__imagen"
          src={foto.url_miniatura}
          alt=""
          loading="lazy"
        />
      </button>
    )
  } else {
    contenido = (
      <button
        type="button"
        className="hueco-foto hueco-foto--boton hueco-foto--vacio"
        // El nombre dice qué hace e incluye el texto visible ("sin foto")
        aria-label={`Añadir foto de ${texto.toLowerCase()} (sin foto)`}
        onClick={() => setEligiendo(true)}
      >
        <Camera size={32} strokeWidth={1.6} aria-hidden="true" />
        <span>Sin foto</span>
      </button>
    )
  }

  return (
    <div className="hueco-foto__marco">
      {contenido}
      <span className="hueco-foto__tipo" aria-hidden="true">
        {texto}
      </span>
      <SelectorFoto
        abierto={eligiendo}
        alCerrar={() => setEligiendo(false)}
        titulo={`Foto de ${texto.toLowerCase()}`}
        alElegir={alElegir}
      />
    </div>
  )
}

export default HuecoFoto
