import { act, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { borrarFoto } from '../api/fotos.js'
import {
  cambiarMaterial,
  obtenerMaterial,
  subirFotoMaterial,
} from '../api/materiales.js'
import { MaterialContext } from '../material/contexto.js'
import { fotoDePrueba } from '../pruebas/fotos.js'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import FichaMaterial from './FichaMaterial.jsx'

// prepararFoto NO se simula: aquí se comprueba que las fotos pasan por ella
vi.mock('../api/fotos.js', () => ({ borrarFoto: vi.fn() }))
vi.mock('../api/materiales.js', () => ({
  cambiarMaterial: vi.fn(),
  obtenerMaterial: vi.fn(),
  subirFotoMaterial: vi.fn(),
}))

const SIN_CONEXION = new ErrorApi({ tipo: 'red' })
const UNO = { id: 'u1', nombre: 'Usuario de Prueba Uno' }
const DOS = { id: 'u2', nombre: 'Usuario de Prueba Dos' }
const NUEVA = fotoDePrueba({ id: 'nueva', tomada_el: '2026-02-02T10:00:00' })
const VIEJA = fotoDePrueba({ id: 'vieja', tomada_el: '2026-02-01T10:00:00' })

const edicion = (id, cambios, resto = {}) => ({
  id,
  tipo: 'edicion',
  foto_id: null,
  cambiado_el: '2026-01-10T19:50:00',
  ordenado_el: '2026-01-10T19:50:00',
  recibido_el: '2026-01-10T19:50:00',
  hora_adelantada: false,
  autor: UNO,
  cambios,
  ...resto,
})

// 100 € entre 3 unidades
function ficha(cambios = {}) {
  return {
    ...materialDePrueba({
      id: 'material-a',
      nombre: 'Comedero de prueba',
      categoria: 'comederos',
      cantidad: 3,
      ubicacion: 'Nave de prueba 1',
      estado: 'para_reparar',
      precio_unitario: '33.333333',
      fecha_compra: { fecha: '2021-01-01', precision: 'anio' },
      notas: 'Notas de prueba',
      ultimo_cambio_el: '2026-01-10T19:50:00',
      foto_principal: NUEVA,
    }),
    fotos: [NUEVA, VIEJA],
    modificado_por: UNO,
    historial: [
      edicion('op-1', [
        {
          campo: 'cantidad',
          valor_anterior: 10,
          valor_nuevo: 3,
          aplicado: true,
        },
      ]),
    ],
    ...cambios,
  }
}

async function pintar({ material = ficha(), state } = {}) {
  if (material) obtenerMaterial.mockResolvedValue(material)
  const contexto = {
    materiales: [],
    estado: 'listo',
    opciones: OPCIONES_DE_PRUEBA,
    estadoOpciones: 'listo',
    recargar: vi.fn(),
    guardarEnMaterial: vi.fn(),
  }
  const router = createMemoryRouter(
    [
      { path: '/almacen', element: <p>Lista</p> },
      { path: '/almacen/material/:id', element: <FichaMaterial /> },
    ],
    { initialEntries: [{ pathname: '/almacen/material/material-a', state }] },
  )
  render(
    <MaterialContext value={contexto}>
      <RouterProvider router={router} />
    </MaterialContext>,
  )
  await waitFor(() =>
    expect(screen.queryByText('Cargando la ficha…')).not.toBeInTheDocument(),
  )
  return { router, contexto }
}

const boton = (name) => screen.getByRole('button', { name })
const pulsar = (name) => userEvent.click(boton(name))
const dialogo = () => screen.getByRole('alertdialog')
const dato = (nombre) =>
  screen
    .getByText(nombre, { selector: 'dt' })
    .nextSibling.textContent.replace(/\u00a0/g, ' ')

beforeEach(() => {
  vi.resetAllMocks()
  // Responde con la ficha cambiada, como el servidor
  cambiarMaterial.mockImplementation(async (id, { campos }) => ({
    material: ficha(campos),
    sinAplicar: [],
  }))
})

describe('FichaMaterial: datos', () => {
  it('muestra los datos, los importes y quién lo modificó', async () => {
    await pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Comedero de prueba' }),
    ).toBeInTheDocument()
    expect(dato('Categoría')).toBe('Comederos')
    expect(dato('Cantidad')).toBe('3')
    expect(dato('Ubicación')).toBe('Nave de prueba 1')
    expect(dato('Estado')).toBe('Para reparar')
    expect(dato('Compra')).toBe('2021 (aprox.)')
    expect(dato('Precio')).toBe('≈ 33,33 € por unidad')
    expect(screen.getByText('Valor total').nextSibling).toHaveTextContent(
      '100,00 €',
    )
    expect(screen.getByText('Notas de prueba')).toBeInTheDocument()
    expect(
      screen.getByText('Modificado por Usuario de Prueba Uno · 10/01/2026'),
    ).toBeInTheDocument()
    expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
  })

  it('lo que falta se dice, no se deja en blanco', async () => {
    await pintar({
      material: ficha({
        ubicacion: null,
        fecha_compra: null,
        precio_unitario: null,
        notas: null,
        fotos: [],
        foto_principal: null,
      }),
    })

    expect(dato('Ubicación')).toBe('Sin indicar')
    expect(dato('Compra')).toBe('Sin indicar')
    expect(dato('Precio')).toBe('Sin precio')
    expect(screen.getByText('Sin notas')).toBeInTheDocument()
    expect(screen.getByText('Sin fotos')).toBeInTheDocument()
  })

  it('"Almacén" vuelve a la lista con la búsqueda que había', async () => {
    await pintar({ state: { busquedaMaterial: 'buscar=comedero' } })

    expect(screen.getByRole('link', { name: 'Almacén' })).toHaveAttribute(
      'href',
      '/almacen?buscar=comedero',
    )
  })

  it('un material que no existe lo dice', async () => {
    obtenerMaterial.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404 }),
    )
    await pintar({ material: null })

    expect(screen.getByText('Este material no existe')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Ir al Almacén' })).toHaveAttribute(
      'href',
      '/almacen',
    )
  })

  it('sin conexión, avisa y deja reintentar', async () => {
    obtenerMaterial
      .mockRejectedValueOnce(SIN_CONEXION)
      .mockResolvedValueOnce(ficha())
    await pintar({ material: null })
    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se puede cargar la ficha',
    )

    await pulsar('Reintentar')
    expect(
      await screen.findByRole('heading', { name: 'Comedero de prueba' }),
    ).toBeInTheDocument()
  })
})

describe('FichaMaterial: archivar', () => {
  it('pide confirmación con el nombre y, al confirmar, lo archiva', async () => {
    const { contexto } = await pintar()
    await pulsar('Archivar')

    expect(dialogo()).toHaveAccessibleName('¿Archivar «Comedero de prueba»?')
    expect(dialogo()).toHaveTextContent('Dejará de contar en el inventario')
    expect(cambiarMaterial).not.toHaveBeenCalled()

    await userEvent.click(
      within(dialogo()).getByRole('button', { name: 'Archivar' }),
    )

    const [id, envio] = cambiarMaterial.mock.calls[0]
    expect(id).toBe('material-a')
    expect(envio.campos).toEqual({ archivado: true })
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    expect(screen.getByText('Archivado')).toBeInTheDocument()
    expect(contexto.guardarEnMaterial).toHaveBeenCalledWith(
      expect.objectContaining({ id: 'material-a', archivado: true }),
    )
  })

  it('al cancelar no se envía nada', async () => {
    await pintar()
    await pulsar('Archivar')
    await userEvent.click(
      within(dialogo()).getByRole('button', { name: 'Cancelar' }),
    )

    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    expect(cambiarMaterial).not.toHaveBeenCalled()
  })

  it('sin conexión, avisa en el diálogo y al repetir envía lo mismo', async () => {
    cambiarMaterial.mockRejectedValueOnce(SIN_CONEXION)
    await pintar()
    await pulsar('Archivar')
    const confirmar = within(dialogo()).getByRole('button', {
      name: 'Archivar',
    })
    await userEvent.click(confirmar)

    expect(within(dialogo()).getByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )
    expect(screen.queryByText('Archivado')).not.toBeInTheDocument()

    await userEvent.click(confirmar)
    const [[, uno], [, dos]] = cambiarMaterial.mock.calls
    expect(dos).toEqual(uno)
  })

  it('reactivar no pregunta, y volver a archivar es un cambio nuevo', async () => {
    // El primer intento de archivar falla: su envío queda recordado
    cambiarMaterial.mockRejectedValueOnce(SIN_CONEXION)
    await pintar()
    const archivar = async () => {
      await pulsar('Archivar')
      await userEvent.click(
        within(dialogo()).getByRole('button', { name: 'Archivar' }),
      )
    }
    await archivar()
    await userEvent.click(
      within(dialogo()).getByRole('button', { name: 'Archivar' }),
    )
    await pulsar('Reactivar')
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    await archivar()

    const envios = cambiarMaterial.mock.calls.map(([, envio]) => envio)
    expect(envios.map((e) => e.campos.archivado)).toEqual([
      true,
      true,
      false,
      true,
    ])
    // Si repitiera el primer envío, el servidor lo tomaría por un reenvío
    expect(envios[3].id).not.toBe(envios[0].id)
  })
})

describe('FichaMaterial: cambios sin aplicar', () => {
  const CON_OTRO_CAMBIO = ficha({
    cantidad: 9,
    historial: [
      edicion(
        'op-2',
        [
          {
            campo: 'cantidad',
            valor_anterior: 10,
            valor_nuevo: 9,
            aplicado: true,
          },
        ],
        { autor: DOS },
      ),
    ],
  })

  it('dice qué campo es, qué valor ha quedado y quién lo puso', async () => {
    const { router } = await pintar({
      material: CON_OTRO_CAMBIO,
      state: { busquedaMaterial: 'estado=bueno', sinAplicar: ['cantidad'] },
    })

    const aviso = screen.getByRole('alert')
    expect(aviso).toHaveTextContent('Un cambio no se ha aplicado')
    expect(aviso).toHaveTextContent(
      'Cantidad: ha quedado 9. Lo cambió Usuario de Prueba Dos el 10/01/2026 a las 19:50.',
    )
    // Al recargar la página no debe volver a salir
    expect(router.state.location.state).toEqual({
      busquedaMaterial: 'estado=bueno',
    })
  })

  it('sin campos sin aplicar no hay aviso', async () => {
    await pintar({ state: { sinAplicar: [] } })
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })
})

describe('FichaMaterial: historial', () => {
  it('se lee con palabras, y lo no aplicado se distingue y se explica', async () => {
    await pintar({
      material: ficha({
        historial: [
          edicion(
            'op-2',
            [
              {
                campo: 'cantidad',
                valor_anterior: 10,
                valor_nuevo: 8,
                aplicado: true,
              },
            ],
            { autor: DOS },
          ),
          edicion(
            'op-1',
            [
              {
                campo: 'cantidad',
                valor_anterior: 8,
                valor_nuevo: 5,
                aplicado: false,
              },
            ],
            {
              ordenado_el: '2026-01-10T19:40:00',
              recibido_el: '2026-01-10T20:00:00',
            },
          ),
        ],
      }),
    })
    const [vale, perdido] = within(
      screen.getByRole('region', { name: 'Historial' }),
    ).getAllByRole('listitem')

    expect(vale).toHaveTextContent('Cantidad: de 10 a 8')
    expect(vale).toHaveTextContent(
      'Usuario de Prueba Dos · 10/01/2026 a las 19:50',
    )
    expect(vale).not.toHaveTextContent('No aplicado')
    expect(perdido).toHaveTextContent('No aplicado')
    expect(perdido).toHaveTextContent('se quiso poner 5')
    expect(perdido).toHaveTextContent('Usuario de Prueba Dos lo cambió después')
  })

  it('muestra 10 y "Ver todo" enseña el resto', async () => {
    const historial = Array.from({ length: 12 }, (_, i) =>
      edicion(`op-${i}`, [
        {
          campo: 'cantidad',
          valor_anterior: i + 1,
          valor_nuevo: i,
          aplicado: true,
        },
      ]),
    )
    await pintar({ material: ficha({ historial }) })
    const region = screen.getByRole('region', { name: 'Historial' })
    expect(within(region).getAllByRole('listitem')).toHaveLength(10)

    await pulsar('Ver todo (12)')
    expect(within(region).getAllByRole('listitem')).toHaveLength(12)
    expect(screen.queryByRole('button', { name: /Ver todo/ })).toBeNull()
  })
})

describe('FichaMaterial: fotos', () => {
  it('"Usar como principal" la cambia en la ficha y en la lista', async () => {
    cambiarMaterial.mockResolvedValue({
      material: ficha({ foto_principal_id: 'vieja', foto_principal: VIEJA }),
      sinAplicar: [],
    })
    const { contexto } = await pintar()
    await pulsar('Ver foto de galería del 01/02/2026')
    await pulsar('Usar como principal')

    expect(cambiarMaterial.mock.calls[0][1].campos).toEqual({
      foto_principal_id: 'vieja',
    })
    expect(boton('Es la foto principal')).toBeInTheDocument()
    expect(contexto.guardarEnMaterial).toHaveBeenCalledWith(
      expect.objectContaining({ foto_principal: VIEJA }),
    )
  })

  it.each([
    ['se borra', () => borrarFoto.mockResolvedValue()],
    [
      'ya la había borrado otra persona',
      () =>
        borrarFoto.mockRejectedValue(
          new ErrorApi({ tipo: 'http', estado: 404 }),
        ),
    ],
  ])(
    'la principal %s: pasa a ser la más reciente de las que quedan',
    async (_, preparar) => {
      preparar()
      const { contexto } = await pintar()
      // La recarga posterior falla: aun así se tiene que ver bien
      obtenerMaterial.mockRejectedValue(SIN_CONEXION)
      await pulsar('Ver la foto principal')
      await pulsar('Borrar')
      await pulsar('Borrar')

      expect(borrarFoto).toHaveBeenCalledWith('nueva')
      expect(screen.queryByText(/No se ha podido borrar/)).toBeNull()
      expect(
        screen.getByRole('heading', { name: 'Galería (1)' }),
      ).toBeInTheDocument()
      expect(contexto.guardarEnMaterial).toHaveBeenLastCalledWith(
        expect.objectContaining({
          foto_principal_id: null,
          foto_principal: VIEJA,
        }),
      )
    },
  )

  it('si no se puede borrar, avisa y la foto sigue', async () => {
    borrarFoto.mockRejectedValue(SIN_CONEXION)
    await pintar()
    await pulsar('Ver la foto principal')
    await pulsar('Borrar')
    await pulsar('Borrar')

    expect(
      await screen.findByText('No se ha podido borrar la foto'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('heading', { name: 'Galería (2)' }),
    ).toBeInTheDocument()
  })
})

/*
 * Las fotos se redibujan (prepararFoto) antes de salir del móvil. jsdom no
 * sabe dibujar, así que se simula solo eso: el canvas da un JPEG nuevo, y la
 * prueba mira los bytes que se envían, no si se llamó a una función.
 */
describe('FichaMaterial: las fotos se suben sin metadatos ni GPS', () => {
  const SECRETO = 'Exif GPSLatitude 00.0000 de prueba'

  beforeEach(() => {
    vi.stubGlobal(
      'createImageBitmap',
      vi.fn(async () => ({ width: 4000, height: 3000, close() {} })),
    )
    vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
      drawImage: vi.fn(),
    })
    vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(
      function (alTerminar, type) {
        alTerminar(new Blob([`redibujada a ${this.width}`], { type }))
      },
    )
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:vista')
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.unstubAllGlobals()
  })

  // Blob.text() no existe en jsdom
  const leer = (blob) =>
    new Promise((resolver) => {
      const lector = new FileReader()
      lector.onload = () => resolver(lector.result)
      lector.readAsText(blob)
    })

  it('ni la foto ni la miniatura llevan nada del archivo original', async () => {
    subirFotoMaterial.mockResolvedValue({})
    const { contexto } = await pintar()
    const original = new File([SECRETO], 'original.jpg', { type: 'image/jpeg' })
    expect(await leer(original)).toContain('GPSLatitude')

    await act(() =>
      userEvent.upload(screen.getByTestId('campo-galeria'), original),
    )

    await waitFor(() => expect(subirFotoMaterial).toHaveBeenCalledTimes(1))
    const [id, enviada] = subirFotoMaterial.mock.calls[0]
    expect(id).toBe('material-a')
    expect(enviada.foto).not.toBe(original)
    expect(await leer(enviada.foto)).toBe('redibujada a 1920')
    expect(await leer(enviada.miniatura)).toBe('redibujada a 480')

    // Y al terminar se recarga la ficha, también para la lista
    await waitFor(() => expect(contexto.guardarEnMaterial).toHaveBeenCalled())
  })

  it('si no se puede preparar, no se sube el original', async () => {
    createImageBitmap.mockRejectedValue(new Error('formato desconocido'))
    await pintar()
    await act(() =>
      userEvent.upload(
        screen.getByTestId('campo-galeria'),
        new File([SECRETO], 'original.jpg', { type: 'image/jpeg' }),
      ),
    )

    expect(
      await screen.findByText('Este formato de imagen no se puede usar'),
    ).toBeInTheDocument()
    expect(subirFotoMaterial).not.toHaveBeenCalled()
  })
})
