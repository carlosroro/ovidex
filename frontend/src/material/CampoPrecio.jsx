import { useState } from 'react'
import CampoTexto from '../componentes/CampoTexto.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import {
  cambiarModo,
  leerPrecio,
  resultadoDelPrecio,
  textoDelPrecio,
} from './precio.js'
import './CampoPrecio.css'

const MODOS = [
  { valor: 'unidad', texto: 'Por unidad' },
  { valor: 'total', texto: 'Por el total' },
]

const ETIQUETAS = {
  unidad: 'Precio por unidad (€)',
  total: 'Precio total (€)',
}

/*
 * Precio de compra: se elige si se escribe por unidad o por el total y, según
 * se escribe, se ve debajo lo que resulta. Las cuentas están en precio.js.
 *
 * - valor: { modo, escrito, exacto } (ver precio.js).
 * - alCambiar(valor).
 * - cantidad: la que hay en ese momento en el formulario, o null.
 * - error: mensaje de error al guardar (opcional).
 * - ref: va al importe, para llevar el foco a él si tiene un error.
 */
function CampoPrecio({ valor, alCambiar, cantidad, error, ref }) {
  // Un importe a medio escribir puede no entenderse todavía: el error se
  // muestra al salir del campo
  const [haSalido, setHaSalido] = useState(false)
  const errorDeLectura = leerPrecio(valor, cantidad).error
  const resultado = resultadoDelPrecio(valor, cantidad)

  return (
    <div className="campo-precio">
      <GrupoOpciones
        leyenda="Precio de compra"
        opciones={MODOS}
        valor={valor.modo}
        alCambiar={(modo) => alCambiar(cambiarModo(valor, modo, cantidad))}
      />

      <CampoTexto
        ref={ref}
        etiqueta={ETIQUETAS[valor.modo]}
        ayuda="Opcional. Déjalo vacío si no lo sabes; si no costó nada, escribe 0."
        inputMode="decimal"
        autoComplete="off"
        placeholder="0,00"
        value={textoDelPrecio(valor, cantidad)}
        onChange={(e) =>
          alCambiar({
            ...valor,
            escrito: { modo: valor.modo, texto: e.target.value },
          })
        }
        onFocus={() => setHaSalido(false)}
        onBlur={() => setHaSalido(true)}
        error={error ?? (haSalido ? errorDeLectura : null)}
      />

      {/* Siempre presente, aunque esté vacío: así el lector de pantalla
          anuncia lo que va apareciendo dentro */}
      <p className="campo-precio__resultado" role="status">
        {resultado && (
          <>
            <strong>{resultado.destacado}</strong>
            {resultado.detalle && <span>{resultado.detalle}</span>}
          </>
        )}
      </p>
    </div>
  )
}

export default CampoPrecio
