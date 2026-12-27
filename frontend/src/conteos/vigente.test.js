import { describe, expect, it } from 'vitest'
import { vigentesPorLote } from './vigente.js'

const conteo = (id, hora, cambios = {}) => ({
  id,
  lote: { id: 'a', nombre: 'Lote de prueba A' },
  contado_el: `2026-01-10T${hora}+00:00`,
  ordenado_el: `2026-01-10T${hora}+00:00`,
  ...cambios,
})

// El que vale en el lote A, sea cual sea el orden de la lista
function valeEnA(...conteos) {
  const uno = vigentesPorLote(conteos).get('a').id
  const otro = vigentesPorLote(conteos.toReversed()).get('a').id
  expect(uno).toBe(otro)
  return uno
}

describe('vigentesPorLote', () => {
  it('vale el que se contó más tarde', () => {
    expect(valeEnA(conteo('2', '19:00:00'), conteo('1', '19:10:00'))).toBe('1')
  })

  it('en uno con la hora adelantada cuenta la hora del servidor', () => {
    const adelantado = conteo('9', '19:00:00', {
      contado_el: '2026-01-10T22:00:00+00:00',
    })

    expect(valeEnA(adelantado, conteo('1', '19:10:00'))).toBe('1')
  })

  it('si empatan, decide la hora del móvil y después el id', () => {
    const adelantado = conteo('1', '19:00:00', {
      contado_el: '2026-01-10T22:00:00+00:00',
    })

    expect(valeEnA(conteo('9', '19:00:00'), adelantado)).toBe('1')
    expect(valeEnA(conteo('1', '19:00:00'), conteo('2', '19:00:00'))).toBe('2')
  })

  it('compara instantes, aunque lleven distinta diferencia horaria', () => {
    const local = '2026-01-10T19:30:00+01:00' // 18:30 en UTC
    const enLocal = conteo('9', '', { contado_el: local, ordenado_el: local })

    expect(valeEnA(enLocal, conteo('1', '19:00:00'))).toBe('1')
  })

  it('separa los lotes', () => {
    const vigentes = vigentesPorLote([
      conteo('1', '19:00:00'),
      conteo('2', '18:00:00', { lote: { id: 'b' } }),
    ])

    expect([...vigentes.keys()]).toEqual(['a', 'b'])
  })
})
