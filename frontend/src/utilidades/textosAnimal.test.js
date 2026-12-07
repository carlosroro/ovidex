import { describe, expect, it } from 'vitest'
import {
  fechaDeBaja,
  TEXTOS_CAUSA_MUERTE,
  TEXTOS_MOTIVO_BAJA,
  textoEnlaceAnimal,
  tipoDeAnimal,
  tituloAnimal,
} from './textosAnimal.js'

describe('textos de las bajas', () => {
  it('un texto para cada motivo de la API', () => {
    expect(TEXTOS_MOTIVO_BAJA).toEqual({
      venta: 'Venta',
      muerte: 'Muerte',
      sacrificio: 'Sacrificio',
    })
  })

  it('un texto para cada causa de muerte de la API, en su orden', () => {
    expect(Object.keys(TEXTOS_CAUSA_MUERTE)).toEqual([
      'enfermedad',
      'parto',
      'accidente',
      'ataque_animales',
      'vejez',
      'desconocida',
      'otra',
    ])
    expect(Object.values(TEXTOS_CAUSA_MUERTE)).toEqual([
      'Enfermedad',
      'Problemas en el parto',
      'Accidente',
      'Ataque de animales',
      'Vejez',
      'Desconocida',
      'Otra',
    ])
  })
})

describe('fechaDeBaja', () => {
  it.each([
    ['2026-12-03', 'exacta', '03/12/2026'],
    ['2019-05-01', 'mes', '05/2019 (aprox.)'],
    ['2019-01-01', 'anio', '2019 (aprox.)'],
  ])('%s con precisión %s → "%s"', (fecha, precision, esperado) => {
    expect(fechaDeBaja({ fecha, precision_fecha: precision })).toBe(esperado)
  })
})

describe('tipoDeAnimal', () => {
  it.each([
    [{ sexo: 'hembra', reproductor: false }, 'Oveja'],
    [{ sexo: 'macho', reproductor: true }, 'Carnero reproductor'],
    [{ sexo: 'macho', reproductor: false }, 'Macho'],
  ])('%o → "%s"', (animal, esperado) => {
    expect(tipoDeAnimal(animal)).toBe(esperado)
  })
})

describe('tituloAnimal', () => {
  it('usa el nombre o número', () => {
    expect(
      tituloAnimal({
        nombre_o_numero: 'Prueba 7',
        codigo_oficial: 'ES000000000007',
      }),
    ).toBe('Prueba 7')
  })

  it('sin nombre, los últimos 4 dígitos del crotal', () => {
    expect(
      tituloAnimal({ nombre_o_numero: null, codigo_oficial: 'ES000000000123' }),
    ).toBe('…0123')
  })
})

describe('textoEnlaceAnimal', () => {
  it('nombre y últimos dígitos', () => {
    expect(
      textoEnlaceAnimal({
        nombre_o_numero: 'Prueba 5',
        codigo_oficial: 'ES000000000005',
      }),
    ).toBe('Prueba 5 · …0005')
  })

  it('sin nombre, el crotal agrupado', () => {
    expect(
      textoEnlaceAnimal({
        nombre_o_numero: null,
        codigo_oficial: 'ES000000000002',
      }),
    ).toBe('ES 0000 0000 0002')
  })
})
