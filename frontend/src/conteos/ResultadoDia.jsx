import { CircleCheck, CircleDashed, TriangleAlert } from 'lucide-react'
import Etiqueta from '../componentes/Etiqueta.jsx'
import { textoDelDia } from './resumen.js'
import './ResultadoDia.css'

/*
 * Resultado de un día: "Cuadra", "Faltan 2 · Sobran 2", "Incompleto: 2 de 3
 * lotes"… Siempre con icono y texto, no solo con color.
 * - resumen: lo que devuelve resumenDelDia().
 */
function ResultadoDia({ resumen }) {
  const { faltan, sobran, incompleto } = resumen

  return (
    <div className="resultado-dia">
      {faltan + sobran > 0 && (
        <Etiqueta variante="aviso">
          <TriangleAlert size={16} aria-hidden="true" />
          {textoDelDia({ ...resumen, incompleto: false })}
        </Etiqueta>
      )}
      {incompleto && (
        <Etiqueta>
          <CircleDashed size={16} aria-hidden="true" />
          {textoDelDia({ ...resumen, faltan: 0, sobran: 0 })}
        </Etiqueta>
      )}
      {faltan + sobran === 0 && !incompleto && (
        <Etiqueta variante="principal">
          <CircleCheck size={16} aria-hidden="true" />
          Cuadra
        </Etiqueta>
      )}
    </div>
  )
}

export default ResultadoDia
