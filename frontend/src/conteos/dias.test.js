import { describe, expect, it } from 'vitest'
import { agruparPorDia, puntosDelPeriodo } from './dias.js'

const conteo = (fecha, cambios = {}) => ({
  fecha,
  adultos: 10,
  adultos_esperados: 10,
  corderos: null,
  lotes_previstos: 1,
  ...cambios,
})

describe('agruparPorDia', () => {
  it('junta los lotes de cada día, del más reciente al más antiguo', () => {
    const dias = agruparPorDia([
      conteo('2026-01-08'),
      conteo('2026-01-10', { corderos: 3 }),
      conteo('2026-01-08', { adultos: 5 }),
    ])

    expect(dias.map((d) => d.fecha)).toEqual(['2026-01-10', '2026-01-08'])
    expect(dias[1].resumen).toMatchObject({ adultos: 15, contados: 2 })
  })
})

describe('puntosDelPeriodo', () => {
  it('deja sin valor los días sin contar, los incompletos y los corderos sin contar', () => {
    const dias = agruparPorDia([
      conteo('2026-01-07', { corderos: 0 }),
      conteo('2026-01-09', { lotes_previstos: 2, corderos: 4 }),
      conteo('2026-01-10'),
    ])

    expect(
      puntosDelPeriodo(dias, { desde: '2026-01-07', hasta: '2026-01-10' }),
    ).toEqual([
      { fecha: '2026-01-07', adultos: 10, corderos: 0 },
      { fecha: '2026-01-08', adultos: null, corderos: null },
      { fecha: '2026-01-09', adultos: null, corderos: null },
      { fecha: '2026-01-10', adultos: 10, corderos: null },
    ])
  })
})
