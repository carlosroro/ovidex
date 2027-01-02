import { describe, expect, it } from 'vitest'
import { camposDistintos } from './cambios.js'

const antes = { raza: 'A', notas: null, fecha: '2021-01-01', precision: 'mes' }
const juntos = [['fecha', 'precision']]

describe('camposDistintos', () => {
  it('solo los que tienen otro valor', () => {
    expect(camposDistintos(antes, { ...antes, raza: 'B' })).toEqual({
      raza: 'B',
    })
  })

  it('un campo vaciado va como null', () => {
    expect(camposDistintos(antes, { ...antes, raza: null })).toEqual({
      raza: null,
    })
  })

  it('sin cambios, nada', () => {
    expect(camposDistintos(antes, { ...antes }, { juntos })).toEqual({})
  })

  it('si cambia un campo de un grupo, va el grupo entero', () => {
    expect(
      camposDistintos(antes, { ...antes, precision: 'anio' }, { juntos }),
    ).toEqual({ fecha: '2021-01-01', precision: 'anio' })
  })

  it('los campos en duda van aunque valgan lo mismo que al principio', () => {
    expect(
      camposDistintos(antes, { ...antes }, { enDuda: { raza: 'B' } }),
    ).toEqual({ raza: 'A' })
  })
})
