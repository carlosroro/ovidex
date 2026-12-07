import { useId } from 'react'
import { Camera, Check } from 'lucide-react'
import Etiqueta from '../componentes/Etiqueta.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { formatearCrotal } from '../utilidades/crotal.js'
import { calcularEdad } from '../utilidades/fechas.js'
import { TEXTOS_MOTIVO_BAJA, TEXTOS_SEXO } from '../utilidades/textosAnimal.js'
import { textoFotosPendientes } from './fotosPendientes.js'
import './TarjetaAnimal.css'

/*
 * Un animal en la lista del rebaño: enlace a su ficha con su nombre o número,
 * el crotal agrupado (con los últimos 4 dígitos resaltados, que son los que
 * se usan en el día a día) y etiquetas de sexo, reproductor, edad, baja y
 * fotos de identificación pendientes (solo en los activos).
 *
 * - estadoNavegacion: se pasa a la ficha (por ejemplo, la búsqueda de la
 *   lista, para que el enlace "Rebaño" de la ficha vuelva a ella).
 * - nombreLote: nombre del lote del animal, que se muestra como etiqueta.
 *   Si no se pasa, no hay etiqueta: así se oculta donde sería repetida (en
 *   la pantalla del propio lote) o cuando el animal no tiene lote.
 * - casilla: { marcada, alCambiar, desactivada } para el modo Seleccionar.
 *   Entonces la tarjeta no abre la ficha: TODA ella es una casilla que se
 *   marca y desmarca al tocarla (zona de toque grande en el móvil).
 */
function TarjetaAnimal({ animal, estadoNavegacion, nombreLote, casilla }) {
  const id = useId()
  const crotal = formatearCrotal(animal.codigo_oficial)
  const edad = calcularEdad(
    animal.fecha_nacimiento,
    animal.precision_nacimiento,
  )
  // "Sin fotos", "Falta cara", "Falta costado" o null
  const fotosPendientes = textoFotosPendientes(animal)

  const contenido = (
    <>
      <p
        id={`${id}-nombre`}
        className={
          animal.nombre_o_numero
            ? 'tarjeta-animal__nombre'
            : 'tarjeta-animal__nombre tarjeta-animal__nombre--vacio'
        }
      >
        {animal.nombre_o_numero || 'Sin nombre'}
      </p>
      <p id={`${id}-crotal`} className="tarjeta-animal__crotal">
        {crotal.slice(0, -4)}
        <strong>{crotal.slice(-4)}</strong>
      </p>
      <p id={`${id}-etiquetas`} className="tarjeta-animal__etiquetas">
        <Etiqueta pequena>{TEXTOS_SEXO[animal.sexo]}</Etiqueta>
        {animal.reproductor && (
          <Etiqueta pequena variante="principal">
            Reproductor
          </Etiqueta>
        )}
        {edad && <Etiqueta pequena>{edad}</Etiqueta>}
        {nombreLote && (
          <Etiqueta pequena>
            <span className="solo-lectores">Lote: </span>
            {nombreLote}
          </Etiqueta>
        )}
        {animal.estado === 'baja' && (
          <Etiqueta pequena variante="aviso">
            {textoBaja(animal.baja)}
          </Etiqueta>
        )}
        {fotosPendientes && (
          <Etiqueta pequena variante="aviso">
            <Camera size={14} aria-hidden="true" />
            {fotosPendientes}
          </Etiqueta>
        )}
      </p>
    </>
  )

  if (casilla) {
    const clases = [
      'tarjeta',
      'tarjeta-animal',
      'tarjeta-animal--casilla',
      casilla.marcada && 'tarjeta-animal--marcada',
      casilla.desactivada && 'tarjeta-animal--desactivada',
    ]
      .filter(Boolean)
      .join(' ')

    return (
      <label className={clases}>
        {/* Casilla nativa e invisible que cubre toda la tarjeta: recibe el
            foco, responde a la barra espaciadora y el lector la lee con el
            nombre y el crotal (las etiquetas, como descripción) */}
        <input
          type="checkbox"
          className="tarjeta-animal__entrada"
          checked={casilla.marcada}
          disabled={casilla.desactivada}
          onChange={casilla.alCambiar}
          aria-labelledby={`${id}-nombre ${id}-crotal`}
          aria-describedby={`${id}-etiquetas`}
        />
        <span className="tarjeta-animal__marca" aria-hidden="true">
          {casilla.marcada && <Check size={22} strokeWidth={3} />}
        </span>
        <div className="tarjeta__contenido">{contenido}</div>
      </label>
    )
  }

  return (
    <Tarjeta
      to={`/rebano/${animal.id}`}
      state={estadoNavegacion}
      className="tarjeta-animal"
    >
      {contenido}
    </Tarjeta>
  )
}

/*
 * Etiqueta de baja con su motivo en minúscula ("Baja: venta"). Si el censo
 * aún no trae la baja (datos guardados antes de este cambio), solo "Baja".
 */
function textoBaja(baja) {
  const motivo = TEXTOS_MOTIVO_BAJA[baja?.motivo]
  return motivo ? `Baja: ${motivo.toLowerCase()}` : 'Baja'
}

export default TarjetaAnimal
