import { describe, expect, it } from 'vitest'
import {
  finAnterior,
  finSiguiente,
  leerPeriodo,
  parametrosDe,
} from './periodo.js'

const HOY = '2026-01-10'
const leer = (texto) => leerPeriodo(new URLSearchParams(texto), HOY)

describe('periodo del historial', () => {
  it('por defecto son los últimos 30 días, contando hoy', () => {
    expect(leer('')).toEqual({
      valor: '30d',
      desde: '2025-12-12',
      hasta: HOY,
      esActual: true,
    })
  })

  it('lee el periodo de la dirección', () => {
    expect(leer('periodo=1a&hasta=2025-12-31')).toEqual({
      valor: '1a',
      desde: '2025-01-01',
      hasta: '2025-12-31',
      esActual: false,
    })
  })

  it.each(['hasta=2026-02-01', 'hasta=2025-02-31', 'periodo=x&hasta=hola'])(
    'ignora lo futuro o no válido (%s)',
    (texto) => expect(leer(texto)).toEqual(leer('')),
  )

  it('"Anterior" y "Siguiente" vuelven al mismo sitio', () => {
    const actual = leer('periodo=3m')
    const fin = finAnterior(actual)
    const anterior = leer(`periodo=3m&hasta=${fin}`)

    expect(anterior.hasta < actual.desde).toBe(true)
    expect(finSiguiente(anterior, HOY)).toBe(HOY)
  })

  it('"Siguiente" no pasa de hoy', () => {
    expect(finSiguiente(leer('hasta=2026-01-05'), HOY)).toBe(HOY)
  })

  it('si termina hoy no se escribe la fecha en la dirección', () => {
    expect(parametrosDe('3m', HOY, HOY)).toEqual({ periodo: '3m' })
    expect(parametrosDe('3m', '2026-01-01', HOY)).toEqual({
      periodo: '3m',
      hasta: '2026-01-01',
    })
  })
})
