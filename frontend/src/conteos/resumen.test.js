import { describe, expect, it } from 'vitest'
import {
  diferenciaDe,
  resumenDelDia,
  textoDelDia,
  textoDiferencia,
  totalesDe,
} from './resumen.js'

const conteo = (adultos, adultos_esperados, cambios = {}) => ({
  adultos,
  adultos_esperados,
  corderos: null,
  lotes_previstos: 2,
  ...cambios,
})

describe('diferencia con el censo', () => {
  it('es negativa si faltan y positiva si sobran', () => {
    expect(diferenciaDe(conteo(10, 12))).toBe(-2)
    expect(diferenciaDe(conteo(13, 12))).toBe(1)
  })

  it.each([
    [0, 'Cuadra'],
    [-1, 'Falta 1'],
    [-2, 'Faltan 2'],
    [1, 'Sobra 1'],
    [3, 'Sobran 3'],
  ])('%i → "%s"', (diferencia, texto) => {
    expect(textoDiferencia(diferencia)).toBe(texto)
  })
})

describe('totalesDe', () => {
  it('suma adultos y corderos', () => {
    expect(totalesDe([conteo(12, 12), conteo(8, 8, { corderos: 5 })])).toEqual({
      adultos: 20,
      corderos: 5,
      total: 25,
      corderosContados: true,
    })
  })

  it('distingue cero corderos de corderos sin contar', () => {
    expect(totalesDe([conteo(8, 8)]).corderosContados).toBe(false)
    expect(totalesDe([conteo(8, 8, { corderos: 0 })])).toMatchObject({
      corderos: 0,
      corderosContados: true,
    })
  })

  it('un número a medias (sin adultos) no estropea la suma', () => {
    expect(totalesDe([conteo(null, 8, { corderos: 5 })]).total).toBe(5)
  })

  it('sin conteos, todo a cero', () => {
    expect(totalesDe([])).toMatchObject({ adultos: 0, corderos: 0, total: 0 })
  })
})

describe('resumen del día', () => {
  const texto = (...conteos) => textoDelDia(resumenDelDia(conteos))

  it('cuadra si están todos los lotes y coinciden', () => {
    expect(texto(conteo(12, 12), conteo(8, 8))).toBe('Cuadra')
  })

  it('no compensa lo que falta en un lote con lo que sobra en otro', () => {
    expect(texto(conteo(10, 12), conteo(10, 8))).toBe('Faltan 2 · Sobran 2')
  })

  it('un día incompleto no cuadra aunque lo contado coincida', () => {
    expect(
      texto(
        conteo(12, 12, { lotes_previstos: 3 }),
        // Contado antes de que hubiera un tercer lote
        conteo(8, 8, { lotes_previstos: 2 }),
      ),
    ).toBe('Incompleto: 2 de 3 lotes')
  })

  it('muestra a la vez las diferencias y que está incompleto', () => {
    expect(texto(conteo(11, 12))).toBe('Falta 1 · Incompleto: 1 de 2 lotes')
  })

  it('haber contado un lote de más no lo hace incompleto', () => {
    expect(texto(conteo(1, 1), conteo(1, 1), conteo(0, 0))).toBe('Cuadra')
  })
})
