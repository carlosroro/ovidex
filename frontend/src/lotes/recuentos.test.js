import { describe, expect, it } from 'vitest'
import {
  RECUENTO_VACIO,
  recuentoDe,
  recuentosPorLote,
  textoRecuento,
} from './recuentos.js'

// Animal de prueba: hembra activa sin lote, salvo lo que se cambie
let siguiente = 1
function animal(cambios = {}) {
  return {
    id: `id-${siguiente++}`,
    sexo: 'hembra',
    estado: 'activa',
    lote_id: null,
    ...cambios,
  }
}

describe('recuentosPorLote', () => {
  it('cuenta ovejas y carneros activos de cada lote', () => {
    const recuentos = recuentosPorLote([
      animal({ lote_id: 'a' }),
      animal({ lote_id: 'a' }),
      animal({ lote_id: 'a' }),
      animal({ lote_id: 'a', sexo: 'macho' }),
      animal({ lote_id: 'b', sexo: 'macho' }),
    ])

    expect(recuentoDe(recuentos, 'a')).toEqual({
      ovejas: 3,
      carneros: 1,
      total: 4,
    })
    expect(recuentoDe(recuentos, 'b')).toEqual({
      ovejas: 0,
      carneros: 1,
      total: 1,
    })
  })

  it('no cuenta los animales de baja', () => {
    const recuentos = recuentosPorLote([
      animal({ lote_id: 'a' }),
      animal({ lote_id: 'a', estado: 'baja' }),
      animal({ lote_id: 'a', sexo: 'macho', estado: 'baja' }),
    ])

    expect(recuentoDe(recuentos, 'a')).toEqual({
      ovejas: 1,
      carneros: 0,
      total: 1,
    })
  })

  it('los animales sin lote se cuentan aparte', () => {
    const recuentos = recuentosPorLote([
      animal(),
      animal({ sexo: 'macho' }),
      animal({ lote_id: 'a' }),
    ])

    expect(recuentoDe(recuentos, null)).toEqual({
      ovejas: 1,
      carneros: 1,
      total: 2,
    })
  })

  it('un lote sin animales activos da ceros', () => {
    const recuentos = recuentosPorLote([
      animal({ lote_id: 'a', estado: 'baja' }),
    ])

    expect(recuentoDe(recuentos, 'a')).toEqual(RECUENTO_VACIO)
    expect(recuentoDe(recuentos, 'no-existe')).toEqual(RECUENTO_VACIO)
  })

  it('con el censo vacío todo son ceros', () => {
    expect(recuentoDe(recuentosPorLote([]), null)).toEqual(RECUENTO_VACIO)
  })

  it('no modifica el recuento vacío compartido', () => {
    recuentosPorLote([animal({ lote_id: 'a' })])

    expect(RECUENTO_VACIO).toEqual({ ovejas: 0, carneros: 0, total: 0 })
  })
})

describe('textoRecuento', () => {
  it('en plural', () => {
    expect(textoRecuento({ ovejas: 12, carneros: 2 })).toBe(
      '12 ovejas · 2 carneros',
    )
  })

  it('en singular', () => {
    expect(textoRecuento({ ovejas: 1, carneros: 1 })).toBe(
      '1 oveja · 1 carnero',
    )
  })

  it('con ceros', () => {
    expect(textoRecuento(RECUENTO_VACIO)).toBe('0 ovejas · 0 carneros')
  })
})
