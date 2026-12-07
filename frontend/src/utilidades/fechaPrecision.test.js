import { describe, expect, it } from 'vitest'
import {
  errorFechaPrecision,
  fechaPrecisionDesdeApi,
  fechaPrecisionParaApi,
  fechaPrecisionVacia,
} from './fechaPrecision.js'

const MENSAJES = {
  exacta: 'Falta la fecha',
  mes: 'Falta el mes',
  anio: 'Falta el año',
}

describe('fechaPrecisionVacia', () => {
  it('sin fecha, con la precisión indicada (exacta por defecto)', () => {
    expect(fechaPrecisionVacia()).toEqual({
      precision: 'exacta',
      fecha: '',
      mes: '',
      anio: '',
    })
    expect(fechaPrecisionVacia('anio').precision).toBe('anio')
  })
})

describe('fechaPrecisionDesdeApi', () => {
  it.each([
    [
      '2021-03-14',
      'exacta',
      { precision: 'exacta', fecha: '2021-03-14', mes: '03', anio: '2021' },
    ],
    [
      '2019-05-01',
      'mes',
      { precision: 'mes', fecha: '', mes: '05', anio: '2019' },
    ],
    [
      '2019-01-01',
      'anio',
      { precision: 'anio', fecha: '', mes: '01', anio: '2019' },
    ],
    [
      null,
      'desconocida',
      { precision: 'desconocida', fecha: '', mes: '', anio: '' },
    ],
  ])('%s (%s)', (fecha, precision, esperado) => {
    expect(fechaPrecisionDesdeApi(fecha, precision)).toEqual(esperado)
  })
})

describe('fechaPrecisionParaApi', () => {
  // Las tres partes rellenas: solo se envía la que toca según la precisión
  const partes = { fecha: '2021-03-14', mes: '05', anio: '2019' }

  it.each([
    ['exacta', '2021-03-14'],
    ['mes', '2019-05-01'],
    ['anio', '2019-01-01'],
    ['desconocida', null],
  ])('%s → %s', (precision, esperado) => {
    expect(fechaPrecisionParaApi({ ...partes, precision })).toBe(esperado)
  })

  it('sin datos, null', () => {
    expect(fechaPrecisionParaApi(fechaPrecisionVacia('mes'))).toBeNull()
    expect(fechaPrecisionParaApi(fechaPrecisionVacia('exacta'))).toBeNull()
  })
})

describe('errorFechaPrecision', () => {
  it('sin error si la fecha está completa', () => {
    expect(
      errorFechaPrecision(
        { precision: 'exacta', fecha: '2021-03-14', mes: '', anio: '' },
        MENSAJES,
      ),
    ).toBeNull()
    expect(
      errorFechaPrecision(
        { precision: 'mes', fecha: '', mes: '05', anio: '2019' },
        MENSAJES,
      ),
    ).toBeNull()
    expect(
      errorFechaPrecision(
        { precision: 'anio', fecha: '', mes: '', anio: '2019' },
        MENSAJES,
      ),
    ).toBeNull()
    expect(
      errorFechaPrecision(fechaPrecisionVacia('desconocida'), MENSAJES),
    ).toBeNull()
  })

  it('usa el mensaje de cada precisión', () => {
    expect(errorFechaPrecision(fechaPrecisionVacia('exacta'), MENSAJES)).toBe(
      'Falta la fecha',
    )
    expect(
      errorFechaPrecision(
        { precision: 'mes', fecha: '', mes: '', anio: '2019' },
        MENSAJES,
      ),
    ).toBe('Falta el mes')
    expect(
      errorFechaPrecision(
        { precision: 'anio', fecha: '', mes: '', anio: '201' },
        MENSAJES,
      ),
    ).toBe('Falta el año')
  })
})
