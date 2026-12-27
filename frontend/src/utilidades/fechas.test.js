import { describe, expect, it, vi } from 'vitest'
import {
  calcularEdad,
  fechaDeHoy,
  fechaIsoConDesfase,
  esFecha,
  formatearFechaConDia,
  sumarDias,
  textoHace,
  formatearHora,
  formatearFecha,
  formatearFechaConPrecision,
  formatearNacimiento,
} from './fechas.js'

// "Hoy" fijo para que las pruebas no dependan del día en que se ejecutan
// (mes 10 = noviembre: en JavaScript los meses empiezan en 0)
const HOY = new Date(2026, 10, 26)

describe('fechaDeHoy', () => {
  it('da el día local como AAAA-MM-DD', () => {
    expect(fechaDeHoy(HOY)).toBe('2026-11-26')
  })

  it('a las 00:30 sigue siendo el día local (no el anterior en UTC)', () => {
    expect(fechaDeHoy(new Date(2026, 0, 1, 0, 30))).toBe('2026-01-01')
  })
})

describe('formatearFechaConPrecision', () => {
  it('es la misma función que formatea el nacimiento', () => {
    expect(formatearNacimiento).toBe(formatearFechaConPrecision)
    expect(formatearFechaConPrecision('2019-05-01', 'mes')).toBe(
      '05/2019 (aprox.)',
    )
  })
})

describe('formatearFecha', () => {
  it('muestra una fecha AAAA-MM-DD como dd/mm/aaaa', () => {
    expect(formatearFecha('2021-03-14')).toBe('14/03/2021')
  })

  it('no se desplaza un día por la zona horaria', () => {
    expect(formatearFecha('2021-01-01')).toBe('01/01/2021')
  })

  it('muestra una fecha con hora con el día local', () => {
    const conHora = new Date(2026, 10, 20, 10, 30).toISOString()
    expect(formatearFecha(conHora)).toBe('20/11/2026')
  })

  it('un valor vacío o no válido da un texto vacío', () => {
    expect(formatearFecha(null)).toBe('')
    expect(formatearFecha('no es una fecha')).toBe('')
  })
})

describe('formatearNacimiento', () => {
  it.each([
    ['2021-03-14', 'exacta', '14/03/2021'],
    ['2021-03-01', 'mes', '03/2021 (aprox.)'],
    ['2021-01-01', 'anio', '2021 (aprox.)'],
    [null, 'desconocida', 'Desconocida'],
    [null, 'exacta', 'Desconocida'],
  ])('%s con precisión %s → "%s"', (fecha, precision, esperado) => {
    expect(formatearNacimiento(fecha, precision)).toBe(esperado)
  })
})

describe('calcularEdad', () => {
  it('en años desde que cumple 1 año', () => {
    expect(calcularEdad('2021-03-14', 'exacta', HOY)).toBe('5 años')
    expect(calcularEdad('2025-11-26', 'exacta', HOY)).toBe('1 año')
  })

  it('no cuenta el año hasta el día del cumpleaños', () => {
    expect(calcularEdad('2021-11-27', 'exacta', HOY)).toBe('4 años')
    expect(calcularEdad('2021-11-26', 'exacta', HOY)).toBe('5 años')
  })

  it('en meses por debajo del año', () => {
    expect(calcularEdad('2026-03-10', 'exacta', HOY)).toBe('8 meses')
    expect(calcularEdad('2026-10-20', 'exacta', HOY)).toBe('1 mes')
    expect(calcularEdad('2026-11-10', 'exacta', HOY)).toBe('Menos de 1 mes')
  })

  it('con precisión de mes o de año lleva "≈"', () => {
    expect(calcularEdad('2021-03-01', 'mes', HOY)).toBe('≈ 5 años')
    expect(calcularEdad('2021-01-01', 'anio', HOY)).toBe('≈ 5 años')
    expect(calcularEdad('2026-03-01', 'mes', HOY)).toBe('≈ 8 meses')
    expect(calcularEdad('2026-11-01', 'mes', HOY)).toBe('≈ menos de 1 mes')
  })

  it('sin fecha conocida no hay edad', () => {
    expect(calcularEdad(null, 'desconocida', HOY)).toBeNull()
    expect(calcularEdad('2021-03-14', 'desconocida', HOY)).toBeNull()
  })

  it('una fecha futura no da una edad negativa', () => {
    expect(calcularEdad('2026-12-01', 'exacta', HOY)).toBe('Menos de 1 mes')
  })
})

describe('fechaIsoConDesfase', () => {
  it('escribe la hora local con el desfase y representa el mismo instante', () => {
    const fecha = new Date(2026, 10, 28, 0, 30, 5)

    const texto = fechaIsoConDesfase(fecha)

    // La parte de la hora es la del móvil, no la de UTC
    expect(texto.slice(0, 19)).toBe('2026-11-28T00:30:05')
    expect(texto).toMatch(/[+-]\d{2}:\d{2}$/)
    // Leído de nuevo, es exactamente el mismo instante
    expect(new Date(texto).getTime()).toBe(fecha.getTime())
  })

  it.each([
    [-60, '+01:00'],
    [-120, '+02:00'],
    [0, '+00:00'],
    [300, '-05:00'],
    [-330, '+05:30'],
  ])('desfase de %i minutos → %s', (minutosHastaUtc, esperado) => {
    const fecha = new Date(2026, 10, 28, 12, 0, 0)
    vi.spyOn(fecha, 'getTimezoneOffset').mockReturnValue(minutosHastaUtc)

    expect(fechaIsoConDesfase(fecha).slice(19)).toBe(esperado)
  })
})

describe('formatearFechaConDia', () => {
  it('añade el día de la semana', () => {
    expect(formatearFechaConDia('2026-01-10')).toBe('Sábado, 10/01/2026')
    expect(formatearFechaConDia('')).toBe('')
  })
})

describe('formatearHora', () => {
  it('muestra la hora del móvil', () => {
    const texto = new Date(2026, 0, 10, 9, 5).toISOString()

    expect(formatearHora(texto)).toBe('09:05')
    expect(formatearHora(null)).not.toBe('NaN:NaN')
  })
})

describe('días del calendario', () => {
  it('esFecha solo acepta días que existen', () => {
    expect(esFecha('2028-02-29')).toBe(true)
    expect(esFecha('2026-02-29')).toBe(false)
    expect(esFecha('hola')).toBe(false)
    expect(esFecha(null)).toBe(false)
  })

  it('sumarDias cambia de mes y de año, también con el cambio de hora', () => {
    expect(sumarDias('2025-12-31', 1)).toBe('2026-01-01')
    expect(sumarDias('2026-03-01', -1)).toBe('2026-02-28')
    expect(sumarDias('2026-03-28', 2)).toBe('2026-03-30')
    expect(sumarDias('2026-10-24', 2)).toBe('2026-10-26')
  })

  it('textoHace', () => {
    expect(textoHace('2026-01-10', '2026-01-10')).toBe('Hoy')
    expect(textoHace('2026-01-09', '2026-01-10')).toBe('Ayer')
    expect(textoHace('2025-12-31', '2026-01-10')).toBe('Hace 10 días')
  })
})
