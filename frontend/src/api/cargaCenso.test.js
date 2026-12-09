import { afterEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi, peticion } from './cliente.js'
import { importarCarga, validarCarga } from './cargaCenso.js'

// Se sustituye peticion() para comprobar qué se envía sin servidor. ErrorApi
// es la de verdad: importarCarga la usa para distinguir los errores
vi.mock('./cliente.js', async (original) => ({
  ...(await original()),
  peticion: vi.fn(),
}))

const FILAS = [
  {
    fila: 2,
    id: 'animal-1',
    baja_id: 'baja-1',
    celdas: { Crotal: 'ES 0000 0000 0001', Sexo: 'Hembra' },
  },
]

const RESULTADO = {
  resumen: {
    total: 1,
    nuevas: 0,
    activas: 0,
    bajas: 0,
    ya_existen: 0,
    con_errores: 1,
  },
  filas: [
    {
      fila: 2,
      codigo_oficial: 'ES000000000001',
      resultado: 'error',
      tipo: 'activa',
      errores: { Lote: ['Ese lote está archivado.'] },
    },
  ],
}

const errorHttp = (estado, datos) =>
  new ErrorApi({ tipo: 'http', estado, datos })

describe('API de la carga del censo', () => {
  afterEach(() => {
    vi.clearAllMocks()
  })

  it('validar envía las filas y devuelve el resultado', async () => {
    peticion.mockResolvedValue(RESULTADO)

    expect(await validarCarga(FILAS)).toEqual(RESULTADO)
    expect(peticion).toHaveBeenCalledWith('/api/carga-censo/validar', {
      metodo: 'POST',
      cuerpo: { filas: FILAS },
      esperaMs: 60000,
    })
  })

  it('importar correcto: el resumen de lo creado', async () => {
    const resumen = { creados: 1, activos: 1, bajas: 0, omitidos: 0 }
    peticion.mockResolvedValue(resumen)

    expect(await importarCarga(FILAS)).toEqual({ tipo: 'hecho', resumen })
    expect(peticion).toHaveBeenCalledWith('/api/carga-censo/importar', {
      metodo: 'POST',
      cuerpo: { filas: FILAS },
      esperaMs: 60000,
    })
  })

  it('importar con filas con errores (422 con filas): el nuevo resultado', async () => {
    peticion.mockRejectedValue(
      errorHttp(422, { message: 'Hay filas con errores.', ...RESULTADO }),
    )

    expect(await importarCarga(FILAS)).toEqual({
      tipo: 'errores',
      resultado: RESULTADO,
    })
  })

  it('importar cuando el censo ha cambiado (409): el mensaje', async () => {
    peticion.mockRejectedValue(
      errorHttp(409, {
        message:
          'El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.',
      }),
    )

    expect(await importarCarga(FILAS)).toEqual({
      tipo: 'censo-cambiado',
      mensaje:
        'El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.',
    })
  })

  it('un 422 sin filas (la carga entera) se lanza', async () => {
    const error = errorHttp(422, {
      message: 'La carga tiene más de 2000 filas. Divide el archivo en varios.',
      errors: { filas: ['…'] },
    })
    peticion.mockRejectedValue(error)

    await expect(importarCarga(FILAS)).rejects.toBe(error)
  })

  it('sin conexión se lanza el error de red', async () => {
    const error = new ErrorApi({ tipo: 'red' })
    peticion.mockRejectedValue(error)

    await expect(importarCarga(FILAS)).rejects.toBe(error)
    await expect(validarCarga(FILAS)).rejects.toBe(error)
  })
})
