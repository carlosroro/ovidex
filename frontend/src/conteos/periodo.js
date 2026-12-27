import { esFecha, sumarDias } from '../utilidades/fechas.js'

/*
 * Periodo del historial de conteos. Se guarda en la dirección:
 *   ?periodo=3m&hasta=2026-01-10
 * Sin "periodo" son 30 días y sin "hasta" termina hoy.
 *
 * Los periodos son siempre del mismo número de días. Así "Anterior" y
 * "Siguiente" vuelven exactamente al mismo sitio, cosa que no pasaría con
 * meses de 28 a 31 días.
 */
export const PERIODOS = [
  { valor: '30d', texto: '30 días', dias: 30 },
  { valor: '3m', texto: '3 meses', dias: 91 },
  { valor: '1a', texto: '1 año', dias: 365 },
]

/*
 * Periodo que indica la dirección (un URLSearchParams): { valor, desde,
 * hasta, esActual }. Lo que no sea válido, o sea futuro, se ignora.
 */
export function leerPeriodo(parametros, hoy) {
  const { valor, dias } =
    PERIODOS.find((p) => p.valor === parametros.get('periodo')) ?? PERIODOS[0]
  const pedido = parametros.get('hasta')
  const hasta = esFecha(pedido) && pedido < hoy ? pedido : hoy

  return {
    valor,
    desde: sumarDias(hasta, 1 - dias),
    hasta,
    esActual: hasta === hoy,
  }
}

/* Parámetros de la dirección para un periodo que termina en "hasta". */
export function parametrosDe(valor, hasta, hoy) {
  // Si termina hoy no se escribe: mañana seguirá siendo "hasta hoy"
  return hasta >= hoy ? { periodo: valor } : { periodo: valor, hasta }
}

/* Último día del periodo anterior y del siguiente (nunca pasa de hoy). */
export const finAnterior = ({ desde }) => sumarDias(desde, -1)

export function finSiguiente({ valor, hasta }, hoy) {
  const { dias } = PERIODOS.find((p) => p.valor === valor)
  const fin = sumarDias(hasta, dias)
  return fin > hoy ? hoy : fin
}
