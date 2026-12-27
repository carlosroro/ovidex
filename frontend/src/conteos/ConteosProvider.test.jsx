import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { guardarConteos, obtenerConteosDelDia } from '../api/conteos.js'
import ConteosProvider from './ConteosProvider.jsx'
import { useConteos } from './contexto.js'

// La API se sustituye por funciones falsas: no se llama al servidor
vi.mock('../api/conteos.js', () => ({
  guardarConteos: vi.fn(),
  obtenerConteosDelDia: vi.fn(),
}))

const CENSO = { esperados: () => 12, lotesPrevistos: 2 }

// Lo que devuelve la API por un conteo enviado
const guardado = (envio, cambios = {}) => ({
  id: envio.id,
  lote: { id: envio.lote_id, nombre: `Lote ${envio.lote_id}` },
  fecha: envio.fecha,
  contado_el: envio.contado_el,
  ordenado_el: envio.contado_el,
  adultos: envio.adultos,
  corderos: envio.corderos,
  adultos_esperados: envio.adultos_esperados,
  lotes_previstos: envio.lotes_previstos,
  creado_por: { id: 'yo', nombre: 'Prueba Uno' },
  ...cambios,
})

// Un conteo de otra persona, de las 19:00
const deOtra = (loteId, cambios = {}) =>
  guardado({
    id: `otra-${loteId}`,
    lote_id: loteId,
    fecha: '2026-01-10',
    contado_el: new Date(2026, 0, 10, 19, 0).toISOString(),
    adultos: 7,
    corderos: null,
    adultos_esperados: 7,
    lotes_previstos: 2,
    ...cambios,
  })

const ponerHora = (...partes) => vi.setSystemTime(new Date(...partes))

async function volverALaApp() {
  await act(async () => {
    document.dispatchEvent(new Event('visibilitychange'))
  })
}

// Usa useConteos() dentro del provider, con los conteos de hoy ya cargados
async function usarConteos(deHoy = []) {
  obtenerConteosDelDia.mockResolvedValue(deHoy)
  const { result } = renderHook(() => useConteos(), {
    wrapper: ConteosProvider,
  })
  await act(() => result.current.recargar())

  return {
    actual: () => result.current,
    cambiar: (loteId, cambios) =>
      act(() => result.current.cambiar(loteId, cambios)),
    guardar: () => act(() => result.current.guardar(CENSO)),
  }
}

// Los conteos de la petición de guardar número n (1, 2…)
const enviados = (n = 1) => guardarConteos.mock.calls[n - 1][0]

describe('ConteosProvider', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    ponerHora(2026, 0, 10, 20, 0)
    obtenerConteosDelDia.mockReset()
    guardarConteos
      .mockReset()
      .mockImplementation(async (envios) => envios.map((e) => guardado(e)))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('no pide nada hasta que se entra en el conteo, ni al volver a la app', async () => {
    const { result } = renderHook(() => useConteos(), {
      wrapper: ConteosProvider,
    })
    await volverALaApp()

    expect(result.current.estado).toBe('inicial')
    expect(obtenerConteosDelDia).not.toHaveBeenCalled()
  })

  it('carga los de hoy y elige el que vale en cada lote', async () => {
    const { actual } = await usarConteos([
      deOtra('a'),
      deOtra('a', {
        id: 'corregido',
        contado_el: new Date(2026, 0, 10, 19, 30).toISOString(),
        adultos: 8,
      }),
    ])

    expect(obtenerConteosDelDia).toHaveBeenCalledWith('2026-01-10')
    expect(actual().vigentes.get('a').adultos).toBe(8)
  })

  it('guarda solo los lotes cambiados y los quita del borrador', async () => {
    const { actual, cambiar, guardar } = await usarConteos([deOtra('b')])
    cambiar('a', { adultos: 10 })

    const resultado = await guardar()

    expect(enviados()).toHaveLength(1)
    expect(enviados()[0]).toMatchObject({
      lote_id: 'a',
      adultos: 10,
      adultos_esperados: 12,
      lotes_previstos: 2,
    })
    expect(resultado).toMatchObject([{ loteId: 'a', valeOtro: false }])
    expect(actual().borrador).toEqual({})
    expect(actual().vigentes.get('a').adultos).toBe(10)
    expect(actual().guardando).toBe(false)

    // Guardar por partes: el segundo guardado solo lleva el segundo lote
    cambiar('c', { adultos: 3 })
    await guardar()
    expect(enviados(2).map((e) => e.lote_id)).toEqual(['c'])
  })

  it('sin nada que guardar no llama a la API', async () => {
    const { guardar } = await usarConteos()

    expect(await guardar()).toEqual([])
    expect(guardarConteos).not.toHaveBeenCalled()
  })

  it('sin adultos indica el error en su lote y no llama a la API', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    cambiar('b', { corderos: 5 })

    expect(await guardar()).toBeNull()
    expect(guardarConteos).not.toHaveBeenCalled()
    expect(actual().errores).toEqual({ b: 'Escribe el número de adultos' })

    // Al escribirlo, el error desaparece
    cambiar('b', { adultos: 6 })
    expect(actual().errores).toEqual({})
  })

  it('si falla la conexión conserva el borrador y reintenta con lo mismo', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    cambiar('b', { adultos: 4 })
    guardarConteos.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))

    await expect(guardar()).rejects.toThrow('No se puede conectar')
    expect(Object.keys(actual().borrador)).toEqual(['a', 'b'])
    expect(actual().guardando).toBe(false)

    // Se cambia uno: ese lleva otro UUID; el otro va exactamente igual
    ponerHora(2026, 0, 10, 20, 5)
    cambiar('b', { adultos: 5 })
    await guardar()

    const de = (n, lote) => enviados(n).find((e) => e.lote_id === lote)
    expect(de(2, 'a')).toEqual(de(1, 'a'))
    expect(de(2, 'b').id).not.toBe(de(1, 'b').id)
    expect(de(2, 'b').adultos).toBe(5)
    expect(actual().borrador).toEqual({})
  })

  it('un error 500 también conserva lo escrito', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    guardarConteos.mockRejectedValueOnce(
      new ErrorApi({ tipo: 'http', estado: 500 }),
    )

    await expect(guardar()).rejects.toThrow()
    expect(actual().borrador.a.adultos).toBe(10)
  })

  it('un 422 pone cada mensaje en su lote y conserva lo escrito', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    cambiar('b', { adultos: 4 })
    guardarConteos.mockRejectedValueOnce(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: { errors: { 'conteos.1.adultos': ['Mensaje de prueba'] } },
      }),
    )

    expect(await guardar()).toBeNull()
    expect(actual().errores).toEqual({ b: 'Mensaje de prueba' })
    expect(Object.keys(actual().borrador)).toEqual(['a', 'b'])
  })

  it('un 422 que no es de ningún lote se lanza, no se calla', async () => {
    const { cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    guardarConteos.mockRejectedValueOnce(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: { message: 'General', errors: { conteos: ['General'] } },
      }),
    )

    await expect(guardar()).rejects.toThrow('General')
  })

  it('dos toques seguidos en guardar envían una sola petición', async () => {
    const { actual, cambiar } = await usarConteos()
    cambiar('a', { adultos: 10 })

    await act(() =>
      Promise.all([actual().guardar(CENSO), actual().guardar(CENSO)]),
    )

    expect(guardarConteos).toHaveBeenCalledTimes(1)
  })

  it('lo que se cambia mientras se guarda sigue pendiente', async () => {
    const { actual, cambiar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    let responder
    guardarConteos.mockReturnValueOnce(new Promise((r) => (responder = r)))

    let guardado1
    act(() => {
      guardado1 = actual().guardar(CENSO)
    })
    expect(actual().guardando).toBe(true)
    cambiar('a', { adultos: 11 })
    await act(async () => {
      responder(enviados().map((e) => guardado(e)))
      await guardado1
    })

    expect(actual().vigentes.get('a').adultos).toBe(10)
    expect(actual().borrador.a.adultos).toBe(11)
  })

  it('avisa si vale el conteo de otra persona', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    const suyo = deOtra('a', {
      contado_el: new Date(2026, 0, 10, 20, 10).toISOString(),
    })
    guardarConteos.mockResolvedValueOnce([suyo])

    expect(await guardar()).toMatchObject([
      { loteId: 'a', valeOtro: true, vigente: { adultos: 7 } },
    ])
    expect(actual().vigentes.get('a')).toEqual(suyo)
  })

  it('al volver a la app trae lo de la otra persona sin borrar lo escrito', async () => {
    const { actual, cambiar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    obtenerConteosDelDia.mockResolvedValue([deOtra('a'), deOtra('b')])

    await volverALaApp()

    expect(actual().vigentes.get('b').adultos).toBe(7)
    expect(actual().vigentes.get('a').adultos).toBe(7)
    expect(actual().borrador.a.adultos).toBe(10)
  })

  it('lo contado a las 23:55 y guardado a las 00:05 queda en su día', async () => {
    ponerHora(2026, 0, 10, 23, 55)
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })

    ponerHora(2026, 0, 11, 0, 5)
    await guardar()

    expect(enviados()[0].fecha).toBe('2026-01-10')
    // La pantalla ya es del día nuevo, con el lote sin contar
    expect(actual().dia).toBe('2026-01-11')
    expect(obtenerConteosDelDia).toHaveBeenLastCalledWith('2026-01-11')
    expect(actual().vigentes.has('a')).toBe(false)
  })

  it('descartar olvida lo escrito en un lote', async () => {
    const { actual, cambiar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    cambiar('b', { adultos: 4 })

    act(() => actual().descartar('a'))

    expect(Object.keys(actual().borrador)).toEqual(['b'])
  })

  it('descartar algo que se intentó enviar pregunta al servidor si llegó', async () => {
    const { actual, cambiar, guardar } = await usarConteos()
    cambiar('a', { adultos: 10 })
    guardarConteos.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    await expect(guardar()).rejects.toThrow()
    obtenerConteosDelDia.mockResolvedValue([guardado(enviados()[0])])

    await act(async () => actual().descartar('a'))

    expect(actual().borrador).toEqual({})
    expect(actual().vigentes.get('a').adultos).toBe(10)
  })

  it('useConteos fuera del provider avisa del error', () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})

    expect(() => renderHook(() => useConteos())).toThrow(/ConteosProvider/)

    console.error.mockRestore()
  })
})
