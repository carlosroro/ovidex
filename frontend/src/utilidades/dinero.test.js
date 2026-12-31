import { describe, expect, it } from 'vitest'
import {
  calcularValor,
  DECIMALES_POR_EL_TOTAL,
  DECIMALES_POR_UNIDAD,
  formatearPrecio,
  formatearValor,
  leerImporte,
  precioDesdeApi,
  precioDesdeTotal,
  precioParaApi,
  precioParaCampo,
  sumarValores,
  superaElMaximo,
  totalParaCampo,
} from './dinero.js'

const PRECIO_MAXIMO = '9999999.999999'

/* Los textos llevan un espacio que no se parte; aquí se comparan con uno normal. */
const conEspacios = (texto) => texto.replaceAll('\u00a0', ' ')

/* Lo escrito, como lo recibiría la API: más fácil de leer que las millonésimas. */
const leer = (texto, decimales = DECIMALES_POR_UNIDAD) =>
  precioParaApi(leerImporte(texto, decimales).importe)

describe('leerImporte', () => {
  it.each([
    ['1234', '1234.000000'],
    ['1234,5', '1234.500000'],
    ['1.234,50', '1234.500000'],
    ['1.234.567,89', '1234567.890000'],
    ['33,333333', '33.333333'],
    ['0', '0.000000'],
    ['0,05', '0.050000'],
    [' 12,50 ', '12.500000'],
    ['12,50 €', '12.500000'],
    // A medio escribir
    ['12,', '12.000000'],
    ['12.', '12.000000'],
  ])('"%s" se entiende', (texto, esperado) => {
    expect(leer(texto)).toBe(esperado)
  })

  it.each([
    ['1.234', '1234.000000'],
    ['12.345.678', '12345678.000000'],
    ['12.5', '12.500000'],
    ['12.50', '12.500000'],
    ['1234.50', '1234.500000'],
  ])(
    'el punto de "%s" es de miles o decimal según lo que sigue',
    (texto, esperado) => {
      expect(leer(texto)).toBe(esperado)
    },
  )

  it.each([
    '12,5,0',
    '1.23.456',
    '1.23,50',
    '1,234.50',
    // Podría ser 0,125 o un error: mejor preguntar que adivinar
    '0.125',
    '1234.567',
    '1 234',
    '-5',
    '1e3',
    'abc',
    ',',
    '€',
  ])('"%s" no se entiende', (texto) => {
    expect(leerImporte(texto, DECIMALES_POR_UNIDAD)).toEqual({
      importe: null,
      error: 'Escribe un importe como 1.234,50',
    })
  })

  it('vacío no es un error ni es cero', () => {
    expect(leerImporte('', 2)).toEqual({ importe: null, error: null })
    expect(leerImporte('   ', 2)).toEqual({ importe: null, error: null })
    expect(leerImporte('0', 2).importe).toBe(0n)
  })

  it('no redondea en silencio si hay demasiados decimales', () => {
    expect(leerImporte('12,505', DECIMALES_POR_EL_TOTAL)).toEqual({
      importe: null,
      error: 'Como máximo, 2 decimales',
    })
    expect(leerImporte('1,1234567', DECIMALES_POR_UNIDAD).error).toBe(
      'Como máximo, 6 decimales',
    )
  })
})

describe('precio de la API', () => {
  it.each(['0.000000', '0.000001', '33.333333', '1234.500000', PRECIO_MAXIMO])(
    '%s va y vuelve igual',
    (precio) => {
      expect(precioParaApi(precioDesdeApi(precio))).toBe(precio)
    },
  )

  it('sin precio', () => {
    expect(precioDesdeApi(null)).toBeNull()
    expect(precioParaApi(null)).toBeNull()
  })

  it('avisa si pasa del máximo', () => {
    expect(superaElMaximo(precioDesdeApi(PRECIO_MAXIMO))).toBe(false)
    expect(superaElMaximo(precioDesdeApi('10000000.000000'))).toBe(true)
    expect(superaElMaximo(null)).toBe(false)
  })
})

describe('precioDesdeTotal', () => {
  it.each([
    ['100', 3, '33.333333'],
    ['200', 3, '66.666667'],
    ['1.234,50', 4, '308.625000'],
    ['0', 5, '0.000000'],
  ])('%s € entre %i', (total, cantidad, esperado) => {
    const { importe } = leerImporte(total, DECIMALES_POR_EL_TOTAL)

    expect(precioParaApi(precioDesdeTotal(importe, cantidad))).toBe(esperado)
  })

  it('sin total o sin cantidad no hay precio', () => {
    expect(precioDesdeTotal(null, 3)).toBeNull()
    expect(precioDesdeTotal(100n, null)).toBeNull()
    expect(precioDesdeTotal(100n, 0)).toBeNull()
  })
})

describe('calcularValor', () => {
  it.each([
    ['33.333333', 3, '100,00 €'],
    ['33.333333', 2, '66,67 €'],
    // Medio céntimo, hacia arriba. Con números normales, 1.005 da 1,00.
    ['0.005000', 1, '0,01 €'],
    ['1.005000', 1, '1,01 €'],
    ['0.004999', 1, '0,00 €'],
    ['0.000000', 5, '0,00 €'],
    // No cabe con exactitud en un número normal
    [PRECIO_MAXIMO, 9999, '99.989.999.999,99 €'],
  ])('%s € × %i', (precio, cantidad, esperado) => {
    const valor = calcularValor(precioDesdeApi(precio), cantidad)

    expect(conEspacios(formatearValor(valor))).toBe(esperado)
  })

  it('sin precio o sin cantidad no hay valor', () => {
    expect(calcularValor(null, 3)).toBeNull()
    expect(calcularValor(100n, null)).toBeNull()
  })

  it.each(['0,01', '0,05', '1', '99,99', '100', '1.234,50', '9.999.999,99'])(
    'un total de %s € vuelve exacto con cualquier cantidad de 1 a 9999',
    (texto) => {
      const { importe } = leerImporte(texto, DECIMALES_POR_EL_TOTAL)
      const fallan = []

      for (let cantidad = 1; cantidad <= 9999; cantidad++) {
        const valor = calcularValor(
          precioDesdeTotal(importe, cantidad),
          cantidad,
        )
        if (valor * 10_000n !== importe) fallan.push(cantidad)
      }

      expect(fallan).toEqual([])
    },
  )
})

describe('sumarValores', () => {
  it('suma los que tienen precio y cuenta los que no', () => {
    expect(sumarValores([10000n, null, 5050n, null])).toEqual({
      total: 15050n,
      sinPrecio: 2,
    })
  })

  it('suma los valores ya redondeados, como se ven', () => {
    // 0,005 € tres veces: se ven tres de 0,01 € y el total es 0,03 €
    const valor = calcularValor(precioDesdeApi('0.005000'), 1)

    expect(sumarValores([valor, valor, valor]).total).toBe(3n)
  })

  it('sin valores', () => {
    expect(sumarValores([])).toEqual({ total: 0n, sinPrecio: 0 })
  })
})

describe('mostrar', () => {
  it.each([
    [0n, '0,00 €'],
    [5n, '0,05 €'],
    [99900n, '999,00 €'],
    [123450n, '1.234,50 €'],
    [123456789n, '1.234.567,89 €'],
  ])('valor de %s céntimos', (centimos, esperado) => {
    expect(conEspacios(formatearValor(centimos))).toBe(esperado)
  })

  it('el € no se separa del número al partir la línea', () => {
    expect(formatearValor(100n)).toBe('1,00\u00a0€')
  })

  it.each([
    ['12.500000', '12,50 €'],
    ['0.000000', '0,00 €'],
    ['33.333333', '≈ 33,33 €'],
    ['308.625000', '≈ 308,63 €'],
    ['0.000001', '≈ 0,00 €'],
  ])('precio %s', (precio, esperado) => {
    expect(conEspacios(formatearPrecio(precioDesdeApi(precio)))).toBe(esperado)
  })
})

describe('textos para los campos', () => {
  it.each([
    ['12.500000', '12,50'],
    ['4.000000', '4,00'],
    ['1234.500000', '1.234,50'],
    ['33.333333', '33,333333'],
    ['0.125000', '0,125'],
    [PRECIO_MAXIMO, '9.999.999,999999'],
  ])('el precio %s se escribe entero y se lee igual', (precio, esperado) => {
    const texto = precioParaCampo(precioDesdeApi(precio))

    expect(texto).toBe(esperado)
    expect(leer(texto)).toBe(precio)
  })

  it('el total se escribe con dos decimales', () => {
    expect(totalParaCampo(123450n)).toBe('1.234,50')
  })

  it('sin importe, vacíos', () => {
    expect(precioParaCampo(null)).toBe('')
    expect(totalParaCampo(null)).toBe('')
  })
})
