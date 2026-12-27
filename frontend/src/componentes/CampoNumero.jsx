import { useId } from 'react'
import { CircleAlert, Minus, Plus } from 'lucide-react'
import './CampoNumero.css'

const CIFRAS = 4
const MAXIMO = 9999

/*
 * Número grande con botones − y +, para usarlo con una mano. También se puede
 * tocar el número y escribirlo con el teclado numérico.
 * - etiqueta: texto visible ("Adultos").
 * - de: a qué pertenece ("Lote de prueba A"). No se ve, pero completa el
 *   nombre para el lector de pantalla: en la pantalla hay varios iguales.
 * - valor: número, o null si está vacío. Vacío no es lo mismo que 0.
 * - alCambiar(numero | null).
 * - error: mensaje de error (opcional).
 * - id: id del campo (opcional; para poder llevar el foco a él).
 */
function CampoNumero({ etiqueta, de, valor, alCambiar, error, id }) {
  const idGenerado = useId()
  const idCampo = id ?? idGenerado
  const idError = `${idCampo}-error`

  function escribir(texto) {
    // Solo cifras: descarta signos, comas y espacios
    const cifras = texto.replace(/\D/g, '').slice(0, CIFRAS)
    alCambiar(cifras === '' ? null : Number(cifras))
  }

  return (
    <div
      className={`campo-numero ${error ? 'campo-numero--error' : ''}`.trim()}
    >
      <label htmlFor={idCampo} className="campo-numero__etiqueta">
        {etiqueta} <span className="solo-lectores">de {de}</span>
      </label>
      <div className="campo-numero__fila">
        <button
          type="button"
          className="campo-numero__boton"
          aria-label={`Quitar uno: ${etiqueta} de ${de}`}
          disabled={!valor}
          onClick={() => alCambiar(valor - 1)}
        >
          <Minus size={32} strokeWidth={3} aria-hidden="true" />
        </button>
        <input
          id={idCampo}
          // "text" con teclado numérico: "number" admite signos y decimales, y
          // la rueda del ratón cambia el número sin querer
          type="text"
          inputMode="numeric"
          enterKeyHint="done"
          autoComplete="off"
          className="campo-numero__entrada"
          placeholder="–"
          value={valor ?? ''}
          aria-invalid={error ? true : undefined}
          aria-describedby={error ? idError : undefined}
          onChange={(evento) => escribir(evento.target.value)}
          // Todo seleccionado: se escribe encima sin tener que borrar
          onFocus={(evento) => evento.target.select()}
          // Intro solo cierra el teclado: no guarda nada
          onKeyDown={(evento) => {
            if (evento.key === 'Enter') evento.target.blur()
          }}
        />
        <button
          type="button"
          className="campo-numero__boton"
          aria-label={`Añadir uno: ${etiqueta} de ${de}`}
          disabled={valor === MAXIMO}
          onClick={() => alCambiar((valor ?? 0) + 1)}
        >
          <Plus size={32} strokeWidth={3} aria-hidden="true" />
        </button>
      </div>
      {error && (
        <p id={idError} className="campo__error">
          <CircleAlert size={18} aria-hidden="true" />
          {error}
        </p>
      )}
    </div>
  )
}

export default CampoNumero
