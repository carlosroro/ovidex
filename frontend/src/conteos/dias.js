import { sumarDias } from '../utilidades/fechas.js'
import { resumenDelDia } from './resumen.js'

/*
 * Días con conteos, del más reciente al más antiguo: [{ fecha, resumen }].
 * Recibe los conteos que valen (uno por lote y día).
 */
export function agruparPorDia(conteos) {
  const porFecha = Map.groupBy(conteos, (conteo) => conteo.fecha)

  return [...porFecha]
    .map(([fecha, delDia]) => ({ fecha, resumen: resumenDelDia(delDia) }))
    .sort((a, b) => (a.fecha < b.fecha ? 1 : -1))
}

/*
 * Puntos del gráfico: uno por cada día del periodo, del más antiguo al más
 * reciente: [{ fecha, adultos, corderos }].
 *
 * Un día sin conteos o incompleto lleva null, que se dibuja como un hueco.
 * Con un 0, o con el total a medias, parecería que faltan animales.
 */
export function puntosDelPeriodo(dias, { desde, hasta }) {
  const porFecha = new Map(dias.map((dia) => [dia.fecha, dia.resumen]))
  const puntos = []

  for (let fecha = desde; fecha <= hasta; fecha = sumarDias(fecha, 1)) {
    const resumen = porFecha.get(fecha)
    const completo = resumen && !resumen.incompleto

    puntos.push({
      fecha,
      adultos: completo ? resumen.adultos : null,
      corderos: completo && resumen.corderosContados ? resumen.corderos : null,
    })
  }

  return puntos
}
