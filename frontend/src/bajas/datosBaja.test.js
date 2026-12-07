import { describe, expect, it } from 'vitest'
import {
  bajaDesdeApi,
  bajaParaApi,
  bajaVacia,
  erroresBaja,
} from './datosBaja.js'

describe('bajaVacia', () => {
  it('sin motivo, con la fecha exacta indicada', () => {
    const baja = bajaVacia('2026-12-07')

    expect(baja.motivo).toBe('')
    expect(baja.causa).toBe('')
    expect(baja.detalle).toBe('')
    expect(baja.fecha).toEqual({
      precision: 'exacta',
      fecha: '2026-12-07',
      mes: '12',
      anio: '2026',
    })
  })

  it('sin fecha si no se indica', () => {
    expect(bajaVacia().fecha).toEqual({
      precision: 'exacta',
      fecha: '',
      mes: '',
      anio: '',
    })
  })
})

describe('bajaDesdeApi', () => {
  it('convierte una baja aproximada de la API', () => {
    expect(
      bajaDesdeApi({
        id: 'baja-1',
        motivo: 'muerte',
        fecha: '2019-01-01',
        precision_fecha: 'anio',
        causa: 'vejez',
        detalle: null,
      }),
    ).toEqual({
      motivo: 'muerte',
      fecha: { precision: 'anio', fecha: '', mes: '01', anio: '2019' },
      causa: 'vejez',
      detalle: '',
    })
  })
})

describe('bajaParaApi', () => {
  const muerte = {
    motivo: 'muerte',
    fecha: { precision: 'mes', fecha: '', mes: '05', anio: '2019' },
    causa: 'enfermedad',
    detalle: '  Detalle de prueba  ',
  }

  it('envía la fecha según su precisión y el detalle sin espacios sobrantes', () => {
    expect(bajaParaApi(muerte)).toEqual({
      motivo: 'muerte',
      fecha: '2019-05-01',
      precision_fecha: 'mes',
      causa: 'enfermedad',
      detalle: 'Detalle de prueba',
    })
  })

  it('sin causa si el motivo no es muerte (aunque se eligiera antes)', () => {
    expect(bajaParaApi({ ...muerte, motivo: 'venta' }).causa).toBeNull()
  })

  it('detalle vacío → null', () => {
    expect(bajaParaApi({ ...muerte, detalle: '   ' }).detalle).toBeNull()
  })
})

describe('erroresBaja', () => {
  it('sin errores con los obligatorios', () => {
    expect(
      erroresBaja({ ...bajaVacia('2026-12-07'), motivo: 'venta' }),
    ).toEqual({})
  })

  it('motivo y fecha obligatorios', () => {
    expect(erroresBaja(bajaVacia())).toEqual({
      motivo: 'Elige el motivo de la baja.',
      fecha: 'Indica la fecha de baja.',
    })
  })

  it('causa obligatoria solo en las muertes', () => {
    expect(
      erroresBaja({ ...bajaVacia('2026-12-07'), motivo: 'muerte' }),
    ).toEqual({
      causa: 'Elige la causa de la muerte.',
    })
    expect(
      erroresBaja({ ...bajaVacia('2026-12-07'), motivo: 'sacrificio' }),
    ).toEqual({})
  })

  it('mensajes de la fecha aproximada', () => {
    const conFecha = (fecha) =>
      erroresBaja({ ...bajaVacia(), motivo: 'venta', fecha }).fecha

    expect(
      conFecha({ precision: 'mes', fecha: '', mes: '', anio: '2019' }),
    ).toBe('Indica el mes y el año de la baja.')
    expect(
      conFecha({ precision: 'anio', fecha: '', mes: '', anio: '19' }),
    ).toBe('Indica el año de la baja (4 cifras).')
  })
})
