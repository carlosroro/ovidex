import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { peticion } from './cliente.js'
import { borrarFoto, ESPERA_SUBIDA_MS, subirFoto } from './fotos.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor
vi.mock('./cliente.js', () => ({ peticion: vi.fn() }))

describe('API de fotos', () => {
  beforeEach(() => {
    peticion.mockResolvedValue({ data: { id: 'foto-1' } })
  })

  afterEach(() => {
    vi.clearAllMocks()
  })

  it('sube la foto como formulario multipart con sus archivos', async () => {
    const foto = new Blob(['foto'], { type: 'image/jpeg' })
    const miniatura = new Blob(['mini'], { type: 'image/jpeg' })

    const creada = await subirFoto('animal-1', {
      id: 'foto-1',
      tipo: 'cara',
      tomadaEl: '2026-11-28T00:30:00+01:00',
      foto,
      miniatura,
    })

    expect(creada).toEqual({ id: 'foto-1' })
    const [ruta, opciones] = peticion.mock.calls[0]
    expect(ruta).toBe('/api/animales/animal-1/fotos')
    expect(opciones.metodo).toBe('POST')
    expect(opciones.esperaMs).toBe(ESPERA_SUBIDA_MS)

    const formulario = opciones.cuerpo
    expect(formulario).toBeInstanceOf(FormData)
    expect(formulario.get('id')).toBe('foto-1')
    expect(formulario.get('tipo')).toBe('cara')
    expect(formulario.get('tomada_el')).toBe('2026-11-28T00:30:00+01:00')
    // Los archivos van con nombre, para que Laravel los trate como archivos
    expect(formulario.get('foto')).toBeInstanceOf(File)
    expect(formulario.get('foto').name).toBe('foto.jpg')
    expect(formulario.get('miniatura').name).toBe('miniatura.jpg')
  })

  it('borra una foto', async () => {
    peticion.mockResolvedValue(null)

    await borrarFoto('foto-1')

    expect(peticion).toHaveBeenCalledWith('/api/fotos/foto-1', {
      metodo: 'DELETE',
    })
  })
})
