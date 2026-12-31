import { describe, expect, it } from 'vitest'
import { calcularValor, precioParaApi } from '../utilidades/dinero.js'
import {
  cambiarModo,
  leerPrecio,
  precioInicial,
  resultadoDelPrecio,
  textoDelPrecio,
} from './precio.js'

const escribir = (modo, texto) => ({
  modo,
  escrito: { modo, texto },
  exacto: null,
})
const paraApi = (valor, cantidad) =>
  precioParaApi(leerPrecio(valor, cantidad).precio)
// Los importes llevan espacios fijos; aquí se comparan con normales
const resultado = (valor, cantidad) => {
  const textos = resultadoDelPrecio(valor, cantidad)
  return (
    textos &&
    [textos.destacado, textos.detalle].map((t) => t.replace(/\u00a0/g, ' '))
  )
}

describe('precioInicial', () => {
  it.each([
    [null, 'unidad', ''],
    ['12.500000', 'unidad', '12,50'],
    ['0.000000', 'unidad', '0,00'],
    ['33.333333', 'total', '100,00'],
    ['1234.500000', 'unidad', '1.234,50'],
  ])('%s se abre en modo %s y se ve "%s"', (precio, modo, texto) => {
    const valor = precioInicial(precio)

    expect(valor.modo).toBe(modo)
    expect(textoDelPrecio(valor, 3)).toBe(texto)
    // Sin tocarlo, sale exactamente el que había
    expect(paraApi(valor, 3)).toBe(precio)
  })

  it('sin tocarlo, el total sigue a la cantidad y el precio no cambia', () => {
    const valor = precioInicial('33.333333')

    expect(textoDelPrecio(valor, 2)).toBe('66,67')
    expect(paraApi(valor, 2)).toBe('33.333333')
    expect(paraApi(valor, null)).toBe('33.333333')
  })
})

describe('leerPrecio', () => {
  it('un total se reparte entre las unidades', () => {
    expect(paraApi(escribir('total', '1.234,50'), 4)).toBe('308.625000')
    expect(paraApi(escribir('total', '100'), 3)).toBe('33.333333')
  })

  it('un total escrito se queda igual si después cambia la cantidad', () => {
    const valor = escribir('total', '100')

    expect(textoDelPrecio(valor, 4)).toBe('100')
    expect(paraApi(valor, 4)).toBe('25.000000')
  })

  it('vacío es que no se sabe; 0, que no costó nada', () => {
    expect(paraApi(escribir('unidad', ''), 3)).toBeNull()
    expect(paraApi(escribir('total', '0'), 3)).toBe('0.000000')
  })

  it.each([
    ['unidad', '12,5,0', 'Escribe un importe como 1.234,50'],
    ['total', '10,123', 'Como máximo, 2 decimales'],
    ['unidad', '10,1234567', 'Como máximo, 6 decimales'],
    ['unidad', '10000000', 'El precio es demasiado alto'],
  ])('%s "%s": error', (modo, escrito, mensaje) => {
    expect(leerPrecio(escribir(modo, escrito), 1).error).toBe(mensaje)
    expect(resultadoDelPrecio(escribir(modo, escrito), 1)).toBeNull()
  })
})

describe('cambiarModo', () => {
  it('convierte lo escrito', () => {
    const total = cambiarModo(escribir('unidad', '10'), 'total', 3)
    expect(textoDelPrecio(total, 3)).toBe('30,00')

    const unidad = cambiarModo(escribir('total', '100'), 'unidad', 3)
    expect(textoDelPrecio(unidad, 3)).toBe('33,333333')
  })

  it('ir y volver no cambia el precio, aunque el total se vea redondeado', () => {
    const total = cambiarModo(escribir('unidad', '12,345678'), 'total', 1)
    expect(textoDelPrecio(total, 1)).toBe('12,35')

    const vuelta = cambiarModo(total, 'unidad', 1)
    expect(paraApi(vuelta, 1)).toBe('12.345678')
  })

  it('manda lo que se escribió, aunque se mire en el otro modo', () => {
    // Un total de 100 € con 1 unidad, visto por unidad; después son 3
    const total = cambiarModo(escribir('total', '100'), 'unidad', 1)
    expect(textoDelPrecio(total, 1)).toBe('100,00')
    expect(textoDelPrecio(total, 3)).toBe('33,333333')
    expect(textoDelPrecio(cambiarModo(total, 'total', 3), 3)).toBe('100')

    // Al revés: 10 € por unidad, visto por el total
    const unidad = cambiarModo(escribir('unidad', '10'), 'total', 1)
    expect(textoDelPrecio(unidad, 3)).toBe('30,00')
  })

  it('un precio guardado se mantiene por unidad en los dos modos', () => {
    const valor = cambiarModo(precioInicial('10.000000'), 'total', 1)
    expect(textoDelPrecio(valor, 3)).toBe('30,00')
    expect(paraApi(valor, 3)).toBe('10.000000')
  })

  it.each([
    ['sin cantidad', '100', null],
    ['si no se entiende', '12,5,0', 3],
    ['vacío', '', 3],
  ])('%s, deja el texto como está', (_, escrito, cantidad) => {
    const valor = cambiarModo(escribir('unidad', escrito), 'total', cantidad)
    expect(valor).toEqual(escribir('total', escrito))
  })
})

describe('resultadoDelPrecio', () => {
  it.each([
    ['total', '100', 3, ['≈ 33,33 € por unidad', 'Total: 100,00 €']],
    ['total', '1.234,50', 4, ['≈ 308,63 € por unidad', 'Total: 1.234,50 €']],
    ['unidad', '12.50', 10, ['Valor total: 125,00 €', '12,50 € por unidad']],
    // El detalle dice cómo se ha entendido el punto
    [
      'unidad',
      '1.234',
      2,
      ['Valor total: 2.468,00 €', '1.234,00 € por unidad'],
    ],
    ['unidad', '0', 2, ['Valor total: 0,00 €', '0,00 € por unidad']],
  ])('%s "%s" con %s unidades', (modo, escrito, cantidad, textos) => {
    expect(resultado(escribir(modo, escrito), cantidad)).toEqual(textos)
  })

  it('sin cantidad, muestra lo que se sabe y pide la cantidad', () => {
    expect(resultado(escribir('total', '100'), null)).toEqual([
      'Total: 100,00 €',
      'Escribe la cantidad para ver el precio por unidad',
    ])
    expect(resultado(escribir('unidad', '10'), null)).toEqual([
      '10,00 € por unidad',
      'Escribe la cantidad para ver el valor total',
    ])
  })

  it('sin nada escrito no hay nada que mostrar', () => {
    expect(resultadoDelPrecio(precioInicial(), 3)).toBeNull()
    expect(resultadoDelPrecio(escribir('total', ''), 3)).toBeNull()
  })

  it('el total que se enseña es siempre el que se escribió', () => {
    for (const cantidad of [1, 3, 7, 11, 365, 9999]) {
      const { precio } = leerPrecio(escribir('total', '99,99'), cantidad)
      expect(calcularValor(precio, cantidad)).toBe(9999n)
    }
  })
})
