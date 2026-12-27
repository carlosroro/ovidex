import { CircleCheck, TriangleAlert } from 'lucide-react'
import Etiqueta from '../componentes/Etiqueta.jsx'
import { textoDiferencia } from './resumen.js'

/*
 * "Cuadra", "Faltan 2", "Sobra 1"… con su icono, para que no dependa solo del
 * color.
 */
function ResultadoConteo({ diferencia, pequena }) {
  const cuadra = diferencia === 0
  const Icono = cuadra ? CircleCheck : TriangleAlert

  return (
    <Etiqueta variante={cuadra ? 'principal' : 'aviso'} pequena={pequena}>
      <Icono size={16} aria-hidden="true" />
      {textoDiferencia(diferencia)}
    </Etiqueta>
  )
}

export default ResultadoConteo
