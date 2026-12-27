import { beforeEach, describe, expect, it, vi } from 'vitest'
import { peticion } from './cliente.js'
import {
  guardarConteos,
  listarConteos,
  obtenerConteosDelDia,
} from './conteos.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor
vi.mock('./cliente.js', () => ({ peticion: vi.fn() }))

const conteo = { id: 'conteo-1', adultos: 10 }

describe('API de conteos', () => {
  beforeEach(() => {
    peticion.mockReset().mockResolvedValue({ data: [conteo] })
  })

  it('guarda varios conteos en una sola petición', async () => {
    expect(await guardarConteos([conteo])).toEqual([conteo])
    expect(peticion).toHaveBeenCalledWith('/api/conteos', {
      metodo: 'POST',
      cuerpo: { conteos: [conteo] },
    })
  })

  it('lista los de un periodo', async () => {
    expect(await listarConteos('2026-01-01', '2026-01-31')).toEqual([conteo])
    expect(peticion).toHaveBeenCalledWith(
      '/api/conteos?desde=2026-01-01&hasta=2026-01-31',
    )
  })

  it('obtiene los de un día', async () => {
    expect(await obtenerConteosDelDia('2026-01-10')).toEqual([conteo])
    expect(peticion).toHaveBeenCalledWith('/api/conteos/2026-01-10')
  })
})
