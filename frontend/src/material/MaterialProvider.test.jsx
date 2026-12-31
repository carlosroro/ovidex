import { act, renderHook } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { listarMateriales, obtenerOpcionesMaterial } from '../api/materiales.js'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import { useMaterial } from './contexto.js'
import MaterialProvider from './MaterialProvider.jsx'

// La API se sustituye por funciones falsas: no se llama al servidor
vi.mock('../api/materiales.js', () => ({
  listarMateriales: vi.fn(),
  obtenerOpcionesMaterial: vi.fn(),
}))

const usarMaterial = () =>
  renderHook(() => useMaterial(), { wrapper: MaterialProvider })

const nombres = (result) => result.current.materiales.map((m) => m.nombre)

/*
 * La lógica de carga de la lista es la de useListaCompleta, que ya prueban a
 * fondo las pruebas de CensoProvider. Aquí, lo propio del material.
 */
describe('MaterialProvider', () => {
  beforeEach(() => {
    listarMateriales.mockReset().mockResolvedValue([])
    obtenerOpcionesMaterial.mockReset().mockResolvedValue(OPCIONES_DE_PRUEBA)
  })

  it('empieza sin pedir nada', () => {
    const { result } = usarMaterial()

    expect(result.current.estado).toBe('inicial')
    expect(result.current.opciones).toEqual({ categorias: [], estados: [] })
    expect(listarMateriales).not.toHaveBeenCalled()
    expect(obtenerOpcionesMaterial).not.toHaveBeenCalled()
  })

  it('carga una vez la lista, con los archivados, y las opciones', async () => {
    listarMateriales.mockResolvedValue([
      materialDePrueba(),
      materialDePrueba({ archivado: true }),
    ])
    const { result } = usarMaterial()

    await act(() => result.current.recargar())

    expect(result.current.estado).toBe('listo')
    expect(result.current.materiales).toHaveLength(2)
    expect(result.current.estadoOpciones).toBe('listo')
    expect(result.current.opciones).toEqual(OPCIONES_DE_PRUEBA)
    expect(listarMateriales).toHaveBeenCalledTimes(1)
    expect(obtenerOpcionesMaterial).toHaveBeenCalledTimes(1)
  })

  it('"recargar" es siempre la misma función', async () => {
    const { result } = usarMaterial()
    const { recargar } = result.current

    await act(() => recargar())
    await act(() => recargar())

    expect(result.current.recargar).toBe(recargar)
  })

  it('si fallan solo las opciones, la lista se ve y se reintentan al recargar', async () => {
    listarMateriales.mockResolvedValue([materialDePrueba()])
    obtenerOpcionesMaterial.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    const { result } = usarMaterial()

    await act(() => result.current.recargar())
    expect(result.current.estado).toBe('listo')
    expect(result.current.estadoOpciones).toBe('error')

    await act(() => result.current.recargar())
    expect(result.current.opciones).toEqual(OPCIONES_DE_PRUEBA)
  })

  it('si falla la primera carga de la lista, el estado es "error"', async () => {
    listarMateriales.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
    const { result } = usarMaterial()

    await act(() => result.current.recargar())

    expect(result.current.estado).toBe('error')
  })

  it('guardarEnMaterial añade, sustituye y recoloca por nombre', async () => {
    listarMateriales.mockResolvedValue([
      materialDePrueba({ id: 'a', nombre: 'A de prueba' }),
      materialDePrueba({ id: 'c', nombre: 'C de prueba' }),
    ])
    const { result } = usarMaterial()
    await act(() => result.current.recargar())

    act(() =>
      result.current.guardarEnMaterial(
        materialDePrueba({ id: 'b', nombre: 'b de prueba' }),
      ),
    )
    expect(nombres(result)).toEqual([
      'A de prueba',
      'b de prueba',
      'C de prueba',
    ])

    act(() =>
      result.current.guardarEnMaterial(
        materialDePrueba({ id: 'a', nombre: 'Z de prueba' }),
      ),
    )
    expect(nombres(result)).toEqual([
      'b de prueba',
      'C de prueba',
      'Z de prueba',
    ])
    expect(listarMateriales).toHaveBeenCalledTimes(1)
  })

  it('useMaterial fuera del provider avisa del error', () => {
    // React escribe el error en la consola; se silencia en esta prueba
    vi.spyOn(console, 'error').mockImplementation(() => {})

    expect(() => renderHook(() => useMaterial())).toThrow(/MaterialProvider/)

    console.error.mockRestore()
  })
})
