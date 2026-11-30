import { act, renderHook, waitFor } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { obtenerAnimal } from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import { subirFoto } from '../api/fotos.js'
import { CensoContext } from '../censo/contexto.js'
import { fotoDePrueba } from '../pruebas/fotos.js'
import { ErrorFormatoImagen, prepararFoto } from '../utilidades/imagen.js'
import { useSubidasFotos } from './useSubidasFotos.js'

vi.mock('../api/fotos.js', () => ({ subirFoto: vi.fn() }))
vi.mock('../api/animales.js', () => ({ obtenerAnimal: vi.fn() }))
// Se simula solo prepararFoto; ErrorFormatoImagen es el de verdad
vi.mock('../utilidades/imagen.js', async (original) => ({
  ...(await original()),
  prepararFoto: vi.fn(),
}))

// Promesa que la prueba resuelve o rechaza cuando quiere
function diferida() {
  let resolver
  let rechazar
  const promesa = new Promise((si, no) => {
    resolver = si
    rechazar = no
  })
  return { promesa, resolver, rechazar }
}

const imagen = (nombre) => new File(['x'], nombre, { type: 'image/jpeg' })

// Ficha recargada del servidor (con sus fotos)
const ANIMAL = {
  id: 'animal-1',
  codigo_oficial: 'ES000000000001',
  tiene_foto_cara: true,
  tiene_foto_costado: false,
  fotos: [fotoDePrueba({ tipo: 'cara' })],
}

describe('useSubidasFotos', () => {
  let guardarEnCenso
  let alActualizar

  function usar() {
    const envoltorio = ({ children }) => (
      <CensoContext value={{ guardarEnCenso }}>{children}</CensoContext>
    )
    return renderHook(() => useSubidasFotos('animal-1', alActualizar), {
      wrapper: envoltorio,
    })
  }

  beforeEach(() => {
    guardarEnCenso = vi.fn()
    alActualizar = vi.fn()
    // jsdom no tiene URL.createObjectURL: se simula
    let numero = 0
    vi.spyOn(URL, 'createObjectURL').mockImplementation(
      () => `blob:vista-${++numero}`,
    )
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
    prepararFoto.mockImplementation(async () => ({
      foto: new Blob(['foto']),
      miniatura: new Blob(['mini']),
      tomadaEl: '2026-11-28T10:00:00+01:00',
    }))
    obtenerAnimal.mockResolvedValue(ANIMAL)
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.clearAllMocks()
  })

  it('sube las fotos de una en una, en orden, con su progreso', async () => {
    const envios = [diferida(), diferida(), diferida()]
    subirFoto
      .mockReturnValueOnce(envios[0].promesa)
      .mockReturnValueOnce(envios[1].promesa)
      .mockReturnValueOnce(envios[2].promesa)
    const { result } = usar()

    act(() =>
      result.current.anadir(
        [imagen('a.jpg'), imagen('b.jpg'), imagen('c.jpg')],
        'galeria',
      ),
    )

    await waitFor(() => expect(subirFoto).toHaveBeenCalledTimes(1))
    expect(result.current.subidas.map((s) => s.estado)).toEqual([
      'subiendo',
      'pendiente',
      'pendiente',
    ])
    expect(result.current.subidas.map((s) => s.vistaPrevia)).toEqual([
      'blob:vista-1',
      'blob:vista-2',
      'blob:vista-3',
    ])
    expect(result.current.progreso).toEqual({ actual: 1, total: 3 })

    // La primera se envía con su propio UUID, su tipo y su fecha
    const [animalId, datos] = subirFoto.mock.calls[0]
    expect(animalId).toBe('animal-1')
    expect(datos.id).toBe(result.current.subidas[0].id)
    expect(datos.tipo).toBe('galeria')
    expect(datos.tomadaEl).toBe('2026-11-28T10:00:00+01:00')

    await act(async () => envios[0].resolver({}))
    await waitFor(() => expect(subirFoto).toHaveBeenCalledTimes(2))
    expect(result.current.subidas).toHaveLength(2)
    expect(result.current.progreso).toEqual({ actual: 2, total: 3 })

    await act(async () => envios[1].resolver({}))
    await waitFor(() => expect(subirFoto).toHaveBeenCalledTimes(3))
    await act(async () => envios[2].resolver({}))

    await waitFor(() => expect(result.current.subidas).toEqual([]))
    expect(result.current.progreso).toBeNull()
  })

  it('tras cada subida recarga la ficha y actualiza el censo sin la lista de fotos', async () => {
    subirFoto.mockResolvedValue({})
    const { result } = usar()

    act(() => result.current.anadir([imagen('a.jpg')], 'cara'))

    await waitFor(() => expect(alActualizar).toHaveBeenCalledWith(ANIMAL))
    expect(obtenerAnimal).toHaveBeenCalledWith('animal-1')
    const enCenso = guardarEnCenso.mock.calls[0][0]
    expect(enCenso).toMatchObject({ id: 'animal-1', tiene_foto_cara: true })
    expect(enCenso).not.toHaveProperty('fotos')
    // La vista previa se libera al terminar
    await waitFor(() => expect(result.current.subidas).toEqual([]))
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:vista-1')
  })

  it('si falla la conexión, la foto queda con error, las demás siguen y se puede reintentar con el mismo UUID', async () => {
    subirFoto
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValue({})
    const { result } = usar()

    act(() =>
      result.current.anadir([imagen('a.jpg'), imagen('b.jpg')], 'galeria'),
    )

    await waitFor(() => expect(subirFoto).toHaveBeenCalledTimes(2))
    await waitFor(() => expect(result.current.subidas).toHaveLength(1))
    const fallida = result.current.subidas[0]
    expect(fallida.estado).toBe('error')
    expect(fallida.mensaje).toBe('No se puede conectar con el servidor')
    expect(result.current.progreso).toBeNull()

    act(() => result.current.reintentar(fallida.id))

    await waitFor(() => expect(result.current.subidas).toEqual([]))
    expect(subirFoto).toHaveBeenCalledTimes(3)
    expect(subirFoto.mock.calls[2][1].id).toBe(fallida.id)
  })

  it('si al reintentar el servidor ya la tenía (mismo UUID), se da por subida', async () => {
    subirFoto.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          errors: { id: ['Ya existe una foto con ese identificador.'] },
        },
      }),
    )
    const { result } = usar()

    act(() => result.current.anadir([imagen('a.jpg')], 'galeria'))

    await waitFor(() => expect(result.current.subidas).toEqual([]))
    expect(alActualizar).toHaveBeenCalledWith(ANIMAL)
  })

  it('una foto rechazada por el servidor muestra el motivo', async () => {
    subirFoto.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'Datos no válidos',
          errors: { foto: ['La foto no puede ocupar más de 3 MB.'] },
        },
      }),
    )
    const { result } = usar()

    act(() => result.current.anadir([imagen('a.jpg')], 'galeria'))

    await waitFor(() =>
      expect(result.current.subidas[0].mensaje).toBe(
        'La foto no puede ocupar más de 3 MB.',
      ),
    )
  })

  it('un archivo que no se puede leer como imagen no llega a enviarse', async () => {
    prepararFoto.mockRejectedValue(new ErrorFormatoImagen())
    const { result } = usar()

    act(() => result.current.anadir([imagen('raro.xyz')], 'galeria'))

    await waitFor(() =>
      expect(result.current.subidas[0].mensaje).toBe(
        'Este formato de imagen no se puede usar',
      ),
    )
    expect(subirFoto).not.toHaveBeenCalled()
  })

  it('"Quitar" saca la foto de la cola y libera su vista previa', async () => {
    subirFoto.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
    const { result } = usar()
    act(() => result.current.anadir([imagen('a.jpg')], 'galeria'))
    await waitFor(() => expect(result.current.subidas[0].estado).toBe('error'))

    act(() => result.current.quitar(result.current.subidas[0].id))

    expect(result.current.subidas).toEqual([])
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:vista-1')
  })

  it('al salir de la pantalla se liberan las vistas previas que queden', async () => {
    subirFoto.mockReturnValue(new Promise(() => {}))
    const { result, unmount } = usar()
    act(() =>
      result.current.anadir([imagen('a.jpg'), imagen('b.jpg')], 'galeria'),
    )

    unmount()

    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:vista-1')
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:vista-2')
  })
})
