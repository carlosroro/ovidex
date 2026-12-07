import { NavLink } from 'react-router'
import './PestanasRebano.css'

/*
 * Pestañas de la sección Rebaño: "Animales" y "Lotes".
 *
 * Son ENLACES (cada pestaña tiene su dirección), no pestañas de la misma
 * pantalla: así el botón atrás, recargar o abrir la dirección directamente
 * llevan a la pestaña correcta. NavLink añade aria-current="page" al enlace
 * de la pestaña actual; el lector de pantalla dice "página actual" y el CSS
 * lo usa para destacarla.
 *
 * "end" en Animales: solo es la actual en /rebano exacto, no en /rebano/lotes.
 */
function PestanasRebano() {
  return (
    <nav className="pestanas-rebano" aria-label="Secciones del rebaño">
      <NavLink to="/rebano" end className="pestanas-rebano__pestana">
        Animales
      </NavLink>
      <NavLink to="/rebano/lotes" end className="pestanas-rebano__pestana">
        Lotes
      </NavLink>
    </nav>
  )
}

export default PestanasRebano
