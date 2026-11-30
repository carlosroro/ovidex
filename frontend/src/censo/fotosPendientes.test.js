import { describe, expect, it } from 'vitest'
import {
  animalesSinFotos,
  faltanFotos,
  textoFotosPendientes,
} from './fotosPendientes.js'

const animal = (cara, costado, estado = 'activa') => ({
  estado,
  tiene_foto_cara: cara,
  tiene_foto_costado: costado,
})

describe('fotos pendientes', () => {
  it.each([
    ['sin ninguna', false, false, 'Sin fotos'],
    ['sin costado', true, false, 'Falta costado'],
    ['sin cara', false, true, 'Falta cara'],
    ['con las dos', true, true, null],
  ])('animal activo %s → %s', (_, cara, costado, texto) => {
    expect(textoFotosPendientes(animal(cara, costado))).toBe(texto)
    expect(faltanFotos(animal(cara, costado))).toBe(texto !== null)
  })

  it('a un animal de baja no se le marcan fotos pendientes', () => {
    expect(faltanFotos(animal(false, false, 'baja'))).toBe(false)
    expect(textoFotosPendientes(animal(false, false, 'baja'))).toBeNull()
  })

  it('lista los activos con alguna foto pendiente, en el mismo orden', () => {
    const lista = [
      { id: 1, ...animal(false, false) },
      { id: 2, ...animal(true, true) },
      { id: 3, ...animal(false, false, 'baja') },
      { id: 4, ...animal(true, false) },
    ]

    expect(animalesSinFotos(lista).map((a) => a.id)).toEqual([1, 4])
  })
})
