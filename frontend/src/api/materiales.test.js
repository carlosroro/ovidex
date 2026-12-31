import { beforeEach, describe, expect, it, vi } from 'vitest'
import { peticion } from './cliente.js'
import { ESPERA_SUBIDA_MS } from './fotos.js'
import {
  cambiarMaterial,
  crearMaterial,
  listarMateriales,
  obtenerMaterial,
  obtenerOpcionesMaterial,
  subirFotoMaterial,
} from './materiales.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor
vi.mock('./cliente.js', () => ({ peticion: vi.fn() }))

const material = { id: 'material-1', nombre: 'Comedero de prueba' }
const envio = {
  id: 'cambio-1',
  cambiado_el: '2026-01-10T10:00:00+01:00',
  campos: { cantidad: 8 },
}

describe('API de material', () => {
  beforeEach(() => {
    peticion.mockReset()
  })

  it.each([
    ['la lista', () => listarMateriales(), '/api/materiales'],
    [
      'las opciones',
      () => obtenerOpcionesMaterial(),
      '/api/materiales/opciones',
    ],
    ['una ficha', () => obtenerMaterial('a/b'), '/api/materiales/a%2Fb'],
  ])('pide %s y quita el envoltorio "data"', async (_, pedir, ruta) => {
    peticion.mockResolvedValue({ data: 'datos' })

    expect(await pedir()).toBe('datos')
    expect(peticion).toHaveBeenCalledWith(ruta)
  })

  it('crea un material', async () => {
    peticion.mockResolvedValue({ data: material })

    expect(await crearMaterial(envio)).toEqual(material)
    expect(peticion).toHaveBeenCalledWith('/api/materiales', {
      metodo: 'POST',
      cuerpo: envio,
    })
  })

  it('envía un cambio y devuelve lo que no se ha aplicado', async () => {
    peticion.mockResolvedValue({ data: material, sin_aplicar: ['cantidad'] })

    expect(await cambiarMaterial('material-1', envio)).toEqual({
      material,
      sinAplicar: ['cantidad'],
    })
    expect(peticion).toHaveBeenCalledWith(
      '/api/materiales/material-1/cambios',
      { metodo: 'POST', cuerpo: envio },
    )
  })

  it('sube una foto, siempre de galería', async () => {
    peticion.mockResolvedValue({ data: { id: 'foto-1' } })

    const creada = await subirFotoMaterial('material-1', {
      id: 'foto-1',
      tomadaEl: '2026-01-10T10:00:00+01:00',
      foto: new Blob(['foto'], { type: 'image/jpeg' }),
      miniatura: new Blob(['mini'], { type: 'image/jpeg' }),
    })

    expect(creada).toEqual({ id: 'foto-1' })
    const [ruta, opciones] = peticion.mock.calls[0]
    expect(ruta).toBe('/api/materiales/material-1/fotos')
    expect(opciones.esperaMs).toBe(ESPERA_SUBIDA_MS)
    expect(opciones.cuerpo.get('tipo')).toBe('galeria')
    expect(opciones.cuerpo.get('foto').name).toBe('foto.jpg')
  })
})
