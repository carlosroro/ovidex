import { afterEach, describe, expect, it, vi } from 'vitest'
import { peticion } from './cliente.js'
import { anularBaja, corregirBaja, darDeBaja } from './bajas.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor
vi.mock('./cliente.js', () => ({ peticion: vi.fn() }))

const animal = {
  id: 'animal-1',
  codigo_oficial: 'ES000000000001',
  estado: 'baja',
  baja: { id: 'baja-1', motivo: 'venta' },
}

describe('API de bajas', () => {
  afterEach(() => {
    vi.clearAllMocks()
  })

  it('da de baja con los datos recibidos y devuelve el animal', async () => {
    peticion.mockResolvedValue({ data: animal })
    const datos = {
      id: 'baja-1',
      animal_id: 'animal-1',
      motivo: 'venta',
      fecha: '2026-01-15',
      precision_fecha: 'exacta',
      causa: null,
      detalle: null,
    }

    expect(await darDeBaja(datos)).toEqual(animal)
    expect(peticion).toHaveBeenCalledWith('/api/bajas', {
      metodo: 'POST',
      cuerpo: datos,
    })
  })

  it('corrige una baja', async () => {
    peticion.mockResolvedValue({ data: animal })
    const datos = {
      motivo: 'sacrificio',
      fecha: '2026-01-01',
      precision_fecha: 'mes',
    }

    expect(await corregirBaja('baja-1', datos)).toEqual(animal)
    expect(peticion).toHaveBeenCalledWith('/api/bajas/baja-1', {
      metodo: 'PATCH',
      cuerpo: datos,
    })
  })

  it('anula una baja y devuelve el animal ya activo', async () => {
    const activo = { ...animal, estado: 'activa', baja: null }
    peticion.mockResolvedValue({ data: activo })

    expect(await anularBaja('baja-1')).toEqual(activo)
    expect(peticion).toHaveBeenCalledWith('/api/bajas/baja-1/anular', {
      metodo: 'POST',
    })
  })

  it('codifica el identificador en la dirección', async () => {
    peticion.mockResolvedValue({ data: animal })

    await anularBaja('a/b')

    expect(peticion).toHaveBeenCalledWith('/api/bajas/a%2Fb/anular', {
      metodo: 'POST',
    })
  })

  it('deja pasar los errores de la API', async () => {
    const error = new Error('Este animal ya está de baja.')
    peticion.mockRejectedValue(error)

    await expect(darDeBaja({ animal_id: 'animal-1' })).rejects.toBe(error)
  })
})
