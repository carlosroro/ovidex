import { useId } from 'react'
import { ChevronDown, CircleAlert } from 'lucide-react'
import './CampoSeleccion.css'

/*
 * Desplegable con etiqueta visible, con el mismo aspecto que CampoTexto.
 *
 * Usa el <select> NATIVO del navegador: en el móvil, al tocarlo se abre el
 * selector del propio sistema (grande, accesible y conocido). Solo se cambia
 * el aspecto del recuadro cerrado; la lista de opciones es la del sistema.
 *
 * - etiqueta: texto de la etiqueta (obligatorio).
 * - opciones: lista de { valor, texto, desactivada? } y, si hace falta
 *   agruparlas, { grupo: 'Título', opciones: [...] } (se pinta un <optgroup>).
 * - ayuda: texto de ayuda bajo el campo (opcional).
 * - error: mensaje de error (opcional); marca el campo como no válido.
 * - etiquetaOculta: la etiqueta no se ve, pero el lector de pantalla la lee.
 * El resto de props (value, onChange, name, ref…) van al <select>.
 */
function CampoSeleccion({
  etiqueta,
  opciones,
  ayuda,
  error,
  etiquetaOculta = false,
  id,
  className = '',
  ...resto
}) {
  const idGenerado = useId()
  const idCampo = id ?? idGenerado
  const idAyuda = ayuda ? `${idCampo}-ayuda` : undefined
  const idError = error ? `${idCampo}-error` : undefined
  const descripcion = [idAyuda, idError].filter(Boolean).join(' ') || undefined

  const clases = ['seleccion', error && 'seleccion--error', className]
    .filter(Boolean)
    .join(' ')

  return (
    <div className={clases}>
      <label
        htmlFor={idCampo}
        className={etiquetaOculta ? 'solo-lectores' : 'seleccion__etiqueta'}
      >
        {etiqueta}
      </label>
      <div className="seleccion__recuadro">
        <select
          id={idCampo}
          className="seleccion__entrada"
          aria-describedby={descripcion}
          aria-invalid={error ? true : undefined}
          {...resto}
        >
          {opciones.map((opcion) =>
            opcion.grupo ? (
              <optgroup key={`grupo-${opcion.grupo}`} label={opcion.grupo}>
                {opcion.opciones.map(pintarOpcion)}
              </optgroup>
            ) : (
              pintarOpcion(opcion)
            ),
          )}
        </select>
        <ChevronDown
          className="seleccion__flecha"
          size={22}
          aria-hidden="true"
        />
      </div>
      {ayuda && (
        <p id={idAyuda} className="seleccion__ayuda">
          {ayuda}
        </p>
      )}
      {error && (
        <p id={idError} className="seleccion__error">
          <CircleAlert size={18} aria-hidden="true" />
          {error}
        </p>
      )}
    </div>
  )
}

function pintarOpcion({ valor, texto, desactivada = false }) {
  return (
    <option key={valor} value={valor} disabled={desactivada}>
      {texto}
    </option>
  )
}

export default CampoSeleccion
