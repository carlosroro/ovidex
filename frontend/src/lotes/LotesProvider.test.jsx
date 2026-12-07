import { act, renderHook } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { listarLotes } from '../api/lotes.js'
import LotesProvider from './LotesProvider.jsx'
import { useLotes } from './contexto.js'

// La API se sustituye por una función falsa: no se llama al servidor
vi.mock('../api/lotes.js', () => ({ listarLotes: vi.fn() }))

const lote = (nombre, cambios = {}) => ({
  id: `id-${nombre}`,
  nombre,
  estado: 'activo',
  ...cambios,
})

// Usa useLotes() dentro de un LotesProvider y devuelve su valor actual
function usarLotes() {
  return renderHook(() => useLotes(), { wrapper: LotesProvider })
}

const nombres = (lotes) => lotes.map((l) => l.nombre)

/*
 * La lógica de carga (primera carga, segundo plano, respuestas antiguas…)
 * es la de useListaCompleta, que ya prueban a fondo las pruebas de
 * CensoProvider. Aquí se comprueba lo propio de los lotes.
 */
describe('LotesProvider', () => {
  beforeEach(() => {
    listarLotes.mockReset()
  })

  it('empieza sin pedir nada', () => {
    const { result } = usarLotes()

    expect(result.current.estado).toBe('inicial')
    expect(result.current.lotes).toEqual([])
    expect(listarLotes).not.toHaveBeenCalled()
  })

  it('carga los lotes activos y archivados', async () => {
    listarLotes.mockResolvedValue([
      lote('Lote de prueba A'),
      lote('Lote de prueba B', { estado: 'archivado' }),
    ])
    const { result } = usarLotes()

    await act(() => result.current.recargar())

    expect(result.current.estado).toBe('listo')
    expect(result.current.lotes).toHaveLength(2)
  })

  it('si la primera carga falla, el estado es "error"', async () => {
    listarLotes.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
    const { result } = usarLotes()

    await act(() => result.current.recargar())

    expect(result.current.estado).toBe('error')
  })

  it('guardarEnLotes añade un lote nuevo en su sitio por nombre', async () => {
    listarLotes.mockResolvedValue([lote('Lote A'), lote('Lote C')])
    const { result } = usarLotes()
    await act(() => result.current.recargar())

    act(() => result.current.guardarEnLotes(lote('Lote B')))

    expect(nombres(result.current.lotes)).toEqual([
      'Lote A',
      'Lote B',
      'Lote C',
    ])
    expect(listarLotes).toHaveBeenCalledTimes(1)
  })

  it('guardarEnLotes sustituye un lote (por ejemplo, al archivarlo)', async () => {
    listarLotes.mockResolvedValue([lote('Lote A')])
    const { result } = usarLotes()
    await act(() => result.current.recargar())

    act(() =>
      result.current.guardarEnLotes(lote('Lote A', { estado: 'archivado' })),
    )

    expect(result.current.lotes).toHaveLength(1)
    expect(result.current.lotes[0].estado).toBe('archivado')
  })

  it('al renombrar un lote, se recoloca por su nombre nuevo', async () => {
    listarLotes.mockResolvedValue([lote('Lote A'), lote('Lote B')])
    const { result } = usarLotes()
    await act(() => result.current.recargar())

    act(() =>
      result.current.guardarEnLotes({ ...lote('Lote A'), nombre: 'Lote Z' }),
    )

    expect(nombres(result.current.lotes)).toEqual(['Lote B', 'Lote Z'])
  })

  it('ordena sin distinguir mayúsculas ni tildes, y los números en orden natural', async () => {
    listarLotes.mockResolvedValue([])
    const { result } = usarLotes()
    await act(() => result.current.recargar())

    act(() =>
      result.current.guardarEnLotes([
        lote('Lote 10'),
        lote('ámbar'),
        lote('Lote 2'),
        lote('Base'),
      ]),
    )

    expect(nombres(result.current.lotes)).toEqual([
      'ámbar',
      'Base',
      'Lote 2',
      'Lote 10',
    ])
  })

  it('useLotes fuera del provider avisa del error', () => {
    // React escribe el error en la consola; se silencia en esta prueba
    vi.spyOn(console, 'error').mockImplementation(() => {})

    expect(() => renderHook(() => useLotes())).toThrow(/LotesProvider/)

    console.error.mockRestore()
  })
})
