import { describe, expect, it } from 'vitest'
import { fechaIsoConDesfase } from '../utilidades/fechas.js'
import { cambiarEntrada, conteoParaEnviar, esperadosDe } from './borrador.js'

// Horas en la zona horaria del equipo donde se ejecutan las pruebas
const a = (hora, minuto, segundo = 0, dia = 10) =>
  new Date(2026, 0, dia, hora, minuto, segundo)

const guardado = (cambios = {}) => ({
  id: 'guardado',
  fecha: '2026-01-10',
  contado_el: fechaIsoConDesfase(a(19, 0)),
  ordenado_el: fechaIsoConDesfase(a(19, 0)),
  adultos: 8,
  corderos: null,
  adultos_esperados: 8,
  ...cambios,
})

const CENSO = { esperadosCenso: 12, lotesPrevistos: 3 }
const enviar = (entrada, censo = CENSO) =>
  conteoParaEnviar('lote-a', entrada, censo)
// La entrada después de un guardado que falló sin respuesta
const trasFallo = (entrada) => ({ ...entrada, envio: enviar(entrada) })

describe('cambiarEntrada', () => {
  it('al escribir un número crea un conteo con su UUID y su hora', () => {
    const entrada = cambiarEntrada(null, { adultos: 10 }, null, a(20, 0))

    expect(entrada).toMatchObject({
      adultos: 10,
      corderos: null,
      fecha: '2026-01-10',
      contadoEl: fechaIsoConDesfase(a(20, 0)),
      corrige: null,
    })
    expect(entrada.id).toMatch(/^[0-9a-f-]{36}$/)
  })

  it('cada cambio es otro conteo y conserva el otro número', () => {
    const uno = cambiarEntrada(null, { adultos: 10 }, null, a(20, 0))
    const dos = cambiarEntrada(uno, { corderos: 0 }, null, a(20, 1))

    expect(dos).toMatchObject({ adultos: 10, corderos: 0 })
    expect(dos.id).not.toBe(uno.id)
    expect(dos.contadoEl).toBe(fechaIsoConDesfase(a(20, 1)))
  })

  it('escribir el mismo número no cambia nada', () => {
    const entrada = cambiarEntrada(null, { adultos: 10 }, null, a(20, 0))

    expect(cambiarEntrada(entrada, { adultos: 10 }, null, a(20, 5))).toBe(
      entrada,
    )
  })

  it('a las 00:30 pertenece al día del móvil, no al de UTC', () => {
    const entrada = cambiarEntrada(null, { adultos: 10 }, null, a(0, 30, 0, 11))

    expect(entrada.fecha).toBe('2026-01-11')
    expect(entrada.contadoEl).toMatch(/^2026-01-11T00:30:00[+-]\d\d:\d\d$/)
  })

  it('al vaciarlo todo no queda nada que guardar', () => {
    const entrada = cambiarEntrada(null, { adultos: 10 }, null, a(20, 0))

    expect(cambiarEntrada(entrada, { adultos: null }, null)).toBeNull()
  })

  it('un lote ya guardado parte de sus números', () => {
    const vigente = guardado({ corderos: 5 })
    const entrada = cambiarEntrada(null, { corderos: 6 }, vigente, a(20, 0))

    expect(entrada).toMatchObject({ adultos: 8, corderos: 6, corrige: vigente })
  })

  it('volver a lo guardado deshace la corrección', () => {
    const entrada = cambiarEntrada(null, { adultos: 9 }, guardado(), a(20, 0))

    expect(
      cambiarEntrada(entrada, { adultos: 8 }, guardado(), a(20, 1)),
    ).toBeNull()
  })

  it('vaciar los adultos de un lote guardado no lo da por deshecho', () => {
    expect(
      cambiarEntrada(null, { adultos: null }, guardado(), a(20, 0)),
    ).toMatchObject({ adultos: null })
  })

  it('una corrección es posterior a lo que corrige aunque el reloj vaya atrasado', () => {
    const entrada = cambiarEntrada(null, { adultos: 9 }, guardado(), a(18, 0))

    expect(entrada.contadoEl).toBe(fechaIsoConDesfase(a(19, 0, 1)))
  })

  it('también dentro del mismo segundo', () => {
    const ahora = new Date(a(19, 0).getTime() + 900)

    expect(
      cambiarEntrada(null, { adultos: 9 }, guardado(), ahora).contadoEl,
    ).toBe(fechaIsoConDesfase(a(19, 0, 1)))
  })

  it('corregir pasada la medianoche se queda en el día corregido', () => {
    const entrada = cambiarEntrada(
      null,
      { adultos: 9 },
      guardado(),
      a(0, 5, 0, 11),
    )

    expect(entrada.fecha).toBe('2026-01-10')
    expect(entrada.contadoEl).toMatch(/^2026-01-11T00:05/)
  })
})

describe('conteoParaEnviar', () => {
  it('lleva los nombres de campo de la API y lo esperado por el censo', () => {
    const entrada = cambiarEntrada(null, { adultos: 10 }, null, a(20, 0))

    expect(enviar(entrada)).toEqual({
      id: entrada.id,
      lote_id: 'lote-a',
      fecha: '2026-01-10',
      contado_el: entrada.contadoEl,
      adultos: 10,
      corderos: null,
      adultos_esperados: 12,
      lotes_previstos: 3,
    })
  })

  it('al corregir los adultos se compara con el censo actual', () => {
    const entrada = cambiarEntrada(null, { adultos: 9 }, guardado(), a(20, 0))

    expect(esperadosDe(entrada, 5)).toBe(5)
  })

  it('al corregir solo los corderos se mantiene lo esperado entonces', () => {
    const entrada = cambiarEntrada(null, { corderos: 4 }, guardado(), a(20, 0))

    expect(enviar(entrada, { ...CENSO, esperadosCenso: 5 })).toMatchObject({
      adultos: 8,
      adultos_esperados: 8,
    })
  })
})

describe('después de un guardado sin respuesta', () => {
  const fallida = () =>
    trasFallo(cambiarEntrada(null, { adultos: 10 }, null, a(20, 0)))

  it('el reintento envía exactamente lo mismo, aunque cambie el censo', () => {
    const entrada = fallida()

    expect(enviar(entrada, { esperadosCenso: 1, lotesPrevistos: 9 })).toBe(
      entrada.envio,
    )
    expect(esperadosDe(entrada, 1)).toBe(12)
  })

  it('si se cambia el número es otro conteo, posterior al enviado', () => {
    const entrada = fallida()
    // En el mismo segundo que el intento anterior
    const cambiada = cambiarEntrada(entrada, { adultos: 11 }, null, a(20, 0))

    expect(cambiada.id).not.toBe(entrada.id)
    expect(enviar(cambiada)).toMatchObject({ id: cambiada.id, adultos: 11 })
    expect(cambiada.contadoEl).toBe(fechaIsoConDesfase(a(20, 0, 1)))
  })

  it('volver al número guardado no se descarta: el otro pudo llegar', () => {
    const correccion = trasFallo(
      cambiarEntrada(null, { adultos: 9 }, guardado(), a(20, 0)),
    )

    const vuelta = cambiarEntrada(
      correccion,
      { adultos: 8 },
      guardado(),
      a(20, 1),
    )

    expect(enviar(vuelta)).toMatchObject({ id: vuelta.id, adultos: 8 })
  })
})
