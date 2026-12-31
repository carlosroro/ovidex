import { describe, expect, it } from 'vitest'
import { mismoTexto, porNombre, sinEspacios, sinTildes } from './texto.js'

describe('porNombre', () => {
  it('sin distinguir mayúsculas ni tildes, y los números en orden natural', () => {
    const lista = ['Lote 10', 'ámbar', 'Lote 2', 'Base'].map((nombre) => ({
      nombre,
    }))

    expect(lista.sort(porNombre).map((elemento) => elemento.nombre)).toEqual([
      'ámbar',
      'Base',
      'Lote 2',
      'Lote 10',
    ])
  })
})

describe('mismoTexto', () => {
  it.each([
    ['Comedero de prueba', 'comedero de PRUEBA', true],
    ['Almacén', 'almacen', true],
    [' Nave  de prueba', 'Nave de prueba ', true],
    ['Peña', 'Pena', false],
    ['Nave 1', 'Nave 01', false],
    ['Nave 1', 'Nave 2', false],
  ])('"%s" y "%s": %s', (a, b, esperado) => {
    expect(mismoTexto(a, b)).toBe(esperado)
  })
})

it('sinEspacios quita los de los lados y junta los seguidos', () => {
  expect(sinEspacios('  Nave \n  1 ')).toBe('Nave 1')
})

it('sinTildes sirve para buscar', () => {
  expect(sinTildes('Lucía')).toBe('lucia')
  expect(sinTildes(null)).toBe('')
})
