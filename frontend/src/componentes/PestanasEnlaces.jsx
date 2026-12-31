import { NavLink } from 'react-router'
import './PestanasEnlaces.css'

/*
 * Pestañas de una sección (Rebaño, Almacén…), cada una con su dirección.
 *
 * Son ENLACES, no pestañas de la misma pantalla (para eso está Pestanas):
 * así el botón atrás, recargar o abrir la dirección directamente llevan a la
 * pestaña correcta. NavLink añade aria-current="page" al enlace de la pestaña
 * actual; el lector de pantalla dice "página actual" y el CSS lo usa para
 * destacarla.
 *
 * - etiqueta: nombre del grupo para el lector de pantalla.
 * - pestanas: [{ to, texto }].
 *
 * "end": cada pestaña solo es la actual en su dirección exacta. Sin él,
 * "/rebano" también lo sería en "/rebano/lotes".
 */
function PestanasEnlaces({ etiqueta, pestanas }) {
  return (
    <nav className="pestanas-enlaces" aria-label={etiqueta}>
      {pestanas.map(({ to, texto }) => (
        <NavLink key={to} to={to} end className="pestanas-enlaces__pestana">
          {texto}
        </NavLink>
      ))}
    </nav>
  )
}

export default PestanasEnlaces
