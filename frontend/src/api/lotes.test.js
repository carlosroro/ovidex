import { afterEach, describe, expect, it, vi } from 'vitest'
import { peticion } from './cliente.js'
import {
  actualizarLote,
  archivarLote,
  crearLote,
  listarLotes,
  moverAnimales,
  obtenerLote,
  reactivarLote,
} from './lotes.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor
vi.mock('./cliente.js', () => ({ peticion: vi.fn() }))

const lote = { id: 'lote-1', nombre: 'Lote de prueba A' }

describe('API de lotes', () => {
  afterEach(() => {
    vi.clearAllMocks()
  })

  it('lista los lotes quitando el envoltorio "data"', async () => {
    peticion.mockResolvedValue({ data: [lote] })

    expect(await listarLotes()).toEqual([lote])
    expect(peticion).toHaveBeenCalledWith('/api/lotes')
  })

  it('obtiene un lote', async () => {
    peticion.mockResolvedValue({ data: lote })

    expect(await obtenerLote('lote-1')).toEqual(lote)
    expect(peticion).toHaveBeenCalledWith('/api/lotes/lote-1')
  })

  it('crea un lote con los datos recibidos', async () => {
    peticion.mockResolvedValue({ data: lote })
    const datos = { id: 'lote-1', nombre: 'Lote de prueba A' }

    expect(await crearLote(datos)).toEqual(lote)
    expect(peticion).toHaveBeenCalledWith('/api/lotes', {
      metodo: 'POST',
      cuerpo: datos,
    })
  })

  it('edita un lote', async () => {
    peticion.mockResolvedValue({ data: lote })
    const datos = { nombre: 'Lote de prueba B' }

    await actualizarLote('lote-1', datos)

    expect(peticion).toHaveBeenCalledWith('/api/lotes/lote-1', {
      metodo: 'PATCH',
      cuerpo: datos,
    })
  })

  it('archiva y reactiva un lote', async () => {
    peticion.mockResolvedValue({ data: lote })

    await archivarLote('lote-1')
    await reactivarLote('lote-1')

    expect(peticion).toHaveBeenNthCalledWith(1, '/api/lotes/lote-1/archivar', {
      metodo: 'POST',
    })
    expect(peticion).toHaveBeenNthCalledWith(2, '/api/lotes/lote-1/reactivar', {
      metodo: 'POST',
    })
  })

  it('codifica el identificador en la dirección', async () => {
    peticion.mockResolvedValue({ data: lote })

    await obtenerLote('a/b')

    expect(peticion).toHaveBeenCalledWith('/api/lotes/a%2Fb')
  })

  it('mueve animales con los nombres de campo de la API', async () => {
    const animales = [{ id: 'animal-1' }, { id: 'animal-2' }]
    peticion.mockResolvedValue({ data: animales, movidos: 1 })

    const resultado = await moverAnimales({
      operacionId: 'op-1',
      animales: ['animal-1', 'animal-2'],
      loteId: 'lote-1',
    })

    expect(resultado).toEqual({ animales, movidos: 1 })
    expect(peticion).toHaveBeenCalledWith('/api/movimientos-lote', {
      metodo: 'POST',
      cuerpo: {
        operacion_id: 'op-1',
        animales: ['animal-1', 'animal-2'],
        lote_id: 'lote-1',
      },
    })
  })

  it('sacar de su lote envía el lote vacío (null)', async () => {
    peticion.mockResolvedValue({ data: [], movidos: 0 })

    await moverAnimales({ operacionId: 'op-1', animales: ['a'], loteId: null })

    expect(peticion.mock.calls[0][1].cuerpo.lote_id).toBeNull()
  })
})
