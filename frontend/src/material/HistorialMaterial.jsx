import { useMemo, useRef, useState } from 'react'
import { ClockAlert } from 'lucide-react'
import Boton from '../componentes/Boton.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import { entradasDelHistorial } from './historial.js'
import './HistorialMaterial.css'

// Entradas que se ven hasta pulsar "Ver todo"
const RECIENTES = 10

/*
 * Historial de la ficha: qué se hizo, quién y cuándo, de lo más reciente a lo
 * más antiguo. Los textos se preparan en historial.js.
 * Lo que no se aplicó va en un recuadro de aviso, con la etiqueta "No
 * aplicado" (no se distingue solo por el color) y el motivo.
 */
function HistorialMaterial({ historial, opciones }) {
  const [completo, setCompleto] = useState(false)
  const titulo = useRef(null)
  const entradas = useMemo(
    () => entradasDelHistorial(historial, opciones),
    [historial, opciones],
  )
  const visibles = completo ? entradas : entradas.slice(0, RECIENTES)

  // El botón desaparece al pulsarlo: el foco pasa al título
  function verTodo() {
    setCompleto(true)
    titulo.current?.focus()
  }

  return (
    <section className="historial-material" aria-labelledby="historial-titulo">
      <h2 id="historial-titulo" ref={titulo} tabIndex={-1}>
        Historial
      </h2>
      <ol className="historial-material__lista">
        {visibles.map((entrada) => (
          <li key={entrada.id} className="historial-material__entrada">
            {entrada.titulo && (
              <p className="historial-material__linea">{entrada.titulo}</p>
            )}
            {entrada.lineas.map(({ campo, texto, motivo }) =>
              motivo ? (
                <div key={campo} className="historial-material__no-aplicado">
                  <Etiqueta pequena variante="aviso">
                    No aplicado
                  </Etiqueta>
                  <p className="historial-material__linea">{texto}</p>
                  <p className="historial-material__motivo">{motivo}</p>
                </div>
              ) : (
                <p key={campo} className="historial-material__linea">
                  {texto}
                </p>
              ),
            )}
            <p className="historial-material__autor">
              {entrada.autor} · {entrada.momento}
            </p>
            {entrada.horaAdelantada && (
              <p className="historial-material__adelantada">
                <ClockAlert size={18} aria-hidden="true" />
                Hora del móvil adelantada: marcaba el {entrada.horaAdelantada} y
                se ha usado la del servidor.
              </p>
            )}
          </li>
        ))}
      </ol>
      {!completo && entradas.length > RECIENTES && (
        <Boton variante="secundario" bloque onClick={verTodo}>
          Ver todo ({entradas.length})
        </Boton>
      )}
    </section>
  )
}

export default HistorialMaterial
