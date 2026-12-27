import { describe, expect, it } from 'vitest'
import { recuentosPorLote } from '../lotes/recuentos.js'
import { numeroDeLotesPrevistos, separarLotes } from './lotesPrevistos.js'

const lote = (id, cambios = {}) => ({
  id,
  nombre: `Lote de prueba ${id}`,
  estado: 'activo',
  cuenta_corderos: false,
  ...cambios,
})

const animalEn = (lote_id, cambios = {}) => ({
  id: `animal-${lote_id}`,
  sexo: 'hembra',
  estado: 'activa',
  lote_id,
  ...cambios,
})

const ids = (lotes) => lotes.map((l) => l.id)

describe('separarLotes', () => {
  it('separa los que hay que contar de los vacíos, sin los archivados', () => {
    const lotes = [
      lote('con-animales'),
      lote('vacio'),
      lote('con-corderos', { cuenta_corderos: true }),
      lote('solo-bajas'),
      lote('ya-contado'),
      lote('archivado', { estado: 'archivado' }),
    ]
    const recuentos = recuentosPorLote([
      animalEn('con-animales'),
      animalEn('solo-bajas', { estado: 'baja' }),
    ])

    const { previstos, vacios } = separarLotes(
      lotes,
      recuentos,
      new Set(['ya-contado', 'archivado']),
    )

    expect(ids(previstos)).toEqual([
      'con-animales',
      'con-corderos',
      'ya-contado',
    ])
    expect(ids(vacios)).toEqual(['vacio', 'solo-bajas'])
  })
})

describe('numeroDeLotesPrevistos', () => {
  it('suma los contados que no estaban previstos, sin repetir', () => {
    expect(numeroDeLotesPrevistos([lote('a'), lote('b')], ['a'])).toBe(2)
    expect(numeroDeLotesPrevistos([lote('a')], ['a', 'vacio'])).toBe(2)
  })
})
