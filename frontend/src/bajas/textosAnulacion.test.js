import { describe, expect, it } from 'vitest'
import { explicacionAnular, resultadoAnulacion } from './textosAnulacion.js'

const ACTIVO = { id: 'lote-a', nombre: 'Lote de prueba A', estado: 'activo' }
const ARCHIVADO = {
  id: 'lote-z',
  nombre: 'Lote de prueba archivado',
  estado: 'archivado',
}

const enLote = (lote) => ({ lote_id: lote.id, lote })
const SIN_LOTE = { lote_id: null, lote: null }

describe('explicacionAnular', () => {
  it('con el lote archivado: volverá sin lote', () => {
    expect(explicacionAnular(enLote(ARCHIVADO))).toBe(
      'El animal volverá al rebaño como activo. Su lote, «Lote de prueba archivado», está archivado, así que volverá sin lote.',
    )
  })

  it('con el lote activo: seguirá en él', () => {
    expect(explicacionAnular(enLote(ACTIVO))).toBe(
      'El animal volverá al rebaño como activo. Seguirá en el lote «Lote de prueba A».',
    )
  })

  it('sin lote: seguirá sin lote', () => {
    expect(explicacionAnular(SIN_LOTE)).toBe(
      'El animal volverá al rebaño como activo. Seguirá sin lote.',
    )
  })
})

describe('resultadoAnulacion', () => {
  it('ha salido de su lote archivado: lo dice', () => {
    expect(resultadoAnulacion(enLote(ARCHIVADO), SIN_LOTE)).toBe(
      'El animal vuelve a estar activo y se ha quedado sin lote, porque su lote «Lote de prueba archivado» está archivado.',
    )
  })

  it('sigue en su lote', () => {
    expect(resultadoAnulacion(enLote(ACTIVO), enLote(ACTIVO))).toBe(
      'El animal vuelve a estar activo en el lote «Lote de prueba A».',
    )
  })

  it('no tenía lote', () => {
    expect(resultadoAnulacion(SIN_LOTE, SIN_LOTE)).toBe(
      'El animal vuelve a estar activo, sin lote.',
    )
  })

  it('se basa en lo que ha pasado, no en lo que se anunció', () => {
    // El diálogo anunció que seguiría en un lote activo, pero otra persona
    // lo archivó entre medias y la API lo ha sacado del lote
    expect(resultadoAnulacion(enLote(ACTIVO), SIN_LOTE)).toContain(
      'se ha quedado sin lote',
    )
  })
})
